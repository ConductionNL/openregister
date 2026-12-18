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

use InvalidArgumentException;
use Closure;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Controller\Support\CredentialCaller;
use OCA\OpenRegister\Controller\Support\CredentialControllerServices;
use OCA\OpenRegister\Controller\Support\CredentialUpdateTarget;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialMint;
use OCA\OpenRegister\Service\Credential\CredentialMintOptions;
use OCA\OpenRegister\Service\Credential\CredentialRelinkRequiredException;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\CredentialUpdateRequestInterface;
use OCA\OpenRegister\Service\Credential\CredentialUpdateRequests;
use OCA\OpenRegister\Service\Credential\CredentialUpstreamException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Sharing\ShareGrantee;
use OCA\OpenRegister\Service\Sharing\ShareListCheck;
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
use OCA\OpenRegister\Service\Credential\BrokerTokenBinding;
use OCA\OpenRegister\Service\Credential\DeclaredProviderResolver;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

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
			return $this->indexOrganisation(uid: $uid);
		}

		$objects = $this->listCredentialObjects();
		if ($objects instanceof JSONResponse) {
			return $objects;
		}

		return new JSONResponse(['results' => $this->ownPersonal(objects: $objects, uid: $uid)]);
	}//end index()

	/**
	 * Every credential object, metadata only, or the 500 a failed listing answers.
	 *
	 * @return array|JSONResponse The credential objects, or the 500 answer.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function listCredentialObjects(): array|JSONResponse {
		try {
			$this->objectService->setRegister(CredentialBrokerService::REGISTER)->setSchema(CredentialBrokerService::SCHEMA);
			return $this->objectService->findAll();
		} catch (Throwable $e) {
			return new JSONResponse(['message' => 'Unable to list credentials'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end listCredentialObjects()

	/**
	 * The caller's own personal (scope-absent) credentials, serialised.
	 *
	 * @param array  $objects The credential objects.
	 * @param string $uid     The caller.
	 *
	 * @return array<int, array<string, mixed>> The caller's personal credentials.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function ownPersonal(array $objects, string $uid): array {
		$own = [];
		foreach ($objects as $object) {
			$data = $this->serialise(object: $object);
			// Personal listing: the caller's own personal (scope-absent) credentials only.
			if (($data['scope'] ?? self::SCOPE_PERSONAL) === self::SCOPE_ORGANISATION) {
				continue;
			}

			if (($data['@self']['owner'] ?? null) === $uid) {
				$own[] = $data;
			}
		}

		return $own;
	}//end ownPersonal()

	/**
	 * List one organisation's credential metadata (members may read).
	 *
	 * Without an `organisation` param this is the caller's active organisation, of which
	 * the caller is a member by construction. With one (the organisation picker of the
	 * credential form), the caller must have access to that organisation, checked here
	 * rather than trusted from the client. No secret is ever included (design D4).
	 *
	 * @param string $uid The caller's UID.
	 *
	 * @return JSONResponse The organisation's credential metadata, or a static 403.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-organisation-credential-names-and-lets-the-admin-choose-its-organisation
	 */
	private function indexOrganisation(string $uid): JSONResponse {
		$activeOrg = $this->listedOrganisation(uid: $uid);
		if ($activeOrg === null) {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		if ($activeOrg === '') {
			return new JSONResponse(['results' => []]);
		}

		$objects = $this->listCredentialObjects();
		if ($objects instanceof JSONResponse) {
			return $objects;
		}

		return new JSONResponse(['results' => $this->organisationCredentials(objects: $objects, organisation: $activeOrg)]);
	}//end indexOrganisation()

	/**
	 * The organisation whose credentials the index lists: the requested one, or the active one.
	 *
	 * @param string $uid The caller's UID.
	 *
	 * @return string|null The organisation uuid ('' for none), or null when the caller may not read the requested one.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-organisation-credential-names-and-lets-the-admin-choose-its-organisation
	 */
	private function listedOrganisation(string $uid): ?string {
		$organisations = $this->services->tokens->organisationService;
		$requested = trim((string)$this->request->getParam('organisation', ''));
		if ($requested === '') {
			return (string)($organisations->getActiveOrganisation()?->getUuid() ?? '');
		}

		if ($organisations->userHasAccessToOrganisation(organisationUuid: $requested, userId: $uid) === false) {
			return null;
		}

		return $requested;
	}//end listedOrganisation()

	/**
	 * The organisation-scoped credentials of one organisation, serialised.
	 *
	 * @param array  $objects      The credential objects.
	 * @param string $organisation The organisation uuid.
	 *
	 * @return array<int, array<string, mixed>> That organisation's credentials.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function organisationCredentials(array $objects, string $organisation): array {
		$results = [];
		foreach ($objects as $object) {
			$data = $this->serialise(object: $object);
			if (($data['scope'] ?? self::SCOPE_PERSONAL) !== self::SCOPE_ORGANISATION) {
				continue;
			}

			if ((string)($data['organisation'] ?? '') === $organisation) {
				$results[] = $data;
			}
		}

		return $results;
	}//end organisationCredentials()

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

		return new JSONResponse(['results' => array_merge($this->catalogueListings(), $this->declaredProviderListings())]);
	}//end providers()

	/**
	 * The reviewed catalogue's providers as the picker sees them, malformed entries left out.
	 *
	 * @return array<int, array<string, mixed>> The listings.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-the-provider-listing-exposes-origin-and-status-but-never-allow-rules
	 */
	private function catalogueListings(): array {
		$out = [];
		foreach ($this->services->vault->catalogue->all() as $entry) {
			$listed = $this->providerListing(entry: $entry);
			if ($listed !== null) {
				$out[] = $listed;
			}
		}

		return $out;
	}//end catalogueListings()

	/**
	 * The app-declared providers as the picker sees them: identifier, title, origin and status.
	 *
	 * The declaring app is the origin. Host and allow-rules stay behind, exactly as they do
	 * for the reviewed catalogue; a declared provider is always a plain secret proxy entry.
	 *
	 * @return array<int, array<string, mixed>> The listings, empty without the declaration layer.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-the-provider-listing-exposes-origin-and-status-but-never-allow-rules
	 */
	private function declaredProviderListings(): array {
		$declared = $this->services->vault->declared;
		if ($declared === null) {
			return [];
		}

		$out = [];
		foreach ($declared->listing() as $listing) {
			$out[] = $this->declaredListing(listing: $listing);
		}

		return $out;
	}//end declaredProviderListings()

	/**
	 * One app-declared provider as the picker sees it: always a plain secret proxy entry.
	 *
	 * @param array<string, mixed> $listing The resolver's listing of the provider.
	 *
	 * @return array<string, mixed> `{identifier, title, kind, requiresInstanceBaseUrl, preview, origin, status}`.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-the-provider-listing-exposes-origin-and-status-but-never-allow-rules
	 */
	private function declaredListing(array $listing): array {
		return [
			'identifier' => $listing['identifier'],
			'title' => $listing['title'],
			'kind' => 'secret',
			'requiresInstanceBaseUrl' => false,
			'preview' => false,
			'origin' => $listing['origin'],
			'status' => $listing['status'],
		];
	}//end declaredListing()

	/**
	 * One catalogue entry as the provider picker sees it, or null for a malformed one.
	 *
	 * @param mixed $entry The catalogue entry.
	 *
	 * @return array<string, mixed>|null `{identifier, title, kind, requiresInstanceBaseUrl, preview, origin, status, icon?}`, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-the-provider-listing-exposes-origin-and-status-but-never-allow-rules
	 */
	private function providerListing(mixed $entry): ?array {
		if (is_array($entry) === false) {
			return null;
		}

		$identifier = (string)($entry['identifier'] ?? '');
		if ($identifier === '') {
			return null;
		}

		$listing = $this->catalogueListing(entry: $entry, identifier: $identifier);
		$icon = $this->providerIcon(entry: $entry);
		if ($icon !== null) {
			$listing['icon'] = $icon;
		}

		return $listing;
	}//end providerListing()

	/**
	 * The picker fields of one well-formed catalogue entry, without its icon.
	 *
	 * `kind` and `requiresInstanceBaseUrl` are the two things a picker needs to know to
	 * offer the right form, and neither is a secret: one says which shape of credential
	 * this provider takes, the other says whether the person has to name their own server.
	 * The allow-rules and the endpoints stay behind, as they always have: they are an
	 * internal guardrail, and publishing them would tell a caller exactly which paths to probe.
	 *
	 * @param array<string, mixed> $entry      The catalogue entry.
	 * @param string               $identifier The entry's identifier.
	 *
	 * @return array<string, mixed> `{identifier, title, kind, requiresInstanceBaseUrl, preview, origin, status}`.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-the-provider-listing-exposes-origin-and-status-but-never-allow-rules
	 */
	private function catalogueListing(array $entry, string $identifier): array {
		return [
			'identifier' => $identifier,
			'title' => $this->providerTitle(entry: $entry, identifier: $identifier),
			'kind' => $this->providerKind(entry: $entry),
			'requiresInstanceBaseUrl' => (trim((string)($entry['baseUrlFrom'] ?? '')) !== ''),
			'preview' => (($entry['preview'] ?? false) === true),
			'origin' => 'catalogue',
			'status' => DeclaredProviderResolver::STATUS_ADMITTED,
		];
	}//end catalogueListing()

	/**
	 * The shape of credential a catalogue entry takes, as the picker's form needs it.
	 *
	 * `client-credentials` tells the form to ask for a client id beside the secret;
	 * anything not recognised is a plain secret.
	 *
	 * @param array<string, mixed> $entry The catalogue entry.
	 *
	 * @return string `secret`, `oauth2-token-set` or `client-credentials`.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function providerKind(array $entry): string {
		$kind = trim((string)($entry['kind'] ?? ''));
		if (in_array($kind, ['oauth2-token-set', 'client-credentials'], true) === true) {
			return $kind;
		}

		return 'secret';
	}//end providerKind()

	/**
	 * The icon the Credentials pane draws in a provider's tile, or null.
	 *
	 * Presentation only: an SVG path (24x24) from the shipped catalogue. Anything else is left out,
	 * so the tile keeps the provider's first letter (dossiq#5363).
	 *
	 * @param array<string, mixed> $entry The catalogue entry.
	 *
	 * @return string|null The SVG path, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function providerIcon(array $entry): ?string {
		$icon = $entry['icon'] ?? null;
		if (is_string($icon) === false || preg_match('/^[Mm][0-9MmLlHhVvCcSsQqTtAaZz.,\s-]+$/', $icon) !== 1) {
			return null;
		}

		return $icon;
	}//end providerIcon()

	/**
	 * The title a person reads for one catalogue entry, in their own language.
	 *
	 * The catalogue holds the English source title; the backend l10n bundle
	 * (`l10n/<locale>.json`) carries its translation. An entry with no title
	 * falls back to its identifier, which is never translated.
	 *
	 * @param array<string, mixed> $entry      The catalogue entry.
	 * @param string               $identifier The entry's identifier.
	 *
	 * @return string The translated title, or the identifier.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function providerTitle(array $entry, string $identifier): string {
		$title = trim((string)($entry['title'] ?? ''));
		if ($title === '') {
			return $identifier;
		}

		if ($this->services->platform->l10n === null) {
			return $title;
		}

		return $this->services->platform->l10n->t($title);
	}//end providerTitle()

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

		$mint = $this->requestedMint();
		if ($mint === null) {
			return new JSONResponse(['message' => 'Invalid credential request'], Http::STATUS_BAD_REQUEST);
		}

		// Organisation scope: resolve + admin-gate the owning organisation (D4). This is a
		// request/authz concern and stays here; the broker is handed the resolved value.
		$organisation = $this->organisationFor(scope: $mint['scope'], uid: $uid);
		if ($organisation instanceof JSONResponse) {
			return $organisation;
		}

		return $this->mint(mint: array_merge($mint, ['owner' => $uid, 'organisation' => $organisation]));
	}//end create()

	/**
	 * The create request's mint arguments, or null when the request is invalid.
	 *
	 * Invalid is a blank name or a provider that is neither reviewed nor an admitted
	 * app-declared one.
	 *
	 * @return array<string, mixed>|null `{name, provider, allowedApps, secret, scope}`, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	private function requestedMint(): ?array {
		$name = trim((string)$this->request->getParam('name', ''));
		$provider = (string)$this->request->getParam('provider', '');
		$secret = $this->requestedSecret();
		$allowed = $this->normaliseAllowedApps(value: $this->request->getParam('allowedApps', []));
		$scope = $this->requestedScope();

		$allowed = $this->usableAllowedApps(provider: $provider, allowed: $allowed);
		if ($name === '' || $allowed === null) {
			return null;
		}

		return ['name' => $name, 'provider' => $provider, 'allowedApps' => $allowed, 'secret' => $secret, 'scope' => $scope];
	}//end requestedMint()

	/**
	 * The allowedApps a new credential gets for its provider, or null when the provider is unusable.
	 *
	 * A reviewed catalogue provider keeps the requested apps. An app-declared provider is
	 * accepted only while admitted, and its credential is scoped to the declaring app alone,
	 * whatever the request asked for. Anything else is refused.
	 *
	 * @param string             $provider The requested provider identifier.
	 * @param array<int, string> $allowed  The requested allowedApps.
	 *
	 * @return array<int, string>|null The allowedApps to mint with, or null to refuse.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	private function usableAllowedApps(string $provider, array $allowed): ?array {
		if ($this->services->vault->catalogue->get($provider) !== null) {
			return $allowed;
		}

		$declared = $this->services->vault->declared;
		if ($declared === null || $declared->isDeclaredIdentifier(identifier: $provider) === false) {
			return null;
		}

		$state = $declared->resolve(identifier: $provider);
		if ($state['status'] !== DeclaredProviderResolver::STATUS_ADMITTED || $state['origin'] === '') {
			return null;
		}

		return [$state['origin']];
	}//end usableAllowedApps()

	/**
	 * Whether an update adds an app other than the declaring one to a declared provider's credential.
	 *
	 * Only additions count: removing apps, or saving the list unchanged, is not a widening.
	 * A reviewed catalogue provider is never affected.
	 *
	 * @param array<string, mixed> $before The credential data as stored.
	 * @param array<string, mixed> $after  The credential data with the update applied.
	 *
	 * @return bool True when the update is refused.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	private function widensDeclaredProvider(array $before, array $after): bool {
		$origin = $this->declaringAppOf(provider: (string) ($before['provider'] ?? ''));
		if ($origin === '') {
			return false;
		}

		// Only an app that is neither the declaring one nor already allowed widens it.
		$added = array_diff(
			$this->normaliseAllowedApps(value: ($after['allowedApps'] ?? [])),
			$this->normaliseAllowedApps(value: ($before['allowedApps'] ?? [])),
			[$origin]
		);

		return $added !== [];
	}//end widensDeclaredProvider()

	/**
	 * The app that declared this provider, or '' for a reviewed catalogue provider or none.
	 *
	 * @param string $provider The provider identifier.
	 *
	 * @return string The declaring app id, or ''.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	private function declaringAppOf(string $provider): string {
		$declared = $this->services->vault->declared;
		if ($declared === null || $this->services->vault->catalogue->get($provider) !== null) {
			return '';
		}

		return $declared->declaringApp(identifier: $provider);
	}//end declaringAppOf()

	/**
	 * The secret a create request carries, or null when it carries no string.
	 *
	 * @return string|null The secret, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function requestedSecret(): ?string {
		$secret = $this->request->getParam('secret');
		if (is_string($secret) === false) {
			return null;
		}

		return $secret;
	}//end requestedSecret()

	/**
	 * The owning organisation of a create: none for personal, the gated one for organisation scope.
	 *
	 * @param string $scope The requested scope.
	 * @param string $uid   The caller.
	 *
	 * @return string|null|JSONResponse The organisation, null for personal, or the 400 / 403.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function organisationFor(string $scope, string $uid): string|null|JSONResponse {
		if ($scope !== self::SCOPE_ORGANISATION) {
			return null;
		}

		return $this->gatedOrganisation(uid: $uid);
	}//end organisationFor()

	/**
	 * Mint the credential through the broker and answer with its metadata.
	 *
	 * @param array<string, mixed> $mint The broker's mint arguments, by name, except the metadata.
	 *
	 * @return JSONResponse 201 with the credential metadata, or the static 400 / 500.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function mint(array $mint): JSONResponse {
		try {
			// The single mint path (metadata object + vault secret) lives in the broker so
			// an in-process caller can mint identically without an HTTP session.
			$saved = $this->services->vault->broker->mintCredential(
				mint: $this->credentialMint(mint: $mint),
				options: $this->mintOptions(mint: $mint)
			);
		} catch (InvalidArgumentException $invalid) {
			// A mint raises InvalidArgumentException for a well-formed request only
			// when it refuses it: a rejected instance host, or an outside-vault
			// credential with a secret or an unusable vault reference. That IS a bad
			// request rather than a server fault: 500 would read as "try again later".
			return new JSONResponse(['message' => 'Invalid credential request'], Http::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			return new JSONResponse(['message' => 'Unable to create credential'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($this->serialise(object: $saved), Http::STATUS_CREATED);
	}//end mint()

	/**
	 * The broker's mint value: name, provider, owner and the connection metadata.
	 *
	 * @param array<string, mixed> $mint The mint arguments, by name.
	 *
	 * @return CredentialMint The value.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function credentialMint(array $mint): CredentialMint {
		return new CredentialMint(
			name: $mint['name'],
			provider: $mint['provider'],
			owner: $mint['owner'],
			metadata: $this->connectionMetadataParams()
		);
	}//end credentialMint()

	/**
	 * The broker's mint options: allowedApps, secret, scope and organisation.
	 *
	 * @param array<string, mixed> $mint The mint arguments, by name.
	 *
	 * @return CredentialMintOptions The options.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function mintOptions(array $mint): CredentialMintOptions {
		return new CredentialMintOptions(
			allowedApps: $mint['allowedApps'],
			secret: $mint['secret'],
			scope: $mint['scope'],
			organisation: $mint['organisation']
		);
	}//end mintOptions()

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
		$data   = $this->acceptedUpdate(update: $update, stored: $stored);
		if ($data === null) {
			return new JSONResponse(['message' => 'Invalid credential request'], Http::STATUS_BAD_REQUEST);
		}

		$target = new CredentialUpdateTarget(
			id: $id,
			uuid: (string) $existing->getUuid(),
			scope: $this->scopeOf(data: $stored),
			rotated: $update->rotatedSecret()
		);

		return $this->rotateAndSave(data: $data, target: $target);
	}//end update()

	/**
	 * Rotate the secret when the update carries one, then save the metadata.
	 *
	 * @param array                  $data   The data with the update applied.
	 * @param CredentialUpdateTarget $target The credential and the secret it rotates in.
	 *
	 * @return JSONResponse The updated credential metadata, or the 500.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function rotateAndSave(array $data, CredentialUpdateTarget $target): JSONResponse {
		$refusal = $this->rotateSecret(target: $target);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->saveUpdate(data: $data, target: $target);
	}//end rotateAndSave()

	/**
	 * The stored data with the update applied, or null when the update is refused.
	 *
	 * Refused when it would repoint the host, break the bounds, or widen an app-declared
	 * provider's credential to another app.
	 *
	 * @param CredentialUpdateRequestInterface $update The update.
	 * @param array<string, mixed>             $stored The credential data as stored.
	 *
	 * @return array<string, mixed>|null The updated data, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	private function acceptedUpdate(CredentialUpdateRequestInterface $update, array $stored): ?array {
		$data = $update->applyTo(data: $stored);
		if ($this->isInvalidUpdate(update: $update, data: $data) === true
			|| $this->widensDeclaredProvider(before: $stored, after: $data) === true
		) {
			return null;
		}

		return $data;
	}//end acceptedUpdate()

	/**
	 * Whether the updated data would repoint the credential's host or break its bounds.
	 *
	 * @param CredentialUpdateRequestInterface $update The update.
	 * @param array                            $data   The data with the update applied.
	 *
	 * @return bool True when the update is refused as an invalid request.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function isInvalidUpdate(CredentialUpdateRequestInterface $update, array $data): bool {
		return $update->wouldRepointHost(data: $data) === true || $update->exceedsBounds(data: $data) === true;
	}//end isInvalidUpdate()

	/**
	 * Write the rotated secret to the vault, when the update carries one.
	 *
	 * The secret is written before the metadata, as OAuth2RefreshService::persist
	 * does: a failed rotation then leaves the whole credential as it was, so the
	 * 500 is true. Caught, and logged by class only: a vault fault escaping here
	 * would reach Nextcloud's own handler, which logs the trace with its
	 * arguments, and the core CredentialsManager::store frame below put() holds
	 * the secret unredacted.
	 *
	 * @param CredentialUpdateTarget $target The credential and the secret it rotates in.
	 *
	 * @return JSONResponse|null The 500 when the rotation failed, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function rotateSecret(CredentialUpdateTarget $target): ?JSONResponse {
		if ($target->rotated === null) {
			return null;
		}

		try {
			$this->services->vault->credentialStore->put($target->uuid, $target->rotated, $target->scope);
		} catch (Throwable $e) {
			$this->services->session->logger->error(
				'[CredentialController] could not rotate a credential secret: ' . $e::class,
				['credentialId' => $target->id]
			);

			return new JSONResponse(['message' => 'Unable to update credential'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return null;
	}//end rotateSecret()

	/**
	 * Save the updated metadata to the checked row and answer with it.
	 *
	 * @param array                  $data   The data with the update applied.
	 * @param CredentialUpdateTarget $target The credential and whether its secret was rotated.
	 *
	 * @return JSONResponse The updated credential metadata, or the 500.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function saveUpdate(array $data, CredentialUpdateTarget $target): JSONResponse {
		try {
			$saved = $this->saveCredentialData(data: $data, uuid: $target->uuid);
		} catch (Throwable $e) {
			$this->services->session->logger->error(
				'[CredentialController] could not save a credential update: ' . $e::class,
				['credentialId' => $target->id]
			);

			return new JSONResponse(['message' => $this->failedUpdateMessage(target: $target)], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($this->serialise(object: $saved));
	}//end saveUpdate()

	/**
	 * What a failed metadata save tells the caller.
	 *
	 * The secret is already rotated when the update carried one, so say that rather than
	 * "nothing changed".
	 *
	 * @param CredentialUpdateTarget $target The credential and whether its secret was rotated.
	 *
	 * @return string The message.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function failedUpdateMessage(CredentialUpdateTarget $target): string {
		if ($target->rotated !== null) {
			return 'The secret was rotated, but the other changes could not be saved';
		}

		return 'Unable to update credential';
	}//end failedUpdateMessage()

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

		return new JSONResponse($this->sharePayload(sharedWith: $valid, data: $data));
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

		$valid = $this->requestedShareEntries();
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
			$saved = $this->saveCredentialData(data: $data, uuid: (string) $existing->getUuid());
		} catch (Throwable $e) {
			return new JSONResponse(['message' => 'Unable to update shares'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$savedData = $saved->getObject();

		return new JSONResponse(
			$this->sharePayload(
				sharedWith: ($savedData[SharePrincipalDeriverInterface::PROP_SHARED_WITH] ?? []),
				data: $savedData
			)
		);
	}//end saveShares()

	/**
	 * The share list the request asks for, validated, with each entry's permission defaulted.
	 *
	 * Rejects rather than silently drops: an owner who mistypes a principal should be told,
	 * not left believing they granted access they did not.
	 *
	 * @return array<int, array<string, mixed>>|JSONResponse The entries, or the static 400.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-a-brokered-credential-carries-a-principal-share-list
	 */
	private function requestedShareEntries(): array|JSONResponse {
		$requested = $this->request->getParam(SharePrincipalDeriverInterface::PROP_SHARED_WITH);
		if (is_array($requested) === false) {
			return new JSONResponse(['message' => 'sharedWith must be an array'], Http::STATUS_BAD_REQUEST);
		}

		$valid = $this->services->tokens->shareDeriver->validEntries(sharedWith: $requested);
		if (count($valid) !== count($requested)) {
			return new JSONResponse(
				['message' => 'Every share entry needs a type of user or group and a non-blank id'],
				Http::STATUS_BAD_REQUEST
			);
		}

		return $this->withDefaultPermission(entries: $valid);
	}//end requestedShareEntries()

	/**
	 * The share entries with a missing permission set to `use`.
	 *
	 * An entry without a permission means `use`, the only thing a credential share grants;
	 * stored as null it failed the schema (permission is a string) with a 500.
	 *
	 * @param array<int, array<string, mixed>> $entries The valid share entries.
	 *
	 * @return array<int, array<string, mixed>> The entries, each with a permission.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-a-brokered-credential-carries-a-principal-share-list
	 */
	private function withDefaultPermission(array $entries): array {
		foreach ($entries as $index => $entry) {
			$entries[$index]['permission'] = ($entry['permission'] ?? 'use');
		}

		return $entries;
	}//end withDefaultPermission()

	/**
	 * The share-list answer: the entries and the principal lists derived from them.
	 *
	 * @param mixed                $sharedWith The share entries to answer with.
	 * @param array<string, mixed> $data       The credential data holding the derived lists.
	 *
	 * @return array<string, mixed> `{sharedWith, sharedUsers, sharedGroups}`.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-shares-are-discoverable-by-owner-and-recipient
	 */
	private function sharePayload(mixed $sharedWith, array $data): array {
		return [
			'sharedWith' => $sharedWith,
			'sharedUsers' => ($data[SharePrincipalDeriverInterface::PROP_SHARED_USERS] ?? []),
			'sharedGroups' => ($data[SharePrincipalDeriverInterface::PROP_SHARED_GROUPS] ?? []),
		];
	}//end sharePayload()

	/**
	 * Save credential data to the credential row with this uuid.
	 *
	 * @param array<string, mixed> $data The credential data.
	 * @param string               $uuid The row's uuid.
	 *
	 * @return ObjectEntity The saved credential.
	 *
	 * @throws Throwable When the save fails.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function saveCredentialData(array $data, string $uuid): ObjectEntity {
		return $this->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: CredentialBrokerService::REGISTER, schema: CredentialBrokerService::SCHEMA),
				uuid: $uuid
			)
		);
	}//end saveCredentialData()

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

		$caller = new CredentialCaller(uid: $uid, groups: $this->callerGroups());

		try {
			$all = $this->credentialsWithoutRbac();
		} catch (Throwable $e) {
			return new JSONResponse(['message' => 'Unable to list shared credentials'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$shared = $this->sharedWithCaller(all: $all, caller: $caller);

		return new JSONResponse(['results' => $shared, 'total' => count($shared)]);
	}//end sharedWithMe()

	/**
	 * Every credential object, read with object RBAC off and multitenancy on.
	 *
	 * RBAC is off deliberately: the share list IS the access decision for shared-with-me,
	 * applied per object by the caller. A credential is not readable through object RBAC by
	 * a non-owner, so leaving RBAC on would return nothing and that endpoint would always be
	 * empty. Multitenancy is left ENFORCED (the default): a share narrows access within a
	 * tenant and must never cross one, so tenancy stays an independent gate rather than
	 * something the share list can override.
	 *
	 * @return array The credential objects.
	 *
	 * @throws Throwable When the read fails.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-shares-are-discoverable-by-owner-and-recipient
	 */
	private function credentialsWithoutRbac(): array {
		// Register/schema come from the setter context, as in index().
		$this->objectService
			->setRegister(CredentialBrokerService::REGISTER)
			->setSchema(CredentialBrokerService::SCHEMA);

		return $this->objectService->findAll(_rbac: false);
	}//end credentialsWithoutRbac()

	/**
	 * The session user's group ids, or none when no user is signed in.
	 *
	 * @return string[] The group ids.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-shares-are-discoverable-by-owner-and-recipient
	 */
	private function callerGroups(): array {
		$user = $this->services->session->userSession->getUser();
		if ($user === null) {
			return [];
		}

		return $this->services->session->groupManager->getUserGroupIds($user);
	}//end callerGroups()

	/**
	 * The credentials others shared with the caller for use, serialised.
	 *
	 * @param array            $all    Every credential object, read without RBAC.
	 * @param CredentialCaller $caller The caller and their groups.
	 *
	 * @return array<int, array<string, mixed>> The shared credentials.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-shares-are-discoverable-by-owner-and-recipient
	 */
	private function sharedWithCaller(array $all, CredentialCaller $caller): array {
		$shared = [];
		foreach ($all as $object) {
			if (($object instanceof ObjectEntity) === true && $this->sharedForUse(object: $object, caller: $caller) === true) {
				$shared[] = $this->serialise(object: $object);
			}
		}

		return $shared;
	}//end sharedWithCaller()

	/**
	 * Whether someone else's credential is shared with the caller for use.
	 *
	 * The owner sees their own credentials through the ordinary index; this is about what
	 * OTHERS shared with the caller.
	 *
	 * @param ObjectEntity     $object The credential.
	 * @param CredentialCaller $caller The caller and their groups.
	 *
	 * @return bool True when the share list grants the caller `use`.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-shares-are-discoverable-by-owner-and-recipient
	 */
	private function sharedForUse(ObjectEntity $object, CredentialCaller $caller): bool {
		if ($object->getOwner() === $caller->uid) {
			return false;
		}

		$data = $object->getObject();

		return $this->services->tokens->shareDeriver->grants(
			grantee: new ShareGrantee(userId: $caller->uid, groups: $caller->groups),
			check: new ShareListCheck(sharedWith: ($data[SharePrincipalDeriverInterface::PROP_SHARED_WITH] ?? null), permissions: ['use', null])
		);
	}//end sharedForUse()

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

		$inUse = $this->stillReferenced(uuid: $uuid);
		if ($inUse !== null) {
			return $inUse;
		}

		return $this->deleteCredential(uuid: $uuid, scope: $scope);
	}//end destroy()

	/**
	 * Delete the credential row and then its vault secret.
	 *
	 * The secret goes only once the row is gone, so a failed delete keeps both.
	 *
	 * @param string $uuid  The credential UUID.
	 * @param string $scope The credential's scope (its vault owner).
	 *
	 * @return JSONResponse An empty success payload, or the static 500.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function deleteCredential(string $uuid, string $scope): JSONResponse {
		try {
			$this->objectService->deleteObject(
				deletion: new ObjectDeletion(
					uuid: $uuid,
					target: new ObjectFindTarget(register: CredentialBrokerService::REGISTER, schema: CredentialBrokerService::SCHEMA)
				)
			);
		} catch (Throwable $e) {
			return new JSONResponse(['message' => 'Unable to delete credential'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$this->services->vault->credentialStore->delete($uuid, $scope);

		return new JSONResponse(['message' => 'Deleted']);
	}//end deleteCredential()

	/**
	 * Refuse deleting a credential something still points at, unless `force=true` is sent.
	 *
	 * A deleted credential that an app still references fails only at run time,
	 * with a message that reads as "your key is missing" (#2706). The 409 names
	 * every reference, so the owner repoints them first. `force=true` deletes
	 * anyway, for a reference left by an app that is gone.
	 *
	 * @param string $uuid The credential UUID.
	 *
	 * @return JSONResponse|null A 409 with the references, or null to go ahead.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
	 */
	private function stillReferenced(string $uuid): ?JSONResponse {
		$finder = $this->services->platform->references;
		if ($finder === null || $this->forceRequested() === true) {
			return null;
		}

		$references = $finder->of(credentialId: $uuid);
		if ($references === []) {
			return null;
		}

		return new JSONResponse(
			[
				'message'    => $this->stillInUseMessage(),
				'references' => $references,
			],
			Http::STATUS_CONFLICT
		);
	}//end stillReferenced()

	/**
	 * Whether the delete request carries `force=true` (or `force=1`).
	 *
	 * @return bool True to delete a credential that is still referenced.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
	 */
	private function forceRequested(): bool {
		return in_array($this->request->getParam('force'), [true, 'true', '1'], true);
	}//end forceRequested()

	/**
	 * The still-in-use refusal, in the caller's language when l10n is wired.
	 *
	 * @return string The message.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
	 */
	private function stillInUseMessage(): string {
		$message = 'This credential is still in use. Point these settings at another credential first, or delete with force=true.';
		if ($this->services->platform->l10n === null) {
			return $message;
		}

		return $this->services->platform->l10n->t($message);
	}//end stillInUseMessage()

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

		return $this->brokered(
			call: fn (): array => $this->tokenBrokeredRequest(
				id: $id,
				call: ['token' => $token, 'method' => $method, 'path' => $path]
			)
		);
	}//end brokerRequest()

	/**
	 * Verify the signed token for this exact call, then make the brokered request as its app.
	 *
	 * @param string                                             $id   The credential UUID.
	 * @param array{token: string, method: string, path: string} $call The token and the call it must be bound to.
	 *
	 * @return array `{status, headers, body}` from the upstream.
	 *
	 * @throws CredentialAccessDeniedException When the token names another credential.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function tokenBrokeredRequest(string $id, array $call): array {
		// Pass method+path so a request-bound token (harden-credential-token-binding)
		// is only accepted for the exact call it was minted for. Unbound tokens
		// ignore these (backward-compatible).
		$request = new BrokerTokenBinding(method: $call['method'], path: $call['path']);
		$claims  = $this->services->tokens->tokenService->verify(token: $call['token'], request: $request);
		if ($claims['credentialId'] !== $id) {
			throw new CredentialAccessDeniedException(message: 'token/credential mismatch');
		}

		return $this->services->vault->broker->request(
			credentialId: $id,
			appId: $claims['appId'],
			method: $call['method'],
			path: $call['path'],
			headers: $this->normaliseHeaders(value: $this->request->getParam('headers', [])),
			body: $this->normaliseBody(value: $this->request->getParam('body'))
		);
	}//end tokenBrokeredRequest()

	/**
	 * Run one brokered call and map every broker refusal to its static answer.
	 *
	 * @param Closure(): array $call The brokered call.
	 *
	 * @return JSONResponse `{status, headers, body}` from the upstream, or 409 / 403 / 502.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function brokered(Closure $call): JSONResponse {
		try {
			$result = $call();
		} catch (CredentialRelinkRequiredException $e) {
			// A distinct status, because this is the one broker refusal a client can
			// actually act on: reconnect the account. It stays static about WHY, so
			// it is not an oracle for which guard or which provider error fired.
			return new JSONResponse(['message' => 'Credential must be reconnected'], Http::STATUS_CONFLICT);
		} catch (CredentialAccessDeniedException $e) {
			return new JSONResponse(['message' => 'Request not permitted'], Http::STATUS_FORBIDDEN);
		} catch (CredentialUpstreamException $e) {
			return new JSONResponse(['message' => 'Upstream request failed'], Http::STATUS_BAD_GATEWAY);
		} catch (Throwable $e) {
			return new JSONResponse(['message' => 'Request not permitted'], Http::STATUS_FORBIDDEN);
		}//end try

		return new JSONResponse($result);
	}//end brokered()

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
		if ($appId === '' || $this->appNonceAdmits(appId: $appId) === false) {
			return new JSONResponse(['message' => 'Request not permitted'], Http::STATUS_FORBIDDEN);
		}

		return $this->brokered(call: fn (): array => $this->sessionBrokerCall(id: $id, appId: $appId));
	}//end sessionBrokerRequest()

	/**
	 * Forward the session caller's request through the broker, as the body describes it.
	 *
	 * @param string $id    The credential UUID.
	 * @param string $appId The admitted calling app id.
	 *
	 * @return array `{status, headers, body}` from the upstream.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function sessionBrokerCall(string $id, string $appId): array {
		return $this->services->vault->broker->request(
			credentialId: $id,
			appId: $appId,
			method: (string)$this->request->getParam('method', 'GET'),
			path: (string)$this->request->getParam('path', ''),
			headers: $this->normaliseHeaders(value: $this->request->getParam('headers', [])),
			body: $this->normaliseBody(value: $this->request->getParam('body'))
		);
	}//end sessionBrokerCall()

	/**
	 * Whether the call's per-app session nonce admits the app id it names (#2718).
	 *
	 * The nonce comes from the `X-OpenRegister-Broker-Nonce` header or the `appNonce`
	 * body field; the server minted it for the app whose page it rendered. A nonce
	 * that does not match refuses the call. A call without one is refused only when
	 * `broker_session_nonce_required` is on.
	 *
	 * @param string $appId The app id the body names.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function appNonceAdmits(string $appId): bool {
		$nonces = $this->services->platform->nonce;
		if ($nonces === null) {
			return true;
		}

		$nonce = trim($this->request->getHeader('X-OpenRegister-Broker-Nonce'));
		if ($nonce === '') {
			$nonce = trim((string)$this->request->getParam('appNonce', ''));
		}

		if ($nonce === '') {
			return $nonces->required() === false;
		}

		return $nonces->verify(appId: $appId, nonce: $nonce);
	}//end appNonceAdmits()

	/**
	 * Read the non-secret connection metadata a create request may carry.
	 *
	 * Only the keys an OAuth2 connection needs are read; everything else in the body
	 * is ignored here and dropped again by the broker's own allow-list, so the two
	 * layers agree by construction rather than by memory.
	 *
	 * @return array<string, mixed> The proposed metadata, unvalidated (the broker validates).
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-non-secret-connection-metadata-lives-on-the-credential-object
	 */
	private function connectionMetadataParams(): array {
		$metadata = [];
		$keys = ['kind', 'status', 'instanceBaseUrl', 'clientId', 'clientCredentialRef', 'custody', 'vaultAuthMethod', 'vaultRoleId', 'vaultMount'];
		foreach ($keys as $key) {
			$value = $this->request->getParam($key);
			if (is_string($value) === true && trim($value) !== '') {
				$metadata[$key] = trim($value);
			}
		}

		$vaultRef = $this->vaultRefParam();
		if ($vaultRef !== null) {
			$metadata['vaultRef'] = $vaultRef;
		}

		return $metadata;
	}//end connectionMetadataParams()

	/**
	 * Where an outside credential's secret lives, as the create request names it, or null.
	 *
	 * @return array{connection: string, path: string, key: string}|null The trimmed reference, or null when the body has none.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-non-secret-connection-metadata-lives-on-the-credential-object
	 */
	private function vaultRefParam(): ?array {
		$vaultRef = $this->request->getParam('vaultRef');
		if (is_array($vaultRef) === false) {
			return null;
		}

		return [
			'connection' => trim((string)($vaultRef['connection'] ?? '')),
			'path' => trim((string)($vaultRef['path'] ?? '')),
			'key' => trim((string)($vaultRef['key'] ?? '')),
		];
	}//end vaultRefParam()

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
	 * @SuppressWarnings(PHPMD.StaticAccess) WriteCause::asLookup() is the ambient audit-cause frame; there is no instance to inject.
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

		if ($object === null) {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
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
	 * @SuppressWarnings(PHPMD.StaticAccess) WriteCause::asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function loadCredential(string $id): ?ObjectEntity {
		try {
			return WriteCause::asLookup(fn () => $this->objectService->find(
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
	 * Resolve the owning organisation for a create, defaulting to the active one.
	 *
	 * @param string $requested The `organisation` body param (may be empty).
	 *
	 * @return string The organisation UUID, or '' when none can be resolved.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function resolveOrganisation(string $requested): string {
		$organisation = trim($requested);
		if ($organisation !== '') {
			return $organisation;
		}

		return (string)($this->services->tokens->organisationService->getActiveOrganisation()?->getUuid() ?? '');
	}//end resolveOrganisation()

	/**
	 * Resolve + admin-gate the owning organisation for an organisation-scoped create.
	 *
	 * The `organisation` defaults to the caller's active organisation when omitted;
	 * the caller MUST be an administrator of it (or a Nextcloud admin) — design D4.
	 * This is the authz half of an organisation create and deliberately stays in the
	 * controller: the broker's mint takes the ALREADY-GATED organisation and trusts it.
	 *
	 * @param string $uid The current user's UID.
	 *
	 * @return string|JSONResponse The gated organisation UUID, or a static error response.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function gatedOrganisation(string $uid): string|JSONResponse {
		$organisation = $this->resolveOrganisation(requested: (string)$this->request->getParam('organisation', ''));
		if ($organisation === '') {
			return new JSONResponse(['message' => 'Invalid credential request'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->services->tokens->organisationService->isOrganisationAdmin($organisation, $uid) === false) {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		return $organisation;
	}//end gatedOrganisation()

	/**
	 * Serialise a credential entity to a metadata-only array (never carries a secret).
	 *
	 * @param ObjectEntity $object The credential entity.
	 *
	 * @return array<string, mixed> The serialised metadata.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function serialise(ObjectEntity $object): array {
		return $object->jsonSerialize();
	}//end serialise()

	/**
	 * Coerce a caller-supplied allowedApps value into a string array.
	 *
	 * @param mixed $value The raw param value.
	 *
	 * @return array<int, string> The sanitised app-id list.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function normaliseAllowedApps(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$apps = [];
		foreach ($value as $entry) {
			if (is_string($entry) === true && $entry !== '') {
				$apps[] = $entry;
			}
		}

		return $apps;
	}//end normaliseAllowedApps()

	/**
	 * Coerce a caller-supplied headers value into a string=>string map.
	 *
	 * @param mixed $value The raw param value.
	 *
	 * @return array<string, string> The sanitised header map.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function normaliseHeaders(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$headers = [];
		foreach ($value as $key => $entry) {
			if ($this->isHeaderPair(key: $key, entry: $entry) === true) {
				$headers[$key] = (string)$entry;
			}
		}

		return $headers;
	}//end normaliseHeaders()

	/**
	 * Whether one header entry is a string name with a string or numeric value.
	 *
	 * @param mixed $key   The header name.
	 * @param mixed $entry The header value.
	 *
	 * @return bool True when the pair is forwarded.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function isHeaderPair(mixed $key, mixed $entry): bool {
		return is_string($key) === true && (is_string($entry) === true || is_numeric($entry) === true);
	}//end isHeaderPair()

	/**
	 * Coerce a caller-supplied body value into a raw string or null.
	 *
	 * @param mixed $value The raw param value.
	 *
	 * @return string|null The request body, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function normaliseBody(mixed $value): ?string {
		if (is_string($value) === true) {
			return $value;
		}

		if (is_array($value) === true) {
			$encoded = json_encode($value);
			if ($encoded !== false) {
				return $encoded;
			}
		}

		return null;
	}//end normaliseBody()
}//end class
