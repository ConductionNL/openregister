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

use OCA\OpenRegister\Controller\Support\FederatedObjectChanges;
use OCA\OpenRegister\Controller\Support\FederatedObjectCreates;
use OCA\OpenRegister\Controller\Support\FederatedShareLookup;
use OCA\OpenRegister\Controller\Support\FederatedShareReach;
use OCA\OpenRegister\Controller\Support\FederatedSharePage;
use OCA\OpenRegister\Controller\Support\FederatedWriteTargets;
use OCA\OpenRegister\Controller\Support\FederationControllerServices;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Exception\FederatedShareNotDeliveredException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\ReferentialIntegrityException;
use OCA\OpenRegister\Service\FederationShareServiceInterface;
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
use Psr\Log\LoggerInterface;
use Throwable;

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
		'fields'            => null,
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
	 * Share management (list/create/revoke).
	 *
	 * @var FederationShareServiceInterface
	 */
	private readonly FederationShareServiceInterface $shareService;

	/**
	 * What a share reaches, its scope config and serve context, and how it renders a record.
	 *
	 * @var FederatedShareReach
	 */
	private readonly FederatedShareReach $reach;

	/**
	 * Finds a share by token.
	 *
	 * @var FederatedShareLookup
	 */
	private readonly FederatedShareLookup $lookup;

	/**
	 * Creates objects through a share.
	 *
	 * @var FederatedObjectCreates
	 */
	private readonly FederatedObjectCreates $creates;

	/**
	 * Updates and deletes objects through a share.
	 *
	 * @var FederatedObjectChanges
	 */
	private readonly FederatedObjectChanges $changes;

	/**
	 * Judges what an update, delete or create through a share may write.
	 *
	 * @var FederatedWriteTargets
	 */
	private readonly FederatedWriteTargets $writeTargets;

	/**
	 * Reads one page of a share's objects in the share's serve context.
	 *
	 * @var FederatedSharePage
	 */
	private readonly FederatedSharePage $pages;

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
		$this->shareService = $services->shareService;
		$this->reach = new FederatedShareReach(services: $services);
		$this->lookup = new FederatedShareLookup(services: $services, logger: $logger);
		$this->creates = new FederatedObjectCreates(services: $services, logger: $logger);
		$this->changes = new FederatedObjectChanges(services: $services);
		$this->writeTargets = new FederatedWriteTargets(services: $services, logger: $logger);
		$this->pages        = new FederatedSharePage(services: $services);
	}//end __construct()

	/**
	 * List the active organisation's federated shares.
	 *
	 * @no-admin-idor-exempt Tenancy is enforced in the query, not in this body:
	 *       `FederationShareService::listShares()` reads through
	 *       `FederatedShareMapper::findAll()`, which applies
	 *       `MultiTenancyTrait::applyOrganisationScope()` and fails CLOSED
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
	 *       `MultiTenancyTrait::applyOrganisationScope()`. Another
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
		$share = $this->lookup->resolveAcceptedShare(shareToken: $shareToken, ip: $this->request->getRemoteAddress());
		if ($share === null) {
			return self::shareRefused();
		}

		try {
			$objects = $this->requestedPage(share: $share);
		} catch (Throwable $e) {
			return $this->serverError(log: '[Federation] serve objects failed: ' . self::failureOf(error: $e), error: 'Could not read shared objects');
		}

		$objects = $this->applyShareVisibility(objects: $objects, share: $share);

		return new JSONResponse(data: ['results' => $objects, 'total' => count($objects)]);
	}//end objects()

	/**
	 * The page of a share's objects this request asks for (`_limit`, `_offset`, `_search`).
	 *
	 * @param FederatedShare $share The accepted share.
	 *
	 * @return array<int, array<string, mixed>> The objects on that page.
	 *
	 * @throws Throwable When the objects cannot be read.
	 */
	private function requestedPage(FederatedShare $share): array {
		return $this->pages->served(
			share: $share,
			page: [
				'limit' => (int)$this->request->getParam('_limit', 50),
				'offset' => (int)$this->request->getParam('_offset', 0),
				'search' => $this->request->getParam('_search'),
			]
		);
	}//end requestedPage()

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
		$share = $this->lookup->resolveAcceptedShare(shareToken: $shareToken, ip: $this->request->getRemoteAddress());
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
		$share = $this->lookup->resolveWritableShare(shareToken: $shareToken, ip: $this->request->getRemoteAddress());
		if ($share === null) {
			return new JSONResponse(data: ['error' => 'Invalid share or read-only'], statusCode: Http::STATUS_FORBIDDEN);
		}

		$data = (array)$this->request->getParams();
		unset($data['shareToken'], $data['_route']);

		if ($this->writeTargets->admitsNewObject(share: $share, data: $data) === false) {
			return new JSONResponse(data: ['error' => 'This share does not cover the object to create'], statusCode: Http::STATUS_FORBIDDEN);
		}

		return $this->creates->createdResponse(share: $share, data: $data);
	}//end createObject()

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
		$target = $this->writeTargets->writableTarget(shareToken: $shareToken, ip: $this->request->getRemoteAddress(), id: $id, verb: 'update');
		if ($target instanceof JSONResponse) {
			return $target;
		}

		try {
			$saved = $this->changes->updateInShare(target: $target, params: (array)$this->request->getParams());
		} catch (Throwable $e) {
			return $this->serverError(log: '[Federation] update object failed: ' . $e->getMessage(), error: 'Could not update object');
		}

		return new JSONResponse(data: $this->reach->rendered(share: $target['share'], object: $saved));
	}//end updateObject()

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
		$target = $this->writeTargets->writableTarget(shareToken: $shareToken, ip: $this->request->getRemoteAddress(), id: $id, verb: 'delete');
		if ($target instanceof JSONResponse) {
			return $target;
		}

		try {
			$deleted = $this->changes->deleteInShare(share: $target['share'], uuid: $target['uuid']);
		} catch (ReferentialIntegrityException $e) {
			return new JSONResponse(data: ['error' => $this->changes->blockedDeleteMessage(refusal: $e)], statusCode: Http::STATUS_CONFLICT);
		} catch (Throwable $e) {
			return $this->serverError(log: '[Federation] delete object failed: ' . $e->getMessage(), error: 'Could not delete object');
		}

		return new JSONResponse(data: ['deleted' => $deleted]);
	}//end deleteObject()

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
		$share = $this->lookup->resolveAcceptedShare(shareToken: $shareToken, ip: $this->request->getRemoteAddress());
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
