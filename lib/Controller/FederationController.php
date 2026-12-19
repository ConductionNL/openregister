<?php

/**
 * OpenRegister FederationController.
 *
 * The serving side of OpenRegister federation: a remote Nextcloud instance that
 * holds a scoped share token reads (and, on read-write shares, writes) the
 * shared objects here. Endpoints are `#[PublicPage]` by design — the caller is
 * another server, not a local session, and the bearer share token in the URL is
 * the sole credential. Each request is scoped to exactly what the share grants
 * (register / schema / object / query), the sharing organisation, and — for
 * register/schema/query shares — only objects that are not marked confidential.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\FederatedShareReach;
use OCA\OpenRegister\Controller\Support\FederationControllerServices;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShareMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\FederatedShareNotDeliveredException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\ReferentialIntegrityException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCA\OpenRegister\Service\FederationShareServiceInterface;
use OCA\OpenRegister\Service\Federation\PlainQueryMatch;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;

/**
 * Token-scoped federation serving endpoints (read; write-through in a later phase).
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The count went one over the
 * threshold when `IThrottler` was injected to close the unthrottled-share-token
 * exposure (ADR-082). Each dependency here is one distinct capability the
 * endpoints genuinely need — share persistence, object read/write, share
 * management, brute-force accounting, logging — and the honest ways to get back
 * under the limit are worse than the warning: a facade would hide which
 * security boundary each handler crosses, and dropping the throttler would
 * restore an exposure. Suppressed with that trade stated rather than silently
 * baselined.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) One public action per federation route.
 */
class FederationController extends Controller {

	/**
	 * The parameters a share create reads, in order, with the value an absent one takes.
	 *
	 * @var array<string, string|null>
	 */
	private const SHARE_PARAM_DEFAULTS = [
		'scope'             => 'schema',
		'register'          => null,
		'schema'            => null,
		'objectUri'         => null,
		'queryFilter'       => null,
		'permissions'       => 'read',
		'sharedWith'        => null,
		'remoteInstanceUrl' => null,
		'crosses'           => null,
	];

	/**
	 * Brute-force throttler action name for failed share-token presentations.
	 *
	 * Shared by every endpoint on this controller so a caller cannot spread
	 * guesses across the six entry points to stay under the per-action ceiling.
	 *
	 * @var string
	 */
	public const THROTTLE_ACTION = 'openregister_federation_share_token';

	/**
	 * Federated-share persistence.
	 *
	 * @var FederatedShareMapperInterface
	 */
	private readonly FederatedShareMapperInterface $shareMapper;

	/**
	 * Object read service.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Share management (list/create/revoke).
	 *
	 * @var FederationShareServiceInterface
	 */
	private readonly FederationShareServiceInterface $shareService;

	/**
	 * Brute-force throttler for rejected tokens.
	 *
	 * @var IThrottler
	 */
	private readonly IThrottler $throttler;

	/**
	 * What a share reaches, its scope config and serve context, and how it renders a record.
	 *
	 * @var FederatedShareReach
	 */
	private readonly FederatedShareReach $reach;

	/**
	 * Judges the share's recipient by the deny rules, as one more principal (REQ-PCF-001).
	 *
	 * @var RemoteRecipientGate
	 */
	private readonly RemoteRecipientGate $remoteRecipients;

	/**
	 * Constructor.
	 *
	 * @param string $appName App name.
	 * @param IRequest $request Current request.
	 * @param FederationControllerServices $services The federation controller services.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		FederationControllerServices $services,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
		$this->shareMapper = $services->shareMapper;
		$this->objectService = $services->objectService;
		$this->shareService = $services->shareService;
		$this->throttler = $services->throttler;
		$this->reach = new FederatedShareReach(services: $services);
		$this->remoteRecipients = $services->remoteRecipients;
	}//end __construct()

	/**
	 * List the active organisation's federated shares.
	 *
	 * @no-admin-idor-exempt Tenancy is enforced in the query, not in this body:
	 *       `FederationShareService::listShares()` reads through
	 *       `FederatedShareMapper::findAll()`, which applies
	 *       `MultiTenancyTrait::applyOrganisationFilter()` and fails CLOSED
	 *       (`1 = 0`) when the session has no active organisation. There is no
	 *       caller-supplied object reference here to substitute, and a guard
	 *       repeated in the controller would only be a second, weaker copy of the
	 *       one that actually runs. Pinned by
	 *       tests/Unit/Db/FederatedShareMapperTenancyTest.php, which goes red if
	 *       that filter call is removed.
	 *
	 * @return JSONResponse `{ results, total }`.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/federation/shares')]
	public function shares(): JSONResponse {
		$direction = $this->request->getParam('direction');
		if ($direction !== null) {
			$direction = (string)$direction;
		}

		$shares = $this->shareService->listShares(direction: $direction);

		return new JSONResponse(data: ['results' => $shares, 'total' => count($shares)]);
	}//end shares()

	/**
	 * Create an outgoing federated share and return it (with its token).
	 *
	 * @return JSONResponse The created share, a validation error, or a 403 when the caller does not hold the rights it grants.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/federation/shares')]
	public function createShare(): JSONResponse {
		try {
			$share = $this->shareService->createOutgoingShare(params: $this->shareParams());
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_FORBIDDEN);
		} catch (FederatedShareNotDeliveredException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_BAD_GATEWAY);
		} catch (Throwable $e) {
			$this->logger->error('[Federation] create share failed: ' . $e->getMessage());
			return new JSONResponse(data: ['error' => 'Could not create share'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: $share, statusCode: Http::STATUS_CREATED);
	}//end createShare()

	/**
	 * The share a create request asks for, read from its parameters (`scope` defaults to `schema`, `permissions` to `read`).
	 *
	 * @return array<string, mixed> The share parameters for createOutgoingShare().
	 */
	private function shareParams(): array {
		$params = [];
		foreach (self::SHARE_PARAM_DEFAULTS as $name => $default) {
			$params[$name] = $this->request->getParam($name, $default);
		}

		return $params;
	}//end shareParams()

	/**
	 * Revoke a federated share.
	 *
	 * @param int $id The share id.
	 *
	 * @return JSONResponse The revoked share, or an error (403 when the caller does not hold the rights the share grants).
	 *
	 * @no-admin-idor-exempt The id IS caller-supplied, and it is checked — one
	 *       layer down. `FederationShareService::setStatus()` writes through
	 *       `FederatedShareMapper::updateFromArray()`, which loads the row with
	 *       `find()` FIRST, and `find()` applies
	 *       `MultiTenancyTrait::applyOrganisationFilter()`. Another
	 *       organisation's id therefore raises `DoesNotExistException` and is
	 *       answered 404, deliberately rather than 403: a 403 would confirm the
	 *       id exists and turn this endpoint into an existence oracle for
	 *       another tenant's shares. Pinned by
	 *       tests/Unit/Db/FederatedShareMapperTenancyTest.php.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/federation/shares/{id}', requirements: ['id' => '\\d+'])]
	public function revokeShare(int $id): JSONResponse {
		try {
			$share = $this->shareService->setStatus(id: $id, status: 'revoked');
		} catch (DoesNotExistException $e) {
			return new JSONResponse(data: ['error' => 'Not found'], statusCode: Http::STATUS_NOT_FOUND);
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_FORBIDDEN);
		} catch (Throwable $e) {
			$this->logger->error('[Federation] revoke share failed: ' . $e->getMessage());
			return new JSONResponse(data: ['error' => 'Could not revoke share'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: $share);
	}//end revokeShare()

	/**
	 * Accept a share another instance sent here, and tell its sender.
	 *
	 * @param int $id The share id.
	 *
	 * @return JSONResponse The accepted share, or an error.
	 *
	 * @no-admin-idor-exempt The id IS caller-supplied, and it is checked one layer down, as for
	 *       {@see revokeShare()}: `FederationShareService::answerIncomingShare()` loads the row
	 *       through `FederatedShareMapper::find()`, which applies the organisation filter, so
	 *       another organisation's id is a 404, and the change goes through `setStatus()` with
	 *       the same rights check as a revoke.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/federation/shares/{id}/accept', requirements: ['id' => '\\d+'])]
	public function acceptShare(int $id): JSONResponse {
		return $this->answerShare(id: $id, accept: true);
	}//end acceptShare()

	/**
	 * Decline a share another instance sent here, and tell its sender.
	 *
	 * @param int $id The share id.
	 *
	 * @return JSONResponse The declined share, or an error.
	 *
	 * @no-admin-idor-exempt The id IS caller-supplied, and it is checked one layer down, as for
	 *       {@see acceptShare()}.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/federation/shares/{id}/decline', requirements: ['id' => '\\d+'])]
	public function declineShare(int $id): JSONResponse {
		return $this->answerShare(id: $id, accept: false);
	}//end declineShare()

	/**
	 * Answer an incoming share and map the outcome to a response.
	 *
	 * @param int  $id     The share id.
	 * @param bool $accept True to accept, false to decline.
	 *
	 * @return JSONResponse
	 */
	private function answerShare(int $id, bool $accept): JSONResponse {
		try {
			$share = $this->shareService->answerIncomingShare(id: $id, accept: $accept);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(data: ['error' => 'Not found'], statusCode: Http::STATUS_NOT_FOUND);
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_FORBIDDEN);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_CONFLICT);
		} catch (Throwable $e) {
			$this->logger->error('[Federation] answering share failed: ' . $e->getMessage());
			return new JSONResponse(data: ['error' => 'Could not answer share'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: $share);
	}//end answerShare()

	/**
	 * Give one of the caller's shares a new lifetime from now.
	 *
	 * @param int $id The share id.
	 *
	 * @return JSONResponse The renewed share, or an error.
	 *
	 * @no-admin-idor-exempt The id IS caller-supplied, and it is checked one layer down:
	 *       `FederationShareService::renewShare()` loads the row through
	 *       `FederatedShareMapper::find()`, which applies the organisation filter, so
	 *       another organisation's id is a 404, and then refuses anyone but the
	 *       share's creator, and a creator who no longer holds what it grants.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/federation/shares/{id}/renew', requirements: ['id' => '\\d+'])]
	public function renewShare(int $id): JSONResponse {
		try {
			$share = $this->shareService->renewShare(id: $id);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(data: ['error' => 'Not found'], statusCode: Http::STATUS_NOT_FOUND);
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_FORBIDDEN);
		} catch (Throwable $e) {
			$this->logger->error('[Federation] renew share failed: ' . $e->getMessage());
			return new JSONResponse(data: ['error' => 'Could not renew share'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: $share);
	}//end renewShare()

	/**
	 * Serve the objects a share grants (paginated).
	 *
	 * @param string $shareToken The scoped bearer share token.
	 *
	 * @return JSONResponse `{ results, total }` or an error.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	#[FrontpageRoute(verb: 'GET', url: '/api/federation/{shareToken}/objects', requirements: ['shareToken' => '[^/]+'])]
	public function objects(string $shareToken): JSONResponse {
		$share = $this->resolveAcceptedShare(shareToken: $shareToken);
		if ($share === null) {
			return self::shareRefused();
		}

		try {
			$objects = $this->servedPage(share: $share);
		} catch (Throwable $e) {
			return $this->serverError(log: '[Federation] serve objects failed: ' . self::failureOf(error: $e), error: 'Could not read shared objects');
		}

		$objects = $this->applyShareVisibility(objects: $objects, share: $share);

		return new JSONResponse(data: ['results' => $objects, 'total' => count($objects)]);
	}//end objects()

	/**
	 * One page of the objects in a share's scope, read in the share's serve context.
	 *
	 * @param FederatedShare $share The accepted share.
	 *
	 * @return array The objects findAll returned, before share visibility is applied.
	 */
	private function servedPage(FederatedShare $share): array {
		$this->reach->setServeContext(share: $share);
		return $this->objectService->findAll(config: $this->pageConfig(share: $share), _rbac: false, _multitenancy: false);
	}//end servedPage()

	/**
	 * The findAll config for one page of a share's objects: its scope plus the request's paging and search.
	 *
	 * @param FederatedShare $share The accepted share.
	 *
	 * @return array<string, mixed> The config for ObjectService::findAll().
	 */
	private function pageConfig(FederatedShare $share): array {
		$config = $this->reach->scopeConfig(share: $share);
		$config['limit'] = (int)$this->request->getParam('_limit', 50);
		$config['offset'] = (int)$this->request->getParam('_offset', 0);

		$search = $this->request->getParam('_search');
		if ($search !== null && $search !== '') {
			$config['search'] = (string)$search;
		}

		return $config;
	}//end pageConfig()

	/**
	 * A failure as logged: its class, message and where it was thrown.
	 *
	 * @param Throwable $error The failure.
	 *
	 * @return string `<class>: <message> @ <file>:<line>`.
	 */
	private static function failureOf(Throwable $error): string {
		return get_class($error) . ': ' . $error->getMessage() . ' @ ' . $error->getFile() . ':' . $error->getLine();
	}//end failureOf()

	/**
	 * The 403 for a share token that is invalid, not accepted or revoked.
	 *
	 * @return JSONResponse The 403 response.
	 */
	private static function shareRefused(): JSONResponse {
		return new JSONResponse(data: ['error' => 'Invalid, unaccepted or revoked share'], statusCode: Http::STATUS_FORBIDDEN);
	}//end shareRefused()

	/**
	 * Log a failure and answer it with a 500.
	 *
	 * @param string $log   The message for the error log.
	 * @param string $error The message for the caller.
	 *
	 * @return JSONResponse The 500 response.
	 */
	private function serverError(string $log, string $error): JSONResponse {
		$this->logger->error($log);
		return new JSONResponse(data: ['error' => $error], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end serverError()

	/**
	 * Serve a single shared object by id/uuid.
	 *
	 * @param string $shareToken The scoped bearer share token.
	 * @param string $id The object id or uuid.
	 *
	 * @return JSONResponse The object or an error.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	#[FrontpageRoute(verb: 'GET', url: '/api/federation/{shareToken}/objects/{id}', requirements: ['id' => '[^/]+', 'shareToken' => '[^/]+'])]
	public function object(string $shareToken, string $id): JSONResponse {
		$share = $this->resolveAcceptedShare(shareToken: $shareToken);
		if ($share === null) {
			return self::shareRefused();
		}

		try {
			$visible = $this->reach->reachableObject(share: $share, id: $id);
		} catch (Throwable $e) {
			return $this->serverError(log: '[Federation] serve object failed: ' . $e->getMessage(), error: 'Could not read shared object');
		}

		if ($visible === null) {
			return new JSONResponse(data: ['error' => 'Not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(data: $visible);
	}//end object()

	/**
	 * Create an object in a shared register/schema (read-write shares only).
	 *
	 * @param string $shareToken The scoped bearer share token.
	 *
	 * @return JSONResponse The created object, or an error.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	#[FrontpageRoute(verb: 'POST', url: '/api/federation/{shareToken}/objects', requirements: ['shareToken' => '[^/]+'])]
	public function createObject(string $shareToken): JSONResponse {
		$share = $this->resolveWritableShare(shareToken: $shareToken);
		if ($share === null) {
			return new JSONResponse(data: ['error' => 'Invalid share or read-only'], statusCode: Http::STATUS_FORBIDDEN);
		}

		$data = (array)$this->request->getParams();
		unset($data['shareToken'], $data['_route']);

		if ($this->scopeAdmitsNewObject(share: $share, data: $data) === false) {
			return new JSONResponse(data: ['error' => 'This share does not cover the object to create'], statusCode: Http::STATUS_FORBIDDEN);
		}

		return $this->createdObjectResponse(share: $share, data: $data);
	}//end createObject()

	/**
	 * Save a new object the share admits and answer with it rendered, or with the failure.
	 *
	 * @param FederatedShare       $share The writable share the object is created through.
	 * @param array<string, mixed> $data  The request body without the token and route.
	 *
	 * @return JSONResponse 201 with the object, or 500.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	private function createdObjectResponse(FederatedShare $share, array $data): JSONResponse {
		try {
			$saved = $this->saveNewObjectInPlace(share: $share, data: $this->newObjectPayload(share: $share, data: $data));
		} catch (Throwable $e) {
			return $this->serverError(log: '[Federation] create object failed: ' . $e->getMessage(), error: 'Could not create object');
		}

		if ($saved === null) {
			return new JSONResponse(data: ['error' => 'Could not create object'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: $this->reach->rendered(share: $share, object: $saved), statusCode: Http::STATUS_CREATED);
	}//end createdObjectResponse()

	/**
	 * The create payload with the caller's identity stripped and the sharing organisation pinned.
	 *
	 * @param FederatedShare       $share The writable share.
	 * @param array<string, mixed> $data  The caller's payload, route params removed.
	 *
	 * @return array<string, mixed> The payload to save as a NEW object.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	private function newObjectPayload(FederatedShare $share, array $data): array {
		// 🔴 STRIP THE CALLER'S IDENTITY. This endpoint CREATES.
		//
		// `saveObject()` resolves its target from the payload:
		// `extractUuidAndNormalizeObject()` reads `@self.id` first, then `id`,
		// and treats a match as the uuid to UPDATE — PUT-semantically, so every
		// field the payload omits is NULLED.
		//
		// This path is `#[PublicPage]` and runs `_rbac: false`, so nothing
		// downstream would have refused it. A share grants the holder the right
		// to ADD objects; without this it also granted the right to overwrite
		// every existing object in the shared register/schema.
		//
		// The organisation pin below was already guarding the sibling half of
		// this — "a federated writer can never plant an object into another
		// organisation" — but `+` preserves the LEFT operand's keys, so a
		// caller-supplied `@self: {id: …}` survived the merge untouched.
		unset($data['id'], $data['uuid']);
		$self = (array)($data['@self'] ?? []);
		unset($self['id'], $self['uuid']);

		// Pin the object to the sharing organisation — a federated writer can
		// never plant an object into another organisation.
		//
		// ASSIGNED, not merged. This was `$self + ['organisation' => …]`, and
		// `+` keeps the LEFT operand's keys: a caller who supplied
		// `@self: {organisation: 'somebody-else'}` kept it, so the pin this
		// comment describes did not hold. The same `+` is what let a supplied
		// `@self.id` through. A pin has to overwrite, or it is a default.
		//
		// The payload's value alone is not the pin that holds: SaveObject only
		// honours `@self.organisation` from an admin or a verified member, and a
		// token request has no user, so it was dropped and the object landed in
		// the DEFAULT organisation. The pin that holds is SaveActor's trusted
		// organisation, which SaveObject applies to a new object whatever the
		// session. The check after the save refuses (and removes) anything that
		// still landed elsewhere.
		$self['organisation'] = $share->getOrganisation();
		$data['@self'] = $self;

		return $data;
	}//end newObjectPayload()

	/**
	 * Save a new object into the share's register and schema, as the sharing organisation.
	 *
	 * Runs without RBAC and without the organisation filter: the share is the
	 * authorisation, and SaveActor's trusted organisation is the pin that holds.
	 *
	 * @param FederatedShare       $share The writable share.
	 * @param array<string, mixed> $data  The payload from newObjectPayload().
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	private function saveNewObject(FederatedShare $share, array $data): ObjectEntity {
		return $this->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $share->getRegister(), schema: $share->getSchema()),
				actor: new SaveActor(organisation: $share->getOrganisation())
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveNewObject()

	/**
	 * Save a new object and keep it only when it landed in the share's organisation.
	 *
	 * @param FederatedShare       $share The writable share.
	 * @param array<string, mixed> $data  The payload from newObjectPayload().
	 *
	 * @return ObjectEntity|null The saved object, or null when it landed elsewhere and was removed.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	private function saveNewObjectInPlace(FederatedShare $share, array $data): ?ObjectEntity {
		$saved = $this->saveNewObject(share: $share, data: $data);
		if ($saved->getOrganisation() !== $share->getOrganisation()) {
			$this->removeMisplacedObject(saved: $saved, share: $share);
			return null;
		}

		return $saved;
	}//end saveNewObjectInPlace()

	/**
	 * Remove an object a token create stored outside the share's organisation.
	 *
	 * @param ObjectEntity   $saved The object the save returned.
	 * @param FederatedShare $share The share it was written through.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	private function removeMisplacedObject(ObjectEntity $saved, FederatedShare $share): void {
		$this->logger->error(
			'[Federation] a token create landed outside the share organisation; removing it',
			['share' => $share->getId(), 'expected' => $share->getOrganisation(), 'stored' => $saved->getOrganisation()]
		);
		try {
			$this->deleteInShare(share: $share, uuid: (string)$saved->getUuid());
		} catch (Throwable $e) {
			$this->logger->error('[Federation] could not remove a misplaced object: ' . $e->getMessage());
		}
	}//end removeMisplacedObject()

	/**
	 * Update a shared object (read-write shares only).
	 *
	 * @param string $shareToken The scoped bearer share token.
	 * @param string $id The object id/uuid.
	 *
	 * @return JSONResponse The updated object, or an error.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	#[FrontpageRoute(verb: 'PUT', url: '/api/federation/{shareToken}/objects/{id}', requirements: ['id' => '[^/]+', 'shareToken' => '[^/]+'])]
	public function updateObject(string $shareToken, string $id): JSONResponse {
		$target = $this->writableTarget(shareToken: $shareToken, id: $id, verb: 'update');
		if ($target instanceof JSONResponse) {
			return $target;
		}

		try {
			$saved = $this->updateInShare(target: $target);
		} catch (Throwable $e) {
			return $this->serverError(log: '[Federation] update object failed: ' . $e->getMessage(), error: 'Could not update object');
		}

		return new JSONResponse(data: $this->reach->rendered(share: $target['share'], object: $saved));
	}//end updateObject()

	/**
	 * Save the request's payload over the object a write target names, without RBAC or the organisation filter.
	 *
	 * @param array{share: FederatedShare, uuid: string} $target The target writableTarget() returned.
	 *
	 * @return ObjectEntity The saved object.
	 */
	private function updateInShare(array $target): ObjectEntity {
		$share = $target['share'];
		return $this->objectService->saveObject(
			object: $this->updatePayload(share: $share),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $share->getRegister(), schema: $share->getSchema()),
				uuid: $target['uuid']
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end updateInShare()

	/**
	 * The update payload from the request, route params removed and the sharing organisation pinned.
	 *
	 * @param FederatedShare $share The writable share.
	 *
	 * @return array<string, mixed> The payload to save over the addressed object.
	 */
	private function updatePayload(FederatedShare $share): array {
		$data = (array)$this->request->getParams();
		unset($data['shareToken'], $data['id'], $data['_route']);
		// Assigned, as on create: `+` would keep a caller-supplied organisation.
		$self = (array)($data['@self'] ?? []);
		$self['organisation'] = $share->getOrganisation();
		$data['@self'] = $self;

		return $data;
	}//end updatePayload()

	/**
	 * Delete a shared object (read-write shares only).
	 *
	 * @param string $shareToken The scoped bearer share token.
	 * @param string $id The object id/uuid.
	 *
	 * @return JSONResponse Success, or an error.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/federation/{shareToken}/objects/{id}', requirements: ['id' => '[^/]+', 'shareToken' => '[^/]+'])]
	public function deleteObject(string $shareToken, string $id): JSONResponse {
		$target = $this->writableTarget(shareToken: $shareToken, id: $id, verb: 'delete');
		if ($target instanceof JSONResponse) {
			return $target;
		}

		try {
			$deleted = $this->deleteInShare(share: $target['share'], uuid: $target['uuid']);
		} catch (ReferentialIntegrityException $e) {
			return new JSONResponse(data: ['error' => self::blockedDeleteMessage(refusal: $e)], statusCode: Http::STATUS_CONFLICT);
		} catch (Throwable $e) {
			return $this->serverError(log: '[Federation] delete object failed: ' . $e->getMessage(), error: 'Could not delete object');
		}

		return new JSONResponse(data: ['deleted' => $deleted]);
	}//end deleteObject()

	/**
	 * Delete an object in the share's register and schema, cascading only to objects the share reaches.
	 *
	 * @param FederatedShare $share The writable share.
	 * @param string         $uuid  The uuid of the object to delete.
	 *
	 * @return bool Whether the object was deleted.
	 */
	private function deleteInShare(FederatedShare $share, string $uuid): bool {
		return $this->objectService->deleteObject(
			deletion: new ObjectDeletion(
				uuid: $uuid,
				target: new ObjectFindTarget(register: $share->getRegister(), schema: $share->getSchema()),
				reach: fn (string $id): bool => $id !== '' && $this->reach->reachableEntity(share: $share, id: $id) !== null
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end deleteInShare()

	/**
	 * Whether a share's scope covers an object about to be created.
	 *
	 * A schema or register share covers any new object in its table. An object share
	 * grants one existing object, so it covers none. A query share covers a new object
	 * only when each of its conditions is a plain value (or list of values) on a property
	 * the payload sets to that value; a condition this check cannot read, such as an
	 * operator, `_ids` or a search, covers nothing.
	 *
	 * @param FederatedShare       $share The share being served.
	 * @param array<string, mixed> $data  The payload to create.
	 *
	 * @return bool Whether the create falls inside the share.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	private function scopeAdmitsNewObject(FederatedShare $share, array $data): bool {
		if ($share->getScope() === 'object') {
			return false;
		}

		if ($share->getScope() !== 'query') {
			return true;
		}

		if (is_array($share->getQueryFilter()) === false) {
			return false;
		}

		return (new PlainQueryMatch())->admits(filters: $this->reach->scopeConfig(share: $share)['filters'], data: $data);
	}//end scopeAdmitsNewObject()

	/**
	 * Why a federated delete was blocked by the objects it would change.
	 *
	 * @param ReferentialIntegrityException $refusal The refusal.
	 *
	 * @return string The message.
	 */
	private static function blockedDeleteMessage(ReferentialIntegrityException $refusal): string {
		foreach ($refusal->getAnalysis()->blockers as $blocker) {
			if (($blocker['reason'] ?? null) === 'out_of_reach') {
				return 'The delete would change or remove objects outside this share, so it was not carried out.';
			}
		}

		return 'Other objects refer to this object, so it was not deleted.';
	}//end blockedDeleteMessage()

	/**
	 * Resolve a share that grants write access (accepted, read-write, bound to an organisation), or null.
	 *
	 * @param string $shareToken The scoped bearer share token.
	 *
	 * @return FederatedShare|null The writable share, else null.
	 */
	private function resolveWritableShare(string $shareToken): ?FederatedShare {
		$share = $this->resolveAcceptedShare(shareToken: $shareToken);
		if ($share === null || $share->getPermissions() !== 'read-write' || (string)$share->getOrganisation() === '') {
			return null;
		}

		return $share;
	}//end resolveWritableShare()

	/**
	 * The writable share when it may write the object, else the response that refuses the write.
	 *
	 * @param string $shareToken The scoped bearer share token.
	 * @param string $id         The object id/uuid taken from the URL.
	 * @param string $verb       The write verb, judged against the recipient's deny rules.
	 *
	 * @return array{share: FederatedShare, uuid: string}|JSONResponse The share and the uuid of the
	 *                                                                 object it may write, or a 403, 404 or 500 response.
	 */
	private function writableTarget(string $shareToken, string $id, string $verb): array|JSONResponse {
		$share = $this->resolveWritableShare(shareToken: $shareToken);
		if ($share === null) {
			return new JSONResponse(data: ['error' => 'Invalid share or read-only'], statusCode: Http::STATUS_FORBIDDEN);
		}

		$target = $this->lookedUpWriteTarget(share: $share, id: $id);
		if ($target instanceof JSONResponse) {
			return $target;
		}

		// The recipient is a principal: a deny on the write verb refuses it, as it would refuse a local caller.
		if ($this->remoteRecipients->refuses(share: $share, object: $target, verb: $verb) === true) {
			return new JSONResponse(data: ['error' => 'Not permitted for this recipient'], statusCode: Http::STATUS_FORBIDDEN);
		}

		return ['share' => $share, 'uuid' => (string) $target->getUuid()];
	}//end writableTarget()

	/**
	 * The object a write addresses when the share reaches it, else a 404 (not reached, or no uuid) or a 500 (lookup failed).
	 *
	 * @param FederatedShare $share The writable share being served.
	 * @param string         $id    The object id/uuid taken from the URL.
	 *
	 * @return ObjectEntity|JSONResponse The object, or the 404 or 500 response.
	 */
	private function lookedUpWriteTarget(FederatedShare $share, string $id): ObjectEntity|JSONResponse {
		try {
			$target = $this->reach->reachableEntity(share: $share, id: $id);
		} catch (Throwable $e) {
			$this->logger->error('[Federation] write target lookup failed: ' . $e->getMessage());
			return new JSONResponse(data: ['error' => 'Could not read shared object'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		// The write names the object the guard checked by its uuid; one without a uuid is not written.
		if ($target === null || (string) ($target->getUuid() ?? '') === '') {
			return new JSONResponse(data: ['error' => 'Not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return $target;
	}//end lookedUpWriteTarget()

	/**
	 * Describe a share (scope, register/schema, permissions) so the receiving
	 * instance can provision a shadow schema bound to the federated source.
	 *
	 * @param string $shareToken The scoped bearer share token.
	 *
	 * @return JSONResponse The share descriptor or an error.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	#[FrontpageRoute(verb: 'GET', url: '/api/federation/{shareToken}/meta', requirements: ['shareToken' => '[^/]+'])]
	public function meta(string $shareToken): JSONResponse {
		$share = $this->resolveAcceptedShare(shareToken: $shareToken);
		if ($share === null) {
			return self::shareRefused();
		}

		return new JSONResponse(
			data: [
				'scope' => $share->getScope(),
				'register' => $share->getRegister(),
				'schema' => $share->getSchema(),
				'permissions' => $share->getPermissions(),
			]
		);
	}//end meta()

	/**
	 * Resolve an outgoing, accepted share by token, or null.
	 *
	 * @param string $shareToken The scoped bearer share token.
	 *
	 * @return FederatedShare|null The share when valid + accepted, else null.
	 */
	private function resolveAcceptedShare(string $shareToken): ?FederatedShare {
		$share = $this->findShareByToken(shareToken: $shareToken);

		// Only outgoing shares are served here, and only once accepted.
		if ($share === null || self::isLiveOutgoing(share: $share) === false) {
			$this->registerFailedTokenAttempt();
			return null;
		}

		return $this->servableShare(share: $share);
	}//end resolveAcceptedShare()

	/**
	 * The share when its creator still holds what it hands out, else null (logged).
	 *
	 * Judged on every use, so a share stops serving the moment its creator loses access.
	 *
	 * @param FederatedShare $share A live outgoing share.
	 *
	 * @return FederatedShare|null The share, or null when it may not be served.
	 */
	private function servableShare(FederatedShare $share): ?FederatedShare {
		$refusal = $this->shareService->servingRefusal(share: $share);
		if ($refusal !== null) {
			$this->logger->warning(
				'[Federation] share not served: '.$refusal,
				['shareId' => $share->getId(), 'owner' => (string)$share->getOwner()]
			);
			return null;
		}

		return $share;
	}//end servableShare()

	/**
	 * The share a token names, or null when the token is empty, unknown or the lookup fails.
	 *
	 * @param string $shareToken The scoped bearer share token.
	 *
	 * @return FederatedShare|null The share, whatever its direction or status.
	 */
	private function findShareByToken(string $shareToken): ?FederatedShare {
		if ($shareToken === '') {
			return null;
		}

		try {
			return $this->shareMapper->findByToken(shareToken: $shareToken);
		} catch (DoesNotExistException $e) {
			return null;
		} catch (Throwable $e) {
			$this->logger->warning('[Federation] token lookup failed: ' . $e->getMessage());
			return null;
		}
	}//end findShareByToken()

	/**
	 * Whether a share is outgoing and neither revoked nor declined.
	 *
	 * @param FederatedShare $share The share a token named.
	 *
	 * @return bool True when the share may be served from this side.
	 */
	private static function isLiveOutgoing(FederatedShare $share): bool {
		return $share->getDirection() === 'outgoing' && $share->getStatus() !== 'revoked' && $share->getStatus() !== 'declined';
	}//end isLiveOutgoing()

	/**
	 * Record a failed share-token presentation with the brute-force throttler.
	 *
	 * Every federation endpoint is `#[PublicPage]` and the share token is the
	 * ONLY credential, so an unthrottled endpoint lets a caller guess tokens at
	 * line rate — and three of these endpoints WRITE (`createObject`,
	 * `updateObject`, `deleteObject`).
	 *
	 * This sits in the shared resolver rather than in each of the six call
	 * sites deliberately: a guard added per-endpoint is a guard that the
	 * seventh endpoint forgets. It also registers the attempt where the failure
	 * is actually known, rather than relying on the caller to remember to
	 * throttle its own response.
	 *
	 * `sleepDelayOrThrowOnMax()` is NOT called here, and that is only safe
	 * because every endpoint carries `#[BruteForceProtection]`. The framework's
	 * BruteForceMiddleware calls it on the way IN, per request, using the
	 * attribute's action. Registering without that attribute would write a
	 * counter nobody ever reads — an attempt log, not a control. (That is
	 * exactly what the first draft of this change did.)
	 *
	 * Enforcing on the way in rather than here also keeps a legitimate peer
	 * holding a valid token from being delayed by another peer's failures:
	 * the delay is keyed to the failing address.
	 *
	 * @return void
	 */
	private function registerFailedTokenAttempt(): void {
		try {
			$this->throttler->registerAttempt(
				action: self::THROTTLE_ACTION,
				ip: $this->request->getRemoteAddress()
			);
		} catch (Throwable $e) {
			// Never let throttler bookkeeping turn a 404 into a 500.
			$this->logger->warning('[Federation] throttler registerAttempt failed: ' . $e->getMessage());
		}
	}//end registerFailedTokenAttempt()

	/**
	 * The records a share may serve, rendered for it (see FederatedShareReach::visible()).
	 *
	 * @param array<int, mixed> $objects The records found.
	 * @param FederatedShare    $share   The share being served.
	 *
	 * @return array<int, array<string, mixed>> The visible records, rendered.
	 */
	private function applyShareVisibility(array $objects, FederatedShare $share): array {
		return $this->reach->visible(objects: $objects, share: $share);
	}//end applyShareVisibility()
}//end class
