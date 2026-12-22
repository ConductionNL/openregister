<?php

/**
 * CredentialController — owner-scoped credential CRUD + the guarded broker endpoint.
 *
 * Exposes the credential-broker HTTP surface (design.md D4/D5):
 *   - GET    /api/credentials                       list the caller's own credentials (metadata only)
 *   - POST   /api/credentials                       create a credential + store its secret to the vault
 *   - PUT    /api/credentials/{id}                  update metadata / allowedApps (owner only), optional rotation
 *   - DELETE /api/credentials/{id}                  delete the object + the vault secret (owner only)
 *   - POST   /api/credentials/apps/{appId}/register register/rotate an app signing secret (admin only; returned once)
 *   - POST   /api/credentials/{id}/request          the broker call (app token in the X-Credential-Token header)
 *   - POST   /api/credentials/{id}/session-request  the browser broker call (session auth + CSRF; app id in the body)
 *
 * Every endpoint is `#[NoAdminRequired]` with a per-object owner IDOR guard (ADR-005);
 * identity comes only from `IUserSession`. For the token broker call the app id comes
 * ONLY from the verified signed token; for the session broker call it comes from the
 * request body but the owner guard still fires against the session user. The stored
 * secret is NEVER returned in any response; client errors are static and generic.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Controller\Support\CredentialBrokerCalls;
use OCA\OpenRegister\Controller\Support\CredentialControllerServices;
use OCA\OpenRegister\Controller\Support\CredentialCreation;
use OCA\OpenRegister\Controller\Support\CredentialUpdateWrite;
use OCA\OpenRegister\Controller\Support\CredentialDeletion;
use OCA\OpenRegister\Controller\Support\CredentialListing;
use OCA\OpenRegister\Controller\Support\CredentialShareRequest;
use OCA\OpenRegister\Controller\Support\CredentialProviderListings;
use OCA\OpenRegister\Controller\Support\CredentialsSharedWithCaller;
use OCA\OpenRegister\Controller\Support\CredentialUpdateTarget;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\CredentialUpdateRequests;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Sharing\SharePrincipalDeriverInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * HTTP controller for owner-scoped credentials and the constrained broker call.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) Two over, from the owner-only share
 * API (shares / updateShares / sharedWithMe). Every public method here is one HTTP
 * endpoint; the count is the size of the credential surface, and splitting it across
 * controllers to satisfy a metric would scatter one resource's routes.
 */
class CredentialController extends Controller {
	/**
	 * The personal (owner-scoped) credential scope — the default when absent.
	 *
	 * @var string
	 */
	private const SCOPE_PERSONAL = 'personal';

	/**
	 * The organisation (membership-scoped) credential scope.
	 *
	 * @var string
	 */
	private const SCOPE_ORGANISATION = 'organisation';

	/**
	 * OR object CRUD for credential metadata.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * The controller's injected services.
	 *
	 * @var CredentialControllerServices
	 */
	private readonly CredentialControllerServices $services;

	/**
	 * Creating a credential, over this request.
	 *
	 * @var CredentialCreation
	 */
	private readonly CredentialCreation $creation;

	/**
	 * Writing credential updates and share lists to their row.
	 *
	 * @var CredentialUpdateWrite
	 */
	private readonly CredentialUpdateWrite $updateWrite;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Current request.
	 * @param CredentialControllerServices $services The credential controller services.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		CredentialControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;
		$this->objectService = $services->vault->objectService;
		$this->creation = new CredentialCreation(services: $services, request: $request);
		$this->updateWrite = new CredentialUpdateWrite(services: $services);
	}//end __construct()

	/**
	 * GET /api/credentials — list credential metadata (never a secret).
	 *
	 * `?scope=organisation` lists the caller's active organisation's credentials
	 * (visible to any member — D4). No scope, or `?scope=personal`, lists the
	 * caller's OWN personal credentials, unchanged.
	 *
	 * @return JSONResponse The credential metadata (metadata only; never a secret).
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$uid = $this->currentUid();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->requestedScope() === self::SCOPE_ORGANISATION) {
			return $this->listing()->indexOrganisation(uid: $uid);
		}

		$objects = $this->listing()->listCredentialObjects();
		if ($objects instanceof JSONResponse) {
			return $objects;
		}

		return new JSONResponse(['results' => $this->listing()->ownPersonal(objects: $objects, uid: $uid)]);
	}//end index()

	/**
	 * GET /api/credentials/providers — list the read-only provider catalogue (id + title only).
	 *
	 * Powers the settings-UI provider picker. Exposes ONLY the identifier and title — never a
	 * secret (there is none in the catalogue) and never the allow-rules (an internal guardrail).
	 *
	 * @return JSONResponse `{results: Array<{identifier, title}>}`.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-the-provider-listing-exposes-origin-and-status-but-never-allow-rules
	 */
	#[NoAdminRequired]
	public function providers(): JSONResponse {
		if ($this->currentUid() === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(['results' => (new CredentialProviderListings(services: $this->services))->all()]);
	}//end providers()

	/**
	 * POST /api/credentials — create a credential and store its secret to the vault.
	 *
	 * Body: `{name, provider, allowedApps?, secret?, scope?, organisation?}`. The
	 * secret (if given) is written straight to the vault under the new object UUID
	 * (its scope's vault owner) — never persisted to the OR object.
	 *
	 * This method owns only the REQUEST half — parsing, provider-catalogue validation,
	 * and the organisation-administrator gate. The mint itself (metadata object + vault
	 * secret, atomic) belongs to {@see CredentialBrokerService::mintCredential()} so an in-process
	 * caller without an HTTP session mints through the exact same path (ADR-022).
	 *
	 * Personal (scope absent / `personal`): unchanged — any authenticated user may
	 * create their own. Organisation (`scope = organisation`): the `organisation`
	 * defaults to the caller's active organisation when omitted, and the caller MUST
	 * be an administrator of that organisation (or a Nextcloud admin) — design D4.
	 *
	 * @return JSONResponse The created credential metadata, or a static error.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	#[NoAdminRequired]
	public function create(): JSONResponse {
		$uid = $this->currentUid();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$mint = $this->creation->requested(scope: $this->requestedScope());
		if ($mint === null) {
			return new JSONResponse(['message' => 'Invalid credential request'], Http::STATUS_BAD_REQUEST);
		}

		// Organisation scope: resolve + admin-gate the owning organisation (D4). This is a
		// request/authz concern and stays here; the broker is handed the resolved value.
		$organisation = $this->creation->organisationFor(scope: $mint['scope'], uid: $uid);
		if ($organisation instanceof JSONResponse) {
			return $organisation;
		}

		return $this->creation->mint(mint: array_merge($mint, ['owner' => $uid, 'organisation' => $organisation]));
	}//end create()

	/**
	 * PUT /api/credentials/{id} — update metadata / allowedApps (owner only); optional rotation.
	 *
	 * @param string $id The credential UUID.
	 *
	 * @return JSONResponse The updated credential metadata, or a static error.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CredentialUpdateRequests is a stateless helper over its arguments; there is nothing to inject.
	 */
	#[NoAdminRequired]
	public function update(string $id): JSONResponse {
		$existing = $this->ensureManageable(id: $id, uid: $this->currentUid());
		if ($existing instanceof JSONResponse) {
			return $existing;
		}

		// Raw property bag (no `@self` envelope / `id`) — the update carries only
		// metadata, never a secret (there is none in the object).
		// The write goes to the row the guard checked, by its uuid, not by the identifier as sent.
		$stored = $existing->getObject();
		$update = CredentialUpdateRequests::fromRequest(request: $this->request);
		$data   = $this->updateWrite->acceptedUpdate(update: $update, stored: $stored);
		if ($data === null) {
			return new JSONResponse(['message' => 'Invalid credential request'], Http::STATUS_BAD_REQUEST);
		}

		$target = new CredentialUpdateTarget(
			id: $id,
			uuid: (string) $existing->getUuid(),
			scope: $this->scopeOf(data: $stored),
			rotated: $update->rotatedSecret()
		);

		return $this->updateWrite->rotateAndSave(data: $data, target: $target);
	}//end update()

	/**
	 * GET /api/credentials/{id}/shares — the principals this credential is shared with (owner only).
	 *
	 * @param string $id The credential UUID.
	 *
	 * @return JSONResponse The share list, or a static error.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-shares-are-discoverable-by-owner-and-recipient
	 */
	#[NoAdminRequired]
	public function shares(string $id): JSONResponse {
		$existing = $this->ensureManageable(id: $id, uid: $this->currentUid());
		if ($existing instanceof JSONResponse) {
			return $existing;
		}

		$data = $existing->getObject();
		$valid = $this->services->tokens->shareDeriver->validEntries(
			sharedWith: ($data[SharePrincipalDeriverInterface::PROP_SHARED_WITH] ?? null)
		);

		return new JSONResponse($this->shareRequest()->sharePayload(sharedWith: $valid, data: $data));
	}//end shares()

	/**
	 * PUT /api/credentials/{id}/shares — REPLACE the share list (owner only).
	 *
	 * Replace rather than add/remove: one idempotent write, no partial-update
	 * race between two owners editing the same list, and revocation is simply a
	 * PUT without that principal. It mirrors how `allowedApps` is already
	 * handled.
	 *
	 * Owner-only via {@see ensureManageable()} — the SAME guard update/destroy
	 * use, so a share recipient cannot widen the list or re-share onward
	 * (design D8: no organisation-admin path beyond the existing org-admin
	 * management of organisation-scoped credentials).
	 *
	 * The derived principal lists are recomputed here and any client-supplied
	 * value for them is discarded: they are outputs, and accepting them would let
	 * a caller grant itself access without appearing in `sharedWith` at all.
	 *
	 * @param string $id The credential UUID.
	 *
	 * @return JSONResponse The stored share list, or a static error.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-a-brokered-credential-carries-a-principal-share-list
	 */
	#[NoAdminRequired]
	public function updateShares(string $id): JSONResponse {
		$existing = $this->ensureManageable(id: $id, uid: $this->currentUid());
		if ($existing instanceof JSONResponse) {
			return $existing;
		}

		$valid = $this->shareRequest()->requestedShareEntries();
		if ($valid instanceof JSONResponse) {
			return $valid;
		}

		return $this->saveShares(existing: $existing, sharedWith: $valid);
	}//end updateShares()

	/**
	 * Store the share list on the credential, with its derived principal lists recomputed.
	 *
	 * @param ObjectEntity                     $existing   The credential the guard checked.
	 * @param array<int, array<string, mixed>> $sharedWith The validated share entries.
	 *
	 * @return JSONResponse The stored share list, or the static 500.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-a-brokered-credential-carries-a-principal-share-list
	 */
	private function saveShares(ObjectEntity $existing, array $sharedWith): JSONResponse {
		$data = $existing->getObject();
		$data[SharePrincipalDeriverInterface::PROP_SHARED_WITH] = $sharedWith;
		$data = $this->services->tokens->shareDeriver->apply(object: $data);

		try {
			$saved = $this->updateWrite->saveCredentialData(data: $data, uuid: (string) $existing->getUuid());
		} catch (Throwable $e) {
			return new JSONResponse(['message' => 'Unable to update shares'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$savedData = $saved->getObject();

		return new JSONResponse(
			$this->shareRequest()->sharePayload(
				sharedWith: ($savedData[SharePrincipalDeriverInterface::PROP_SHARED_WITH] ?? []),
				data: $savedData
			)
		);
	}//end saveShares()

	/**
	 * GET /api/credentials/shared-with-me — credentials shared with the caller.
	 *
	 * Matches the caller directly and through every group they belong to. Returns
	 * METADATA ONLY, like every other credential response: a recipient can use a
	 * shared credential through the broker but never sees the secret
	 * (ADR-004 Rule 1).
	 *
	 * @return JSONResponse The credentials shared with the caller, or a static error.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-shares-are-discoverable-by-owner-and-recipient
	 */
	#[NoAdminRequired]
	public function sharedWithMe(): JSONResponse {
		$uid = $this->currentUid();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$shared = (new CredentialsSharedWithCaller(services: $this->services))->listFor(uid: $uid);
		} catch (Throwable $e) {
			return new JSONResponse(['message' => 'Unable to list shared credentials'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(['results' => $shared, 'total' => count($shared)]);
	}//end sharedWithMe()

	/**
	 * DELETE /api/credentials/{id} — delete the object and its vault secret (owner only).
	 *
	 * Refused with 409 and the list of references while an app still points at it (#2706).
	 *
	 * @param string $id The credential UUID.
	 *
	 * @return JSONResponse An empty success payload, or a static error.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	#[NoAdminRequired]
	public function destroy(string $id): JSONResponse {
		$uid = $this->currentUid();
		$existing = $this->ensureManageable(id: $id, uid: $uid);
		if ($existing instanceof JSONResponse) {
			return $existing;
		}

		$uuid  = (string) $existing->getUuid();
		$scope = $this->scopeOf(data: $existing->getObject());

		$inUse = $this->deletion()->stillReferenced(uuid: $uuid);
		if ($inUse !== null) {
			return $inUse;
		}

		return $this->deletion()->deleteCredential(uuid: $uuid, scope: $scope);
	}//end destroy()

	/**
	 * POST /api/credentials/apps/{appId}/register — register/rotate an app signing secret.
	 *
	 * Admin-only (safest testable posture): the returned secret is shown ONCE and is
	 * never retrievable afterward. Consuming apps use it to sign their broker tokens.
	 *
	 * @param string $appId The consuming app's id.
	 *
	 * @return JSONResponse `{appId, secret}` once, or a static error.
	 *
	 * @auth admin-only Mints a signing secret a consuming app uses to authenticate every later
	 *       broker call, returned once and never retrievable again. The body already required
	 *       admin; the #[NoAdminRequired] that used to sit here declared the opposite, so the
	 *       posture on the method contradicted the posture in the docblock and in the code.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function registerApp(string $appId): JSONResponse {
		$uid = $this->currentUid();
		if ($uid === null || $this->services->session->groupManager->isAdmin($uid) === false) {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		// At most 32 characters: the key is `openregister/credential-app-key/` (32) plus
		// the id, and Nextcloud's credential vault keeps it in a 64-character column.
		if (preg_match('/^[a-z0-9_-]{1,32}$/D', $appId) !== 1) {
			return new JSONResponse(['message' => 'Invalid app id'], Http::STATUS_BAD_REQUEST);
		}

		$secret = $this->services->tokens->tokenService->registerApp(appId: $appId);

		return new JSONResponse(['appId' => $appId, 'secret' => $secret], Http::STATUS_CREATED);
	}//end registerApp()

	/**
	 * POST /api/credentials/{id}/request — the guarded broker call.
	 *
	 * The calling app id is taken ONLY from the verified `X-Credential-Token` header
	 * (never a body field). Body: `{method, path, headers?, body?}`.
	 *
	 * NEVER forwards an acting user (credential-doriath-leaf design D-K): on the
	 * HTTP path identity is session-only — the broker's optional `actingUserId`
	 * parameter is deliberately NOT read from any request field here, so any
	 * caller-supplied acting-user value is ignored entirely and a broker call
	 * carrying one is by construction an in-process PHP caller.
	 *
	 * @param string $id The credential UUID.
	 *
	 * @return JSONResponse `{status, headers, body}` from the upstream, or a static error.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function brokerRequest(string $id): JSONResponse {
		if ($this->currentUid() === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$token = $this->request->getHeader('X-Credential-Token');
		$method = (string)$this->request->getParam('method', 'GET');
		$path = (string)$this->request->getParam('path', '');

		$calls = $this->brokerCalls();

		return $calls->brokered(
			call: fn (): array => $calls->tokenBrokeredRequest(
				id: $id,
				call: ['token' => $token, 'method' => $method, 'path' => $path]
			)
		);
	}//end brokerRequest()

	/**
	 * POST /api/credentials/{id}/session-request — the session-authenticated browser broker call.
	 *
	 * The browser-side counterpart to {@see brokerRequest()}: a manifest-driven app's
	 * frontend (nc-vue) makes a constrained brokered outbound call through OpenRegister
	 * WITHOUT holding the secret and WITHOUT minting a signed HMAC token. Identity is the
	 * logged-in Nextcloud SESSION user and the request MUST carry the CSRF `requesttoken`
	 * — this method is deliberately NOT `#[NoCSRFRequired]`, the key difference from the
	 * token endpoint which is CSRF-exempt for server / cross-runtime callers.
	 *
	 * The calling app id is taken from the `appId` body field (the manifest app id). A
	 * call that carries the per-app session nonce (#2718) is admitted only for the app
	 * whose page the server rendered it for; within one browser origin that still binds
	 * the booted page, not the code that sends the call. The
	 * owner IDOR guard still fires because the broker resolves the owner identity from the
	 * SESSION user (design D-K: session identity wins unconditionally), so a user can never
	 * use a credential they do not own via this endpoint. No `actingUserId` is ever
	 * forwarded — the session path lets the broker evaluate the owner guard against the
	 * current session user naturally.
	 *
	 * Body: `{appId, method?, path, headers?, body?}`.
	 *
	 * @param string $id The credential UUID.
	 *
	 * @return JSONResponse `{status, headers, body}` from the upstream, or a static error.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	#[NoAdminRequired]
	public function sessionBrokerRequest(string $id): JSONResponse {
		if ($this->currentUid() === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$appId = trim((string)$this->request->getParam('appId', ''));
		$calls = $this->brokerCalls();
		if ($appId === '' || $calls->appNonceAdmits(appId: $appId) === false) {
			return new JSONResponse(['message' => 'Request not permitted'], Http::STATUS_FORBIDDEN);
		}

		return $calls->brokered(call: fn (): array => $calls->sessionBrokerCall(id: $id, appId: $appId));
	}//end sessionBrokerRequest()

	/**
	 * Resolve the current user's id, or null when unauthenticated.
	 *
	 * @return string|null The current UID, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function currentUid(): ?string {
		return $this->services->session->userSession->getUser()?->getUID();
	}//end currentUid()

	/**
	 * Load a credential and enforce the scope-aware management guard (D4).
	 *
	 * Personal (scope absent / `personal`): the per-object owner IDOR guard,
	 * UNCHANGED — the caller must be the credential `owner`. Organisation
	 * (`scope = organisation`): the caller must be an administrator of the
	 * credential's `organisation` (or a Nextcloud admin).
	 *
	 * @param string $id The credential UUID.
	 * @param string|null $uid The current user's UID (null when unauthenticated).
	 *
	 * @return ObjectEntity|JSONResponse The manageable entity, or a static error response.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function ensureManageable(string $id, ?string $uid): ObjectEntity|JSONResponse {
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$object = $this->loadCredential(id: $id);

		$refusal = $this->refuseManagement(object: $object, uid: $uid);
		if ($refusal !== null || $object === null) {
			return ($refusal ?? new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN));
		}

		return $object;
	}//end ensureManageable()

	/**
	 * Load a credential without RBAC (the management guard decides), or null when it does not load.
	 *
	 * @param string $id The credential UUID.
	 *
	 * @return ObjectEntity|null The credential, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function loadCredential(string $id): ?ObjectEntity {
		try {
			return (new WriteCause())->asLookup(fn () => $this->objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: CredentialBrokerService::REGISTER, schema: CredentialBrokerService::SCHEMA),
				_rbac: false
			));
		} catch (Throwable $e) {
			return null;
		}
	}//end loadCredential()

	/**
	 * Refuse a credential the caller may not manage, with one uniform 403.
	 *
	 * Never distinguishes "missing" from "not yours". A row without a uuid is
	 * refused too, since its writes would have nothing to name it by.
	 *
	 * @param ObjectEntity|null $object The credential, or null when it did not load.
	 * @param string            $uid    The caller.
	 *
	 * @return JSONResponse|null The 403, or null when the caller may manage it.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function refuseManagement(ObjectEntity|null $object, string $uid): JSONResponse|null {
		if ($object === null || (string) $object->getUuid() === '') {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		if ($this->scopeOf(data: $object->getObject()) === self::SCOPE_ORGANISATION) {
			return $this->refuseOrganisationManagement(object: $object, uid: $uid);
		}

		// Personal — the per-object owner IDOR guard, unchanged.
		if ($object->getOwner() !== $uid) {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end refuseManagement()

	/**
	 * Refuse an organisation credential to anybody but an administrator of its organisation.
	 *
	 * @param ObjectEntity $object The organisation-scoped credential.
	 * @param string       $uid    The caller.
	 *
	 * @return JSONResponse|null The 403, or null when the caller administers the organisation.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function refuseOrganisationManagement(ObjectEntity $object, string $uid): ?JSONResponse {
		$organisation = (string)($object->getObject()['organisation'] ?? '');
		if ($organisation === '' || $this->services->tokens->organisationService->isOrganisationAdmin($organisation, $uid) === false) {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end refuseOrganisationManagement()

	/**
	 * Resolve the requested scope from the request (body `scope` / query `scope`).
	 *
	 * Anything other than `organisation` (including absent) resolves to `personal`
	 * so the personal path is the safe default (design D1/D5).
	 *
	 * @return string The requested scope (`personal`|`organisation`).
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function requestedScope(): string {
		$scope = strtolower(trim((string)$this->request->getParam('scope', self::SCOPE_PERSONAL)));
		if ($scope === self::SCOPE_ORGANISATION) {
			return self::SCOPE_ORGANISATION;
		}

		return self::SCOPE_PERSONAL;
	}//end requestedScope()

	/**
	 * Resolve a stored credential's scope from its property bag (absent ⇒ personal).
	 *
	 * @param array<string, mixed> $data The credential's property bag.
	 *
	 * @return string The scope (`personal`|`organisation`).
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function scopeOf(array $data): string {
		if ((string)($data['scope'] ?? self::SCOPE_PERSONAL) === self::SCOPE_ORGANISATION) {
			return self::SCOPE_ORGANISATION;
		}

		return self::SCOPE_PERSONAL;
	}//end scopeOf()

	/**
	 * The broker-call helpers bound to this request.
	 *
	 * @return CredentialBrokerCalls The helpers.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function brokerCalls(): CredentialBrokerCalls {
		return new CredentialBrokerCalls(services: $this->services, request: $this->request);
	}//end brokerCalls()

	/**
	 * The delete helpers bound to this request.
	 *
	 * @return CredentialDeletion The helpers.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function deletion(): CredentialDeletion {
		return new CredentialDeletion(services: $this->services, request: $this->request);
	}//end deletion()

	/**
	 * The share-request helpers bound to this request.
	 *
	 * @return CredentialShareRequest The helpers.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md
	 */
	private function shareRequest(): CredentialShareRequest {
		return new CredentialShareRequest(services: $this->services, request: $this->request);
	}//end shareRequest()

	/**
	 * The listing helpers bound to this request.
	 *
	 * @return CredentialListing The helpers.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function listing(): CredentialListing {
		return new CredentialListing(services: $this->services, request: $this->request);
	}//end listing()
}//end class
