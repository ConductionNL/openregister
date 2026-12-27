<?php

/**
 * CredentialBrokerService — the constrained secret-injecting outbound proxy.
 *
 * Given a `credential` id, an authenticated calling app id, and a method + path,
 * the broker enforces FOUR ordered guards, FAILING CLOSED, then injects the stored
 * secret and performs a single outbound call (design.md D4):
 *
 *   1. Owner    — the current session user owns the credential object (per-object
 *                 IDOR check, ADR-005 Rule 3).
 *   2. Allowed  — the calling app id is in the credential's `allowedApps[]`.
 *   3. Rules    — the method + normalised path match one of the provider's
 *                 `allowRules[]` (exact method, glob path).
 *   4. Host-lock— the resolved URL host equals the provider `baseUrl` host; the
 *                 caller supplies only a path, never a full URL.
 *
 * Only after all four pass does the broker read the secret from the {@see CredentialStore},
 * inject it per the provider's `authScheme`, call the host via `IClientService`
 * (reusing NC's HTTP client — NOT Guzzle, NOT OpenConnector), and return
 * `{status, headers, body}`. The secret NEVER appears in the return value, a log
 * line, or an error. Guard failures throw {@see CredentialAccessDeniedException}
 * (mapped to a static 403); the real reason is logged server-side, secret-free.
 *
 * TRUSTED IN-PROCESS PATH (credential-doriath-leaf design D-G): same-instance
 * PHP consumers (e.g. openconnector, background jobs) call {@see request()}
 * directly, passing their `appId` WITHOUT an HMAC token — token minting and
 * verification ({@see CredentialAppTokenService}) is the CONTROLLER's mechanism
 * for proving app identity across the HTTP boundary, a boundary an in-process
 * call does not cross (a malicious in-process caller could equally forge a
 * token, so it adds no security there). Signed tokens REMAIN required for every
 * HTTP / cross-runtime caller; the controller path is unchanged. All four
 * guards run identically on both paths.
 *
 * BACKGROUND / SYSTEM CONSUMPTION (design D-K): `request()` accepts an optional
 * `actingUserId`, honored ONLY when NO user session exists — the owner guard
 * then evaluates against it. With a session, the session identity wins
 * unconditionally. The HTTP controller NEVER forwards an acting user, so any
 * call carrying one is by construction an in-process PHP caller. The value is
 * an ASSERTION by trusted same-instance code (derive it from durable job
 * context, never request input); the broker applies the full guard chain
 * against it, failing closed.
 *
 * MINTING (app-facing): {@see mintCredential()} is the single path that brings a credential
 * into existence — it writes the metadata object AND the vault secret, atomically
 * from the caller's point of view, and needs no HTTP session. The controller and
 * in-process callers (an openconnector migration repair step folding an inline
 * plaintext secret into the broker) both go through it, so the metadata shape and
 * the vault write live in exactly one place. Authorization for a mint (provider
 * validation, the organisation-administrator gate) stays with the CALLER — those
 * are request/authz concerns, not mint concerns.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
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

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerHmacInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacCheck;
use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Rbac\GrantLookup;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface;
use OCA\OpenRegister\Service\Sharing\ShareGrantee;
use OCA\OpenRegister\Service\Sharing\ShareListCheck;
use OCA\OpenRegister\Service\WriteCause;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IUser;
use OCP\IUserSession;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use RuntimeException;

/**
 * Constrained, host-locked, secret-injecting outbound broker.
 *
 * @SuppressWarnings(PHPMD.ExcessiveParameterList)   One over, from Guard 1d's grant
 * resolver. Every parameter is a collaborator the guard chain needs, and the chain
 * IS the class; a parameter object would only rename the coupling.
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     44 lines over, from Guard 1c. The guard
 * chain is one security policy read top to bottom; moving a guard elsewhere is how a
 * caller ends up skipping it.
 * @SuppressWarnings(PHPMD.TooManyMethods)          29 over a threshold of 25, from the
 * three methods this change adds: one dispatch point, one catalogue reader, one host
 * resolver. Splitting them off would put part of the guard chain in another class,
 * which is the failure mode the ExcessiveClassLength note below already describes:
 * a caller ends up skipping a guard because it did not know the other class existed.
 * @SuppressWarnings(PHPMD.StaticAccess)             OutsideCustody::isOutside, a pure read of the
 * credential's custody field, and WriteCause, the request-scoped write-cause stack.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The fail-closed guard chain
 *   (scope dispatch + owner/membership + allowedApps + provider rules + host-lock)
 *   is deliberately decomposed into small single-purpose guard methods so each
 *   security decision is independently auditable; the aggregate weighted method
 *   count is a by-product of that decomposition, not of tangled logic.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)     Every public method is one operation of
 *   CredentialBrokerInterface (or the field-aware/background sibling of one). rewriteInjectable()
 *   took the count past ten; it must run behind the same private guards as resolveInjectableFor(),
 *   so moving it to another class would mean exposing those guards.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
class CredentialBrokerService implements CredentialBrokerInterface, CredentialBrokerHmacInterface {

	/**
	 * The metadata keys a mint accepts from its caller, in the order they are kept (an allow-list,
	 * see connectionMetadata()).
	 *
	 * @var array<int, string>
	 */
	private const CONNECTION_METADATA_KEYS = [
		'kind',
		'status',
		'scopes',
		'account',
		'expiresAt',
		'lastRefreshedAt',
		'lastError',
		'clientId',
		'clientCredentialRef',
		'custody',
		'vaultRef',
		'vaultAuthMethod',
		'vaultRoleId',
		'vaultMount',
	];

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
	 * The pre-existing credential kind: one opaque string in one header.
	 *
	 * @var string
	 */
	private const KIND_SECRET = 'secret';

	/**
	 * The credential kind whose stored secret is a whole OAuth2 token set.
	 *
	 * @var string
	 */
	private const KIND_OAUTH2_SET = 'oauth2-token-set';

	/**
	 * The credential kind whose stored secret is an OAuth2 client secret, exchanged for an
	 * access token (client_credentials grant) before every call that has no valid cached token.
	 *
	 * @var string
	 */
	private const KIND_CLIENT_CREDENTIALS = 'client-credentials';

	/**
	 * Credential kind: the login of an outside vault. Never proxied, never resolved app-side.
	 *
	 * @var string
	 */
	private const KIND_OUTSIDE_VAULT = OutsideCustody::KIND;

	/**
	 * Credential kind: a GitHub App key that resolves to a one-hour installation token (openregister#2281).
	 */
	private const KIND_GITHUB_APP = GitHubAppInstallationTokens::KIND;

	/**
	 * True only inside {@see requestForBackgroundUser()}: the guards then see no session.
	 *
	 * @var boolean
	 */
	private bool $ignoreSession = false;

	/**
	 * Constructor.
	 *
	 * @param CredentialSources                 $sources         The credential metadata, secret store and provider catalogue.
	 * @param CredentialPrincipals              $principals      The session, organisation, group and user lookups the guards use.
	 * @param CredentialOutbound                $outbound        The HTTP client, OAuth2 refresh and logger.
	 * @param ObjectGrantResolverInterface|null $objectGrants    Per-object grant resolver for Guard 1d.
	 * @param SharePrincipalsInterface|null     $sharePrincipals Reads a credential's share list (Guard 1c); null admits no share.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialSources $sources,
		private readonly CredentialPrincipals $principals,
		private readonly CredentialOutbound $outbound,
		private readonly ?ObjectGrantResolverInterface $objectGrants = null,
		private readonly ?SharePrincipalsInterface $sharePrincipals = null,
	) {
	}//end __construct()

	/**
	 * Broker a single constrained outbound call on a credential's behalf.
	 *
	 * On the HTTP path `appId` comes ONLY from a verified `X-Credential-Token`.
	 * In-process same-instance PHP callers pass their `appId` directly without a
	 * token (design D-G — the token authenticates claims across the HTTP trust
	 * boundary, which an in-process call does not cross). `actingUserId` (design
	 * D-K) is honored ONLY when no user session exists: the owner guard then
	 * evaluates against it; a session identity wins unconditionally, and the
	 * HTTP controller never forwards it.
	 *
	 * @param string $credentialId The `credential` object UUID.
	 * @param string $appId The authenticated calling app id (verified token claim on HTTP; the
	 *                      caller's own app id on the trusted in-process path — never a body field).
	 * @param string $method The HTTP method (e.g. `GET`).
	 * @param string $path The provider-relative path (caller supplies ONLY a path, never a full URL).
	 * @param array<string, string> $headers Optional extra request headers (the auth header is broker-controlled).
	 * @param string|null $body Optional raw request body.
	 * @param string|null $actingUserId Optional asserted user for SESSIONLESS in-process callers only
	 *                                  (background jobs); ignored whenever a user session exists.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The upstream status, headers, and body.
	 *
	 * @throws CredentialAccessDeniedException When any guard fails closed (mapped to a static 403).
	 * @throws CredentialUpstreamException When the outbound call fails at the transport level (mapped to a static 502).
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	#[\Override]
	public function request(
		string $credentialId,
		string $appId,
		string $method,
		string $path,
		array $headers = [],
		?string $body = null,
		?string $actingUserId = null,
	): array {
		$run = new BrokerCallRun();
		$run->credentialId = $this->credentialUuid(ask: new CredentialAdmissionRequest(credentialId: $credentialId, actingUserId: $actingUserId));
		$run->appId        = $appId;
		$run->method       = strtoupper($method);
		$run->matchPath    = $this->normalisePath(path: $path);
		$run->path         = $path;
		$run->headers      = $headers;
		$run->body         = $body;
		$run->actingUserId = $actingUserId;

		$this->admitCall(run: $run);
		$resolvedUrl = $this->lockedCallUrl(run: $run);

		return $this->dispatchCall(run: $run, url: $resolvedUrl);
	}//end request()

	/**
	 * Guards 1 to 3 of a brokered call: admit the caller to the credential, check the
	 * calling app is allowed, and resolve the provider; the run takes the credential's
	 * document, scope and provider.
	 *
	 * @param BrokerCallRun $run The call.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When a guard fails closed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function admitCall(BrokerCallRun $run): void {
		// Guard 1 — access (per-object IDOR): scope-dispatched owner/membership check.
		// TRUST BOUNDARY (openregister#450): request() is HTTP-routed (credential#brokerRequest),
		// so it MUST NEVER let a caller assert an acting organisation — passing null keeps the
		// sessionless organisation-assertion admit path unreachable from a routed request,
		// exactly as the controller passes no actingUserId. A sessionless call against an
		// organisation credential is admitted only for an asserted actingUserId that is an
		// enabled member of the credential's organisation, and that value comes only from
		// trusted in-process code: both HTTP endpoints refuse a caller without a session.
		$credential = $this->loadAdmittedCredential(
			ask: new CredentialAdmissionRequest(credentialId: $run->credentialId, actingUserId: $run->actingUserId, actingOrganisationId: null)
		);
		$run->data  = $credential->jsonSerialize();
		$run->scope = $this->scopeOf(data: $run->data);

		// Guard 2 — allowed app.
		$this->assertAppAllowed(data: $run->data, appId: $run->appId, credentialId: $run->credentialId);

		// Guard 3 + 4 — provider resolution, allow-rules, host-lock.
		$run->provider = $this->resolveProvider(data: $run->data, credentialId: $run->credentialId);

		// A vault connection's secret is the vault's own login: it serves outside
		// credentials inside the broker and is never sent anywhere else.
		if ($this->kindOf(provider: $run->provider) === self::KIND_OUTSIDE_VAULT) {
			$this->deny(reason: 'an outside-vault connection is never proxied', credentialId: $run->credentialId);
		}
	}//end admitCall()

	/**
	 * Guard 4 of a brokered call: refuse an inject-only provider, match the allow-rules,
	 * and resolve the host-locked URL.
	 *
	 * @param BrokerCallRun $run The admitted call.
	 *
	 * @return string The resolved, host-locked URL.
	 *
	 * @throws CredentialAccessDeniedException When a guard fails closed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function lockedCallUrl(BrokerCallRun $run): string {
		// An inject-only provider carries no baseUrl/allowRules and MUST NEVER be proxied
		// (an unbounded host is exactly what the constrained proxy exists to prevent). Its
		// secret is reachable only app-side via resolveInjectable(); fail closed here.
		if ($this->isInjectOnly(provider: $run->provider) === true) {
			$this->deny(reason: 'inject-only provider cannot be proxied; use resolveInjectable', credentialId: $run->credentialId);
		}

		$this->assertRuleAllowed(run: $run);

		return $this->resolveAndLockUrl(run: $run);
	}//end lockedCallUrl()

	/**
	 * Inject the credential's value and make the call, once every guard has passed.
	 *
	 * @param BrokerCallRun $run The admitted call.
	 * @param string        $url The resolved, host-locked URL.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The upstream status, headers, and body.
	 *
	 * @throws CredentialUpstreamException When a refresh or the outbound call fails.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function dispatchCall(BrokerCallRun $run, string $url): array {
		// All guards passed — resolve the value to inject. For the pre-existing
		// `secret` kind that is the stored secret verbatim; for `oauth2-token-set`
		// it is the access token in force after any refresh the margin required.
		// The dispatch is deliberately BELOW every guard, so a caller who is not
		// admitted never causes a token endpoint to be contacted.
		$secret = $this->callSecret(run: $run);

		$started = hrtime(true);
		$result  = $this->sendWith(run: $run, url: $url, secret: $secret);

		// A cached exchanged token the provider refuses (revoked early, keys rolled) is
		// replaced once by a fresh exchange; a fresh token's 401 goes back as it is.
		if ((int)$result['status'] === 401 && $run->tokenFromCache === true) {
			$run->freshToken = true;
			$secret = $this->callSecret(run: $run);
			$result = $this->sendWith(run: $run, url: $url, secret: $secret);
		}

		$this->recordUse(run: $run, status: (int)$result['status'], durationMs: (int)((hrtime(true) - $started) / 1000000));

		return $result;
	}//end dispatchCall()

	/**
	 * Inject a value into the caller's headers and make the call.
	 *
	 * @param BrokerCallRun $run    The admitted call.
	 * @param string        $url    The resolved, host-locked URL.
	 * @param string        $secret The value to inject (never logged).
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The upstream answer.
	 *
	 * @throws CredentialUpstreamException When the outbound call fails at the transport level.
	 */
	private function sendWith(BrokerCallRun $run, string $url, #[\SensitiveParameter] string $secret): array {
		return $this->performCall(run: $run, url: $url, secret: $secret);
	}//end sendWith()

	/**
	 * Record one completed brokered call, secret-free (#4652).
	 *
	 * One info entry per call that reached the provider: the credential, the
	 * calling app, on whose behalf, the provider, the method, the matched path
	 * (never the query, whose values may carry tokens or personal data), the
	 * upstream status and the duration. Refusals and transport failures keep
	 * their own warning and error lines.
	 *
	 * @param BrokerCallRun $run        The call.
	 * @param int           $status     The upstream status.
	 * @param int           $durationMs How long the outbound call took.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-every-brokered-call-is-recorded
	 */
	private function recordUse(BrokerCallRun $run, int $status, int $durationMs): void {
		$actingUser = ($this->principals->userSession->getUser()?->getUID() ?? $run->actingUserId ?? 'system');

		$this->outbound->logger->info(
			'[CredentialBrokerService] brokered call',
			[
				'credential' => $run->credentialId,
				'app' => $run->appId,
				'actingUser' => $actingUser,
				'provider' => (string)($run->provider['identifier'] ?? ''),
				'method' => $run->method,
				'path' => $run->matchPath,
				'status' => $status,
				'durationMs' => $durationMs,
			]
		);
	}//end recordUse()

	/**
	 * The value a brokered call injects: the stored secret, or the access token in force
	 * after any refresh the margin required.
	 *
	 * @param BrokerCallRun $run The admitted call.
	 *
	 * @return string The value to inject.
	 *
	 * @throws CredentialUpstreamException When a required refresh or exchange could not be completed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-injection-is-selected-by-kind
	 */
	private function callSecret(BrokerCallRun $run): string {
		// An outside-custody credential falls through to injectionSecret(), which refuses
		// every kind but `secret` there.
		if ($this->kindOf(provider: $run->provider) === self::KIND_CLIENT_CREDENTIALS
			&& OutsideCustody::isOutside(data: $run->data) === false
		) {
			return $this->exchangedToken(run: $run);
		}

		return $this->injectionSecret(run: $run);
	}//end callSecret()

	/**
	 * The access token a client-credentials credential's client id and secret are exchanged for.
	 *
	 * The client id is the credential's own `clientId` (metadata, not a secret), or the
	 * `login` field of a multi-field store; the client secret is the stored secret. Both
	 * stay inside OpenRegister: only the token is injected into the call.
	 *
	 * @param BrokerCallRun $run The admitted call; its `freshToken` skips the cache, and it takes whether the token came from it.
	 *
	 * @return string The access token.
	 *
	 * @throws CredentialAccessDeniedException When the exchange is unavailable or the credential lacks a client id or secret.
	 * @throws CredentialUpstreamException When the token endpoint fails.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-client-credentials-provider-exchanges-its-secret-for-a-token-before-the-call
	 */
	private function exchangedToken(BrokerCallRun $run): string {
		$arguments = $this->exchangeArguments(run: $run);
		$exchange  = $this->outbound->tokens->clientCredentials;
		if ($run->freshToken === true) {
			$run->tokenFromCache = false;
			return $exchange->freshAccessToken(...$arguments)['token'];
		}

		$answer = $exchange->accessToken(...$arguments);
		$run->tokenFromCache = $answer['cached'];

		return $answer['token'];
	}//end exchangedToken()

	/**
	 * The named arguments of a client-credentials token exchange for an admitted call.
	 *
	 * @param BrokerCallRun $run The admitted call.
	 *
	 * @return array{exchange: array, credentialId: string, clientId: string, clientSecret: string} The exchange's arguments.
	 *
	 * @throws CredentialAccessDeniedException When the exchange is unavailable or the credential lacks a client id or secret.
	 */
	private function exchangeArguments(BrokerCallRun $run): array {
		$block = ($run->provider['tokenExchange'] ?? null);
		if ($this->outbound->tokens->clientCredentials === null || is_array($block) === false) {
			$this->deny(reason: 'client-credentials provider has no usable token exchange', credentialId: $run->credentialId);
		}

		return [
			'exchange'     => $block,
			'credentialId' => $run->credentialId,
			'clientSecret' => $this->clientSecretOf(run: $run),
			'clientId'     => $this->clientIdOf(run: $run),
		];
	}//end exchangeArguments()

	/**
	 * The stored client secret of a client-credentials credential, which must have one.
	 *
	 * @param BrokerCallRun $run The admitted call.
	 *
	 * @return string The client secret.
	 *
	 * @throws CredentialAccessDeniedException When no client secret is stored.
	 */
	private function clientSecretOf(BrokerCallRun $run): string {
		$secret = $this->secretOf(credentialId: $run->credentialId, scope: $run->scope, data: $run->data);
		if ($secret === null || $secret === '') {
			$this->deny(reason: 'no client secret stored for credential', credentialId: $run->credentialId);
		}

		return (string)$secret;
	}//end clientSecretOf()

	/**
	 * The client id of a client-credentials credential.
	 *
	 * @param BrokerCallRun $run The admitted call.
	 *
	 * @return string The client id.
	 *
	 * @throws CredentialAccessDeniedException When the credential names none.
	 */
	private function clientIdOf(BrokerCallRun $run): string {
		$clientId = trim((string)($run->data['clientId'] ?? ''));
		$store    = $this->sources->credentialStore;
		if ($clientId === '' && $store instanceof CredentialFieldReader) {
			$fields   = ($this->fieldsOf(credentialId: $run->credentialId, scope: $run->scope, data: $run->data) ?? []);
			$clientId = trim((string)($fields[CredentialFieldReader::FIELD_LOGIN]['value'] ?? ''));
		}

		if ($clientId === '') {
			$this->deny(reason: 'client-credentials credential names no client id', credentialId: $run->credentialId);
		}

		return $clientId;
	}//end clientIdOf()

	/**
	 * Broker a call for a background task's user, judged by the sessionless rules only.
	 *
	 * The PHP-internal counterpart of {@see request()} for trusted same-instance code that
	 * answers a task for its user (an Assistant task run from cron). Such work may run inside
	 * a `runAs()` user switch, which {@see request()} would read as a signed-in session and
	 * judge by the session rule, under which a Nextcloud administrator reaches every
	 * organisation's credential. Here every guard ignores the session for the duration of
	 * the call: a personal credential needs `actingUserId` to be its owner, an organisation
	 * credential needs `actingUserId` to be an enabled member of its organisation. The
	 * allowed-app, allow-rule and host-lock guards run unchanged. Not HTTP-routed.
	 *
	 * @param BrokerCaller       $caller The credential, the calling app and the task's user (from trusted server state).
	 * @param BrokerOutboundCall $call   The method, path, extra headers and body of the outbound call.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The upstream answer.
	 *
	 * @throws CredentialAccessDeniedException When the user is empty or any guard fails closed.
	 * @throws CredentialUpstreamException When the outbound call fails at the transport level.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-background-acting-user-resolution
	 */
	public function requestForBackgroundUser(BrokerCaller $caller, BrokerOutboundCall $call): array {
		if (trim($caller->actingUserId) === '') {
			$this->deny(reason: 'a background call must name the user it acts for', credentialId: $caller->credentialId);
		}

		$previous = $this->ignoreSession;
		$this->ignoreSession = true;
		try {
			return $this->request(
				credentialId: $caller->credentialId,
				appId: $caller->appId,
				method: $call->method,
				path: $call->path,
				headers: $call->headers,
				body: $call->body,
				actingUserId: $caller->actingUserId
			);
		} finally {
			$this->ignoreSession = $previous;
		}
	}//end requestForBackgroundUser()

	/**
	 * The session user the guards see: none inside {@see requestForBackgroundUser()}.
	 *
	 * @return IUser|null The session user, or null.
	 */
	private function sessionUser(): ?IUser {
		if ($this->ignoreSession === true) {
			return null;
		}

		return $this->principals->userSession->getUser();
	}//end sessionUser()

	/**
	 * Resolve the raw secret for an INJECT-ONLY credential, for same-instance app-side injection.
	 *
	 * This is the deliberate counterpart to {@see request()} for arbitrary / self-hosted
	 * targets that cannot be host-locked from the immutable catalogue (an OpenConnector
	 * Source against a municipality's own API, say). It runs ONLY the two guards that are
	 * meaningful without a host — Guard 1 (owner / organisation membership, IDOR) and Guard 2
	 * (allowedApps) — and then returns the plaintext secret to the trusted in-process caller,
	 * which injects it itself. It deliberately SKIPS the provider allow-rules and host-lock
	 * (Guards 3 + 4): there is no host to lock, so those guards do not apply.
	 *
	 * The catalogue keeps the two worlds apart. An `inject_only` provider carries no baseUrl
	 * and no allowRules, so {@see request()} refuses it (it can never become an open proxy).
	 * A normal host-locked provider (Mollie, GitHub, …) is NOT inject-only, so this method
	 * returns null for it — its secret stays zero-knowledge inside OR and is only ever
	 * reachable through the constrained proxy. A caller therefore uses the return value to
	 * route: a non-null secret means "inject this yourself"; null means "this credential is a
	 * proxy credential — call request() instead".
	 *
	 * The plaintext crosses the process boundary into the calling app (a change from the
	 * proxy's "secret never leaves OR" posture), so this is a TRUSTED IN-PROCESS PATH only —
	 * `appId` is the caller's own id, exactly as on the tokenless in-process {@see request()}
	 * path (design D-G). `actingUserId` follows the same rule as request() (design D-K):
	 * honored only when there is no user session.
	 *
	 * SESSIONLESS ORGANISATION RESOLUTION (openregister#450, ADR-064 Rule 4): an
	 * `organisation`-scoped INFRASTRUCTURE credential (a source/consumer secret) MUST NOT be
	 * personal-scoped, yet its trusted in-process consumers — an openconnector migration repair
	 * step, a background sync job — run with NO user session. Such a caller may assert
	 * `actingOrganisationId`; the organisation guard then admits iff it MATCHES the credential's
	 * organisation (see {@see assertOrganisationMember()}). This is honored ONLY without a
	 * session and, exactly like `actingUserId`, is settable only by in-process code — this
	 * method is NOT HTTP-routed, so request input can never reach it.
	 *
	 * @param string $credentialId The `credential` object UUID.
	 * @param string $appId The authenticated calling app id (the caller's own id on the in-process path).
	 * @param string|null $actingUserId Optional asserted user for SESSIONLESS in-process callers; ignored with a session.
	 * @param string|null $actingOrganisationId Optional asserted organisation for SESSIONLESS in-process callers resolving an
	 *                                          organisation credential; admits iff it equals the credential's organisation, and
	 *                                          ignored whenever a user session exists. NEVER settable from request input (this
	 *                                          method is not routed) — an in-process trust assertion only.
	 *
	 * @return string|null The raw secret for an inject-only credential, or null when the credential is a proxy credential.
	 *
	 * @throws CredentialAccessDeniedException When Guard 1 or 2 fails, or an inject-only credential has no stored secret.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-token-set-is-never-resolved-app-side
	 */
	#[\Override]
	public function resolveInjectable(
		string $credentialId,
		string $appId,
		?string $actingUserId = null,
		?string $actingOrganisationId = null,
	): ?string {
		return $this->resolveInjectableFor(
			request: new InjectableSecretRequest($credentialId, $appId, $actingUserId, $actingOrganisationId)
		);
	}//end resolveInjectable()

	/**
	 * Resolve the raw secret of an inject-only credential; see {@see resolveInjectable()} for the contract.
	 *
	 * @param InjectableSecretRequest $request The credential, the calling app and the identities a sessionless caller asserts.
	 *
	 * @return string|null The raw secret for an inject-only credential, or null when the credential is a proxy credential.
	 *
	 * @throws CredentialAccessDeniedException When Guard 1 or 2 fails, or an inject-only credential has no stored secret.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-token-set-is-never-resolved-app-side
	 */
	public function resolveInjectableFor(InjectableSecretRequest $request): ?string {
		$request = $this->byUuid(request: $request);
		// Guard 1 — access (per-object IDOR): scope-dispatched owner/membership check.
		$credential = $this->loadAdmittedCredential(ask: self::admissionOf(request: $request));
		$data = $credential->jsonSerialize();

		// Guard 2 — allowed app.
		$this->assertAppAllowed(data: $data, appId: $request->appId, credentialId: $request->credentialId);

		return $this->injectableSecret(data: $data, credentialId: $request->credentialId);
	}//end resolveInjectableFor()

	/**
	 * Replace the stored secret of an inject-only credential under the same id.
	 *
	 * Behind the same two guards as {@see resolveInjectableFor()}: an app that may read the
	 * secret may write over it the value its upstream handed back (a refreshed session
	 * token). Nothing else on the credential changes. Only a plain inject-only secret is
	 * rewritten: a proxy credential, a token set or client secret, an outside-vault login
	 * and a GitHub App key are refused. TRUSTED IN-PROCESS PATH only, like the read: this
	 * method is not HTTP-routed.
	 *
	 * @param InjectableSecretRequest $request The credential, the calling app and the identities a sessionless caller asserts.
	 * @param string                  $secret  The new secret.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When a guard refuses, the credential is not a plain inject-only secret, or the write is refused.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-rewrites-an-inject-only-secret-in-place
	 */
	#[\Override]
	public function rewriteInjectable(InjectableSecretRequest $request, #[\SensitiveParameter] string $secret): void {
		$request = $this->byUuid(request: $request);
		$credential = $this->loadAdmittedCredential(ask: self::admissionOf(request: $request));
		$data = $credential->jsonSerialize();
		$this->assertAppAllowed(data: $data, appId: $request->appId, credentialId: $request->credentialId);

		$this->rewriteWriterFor(data: $data, credentialId: $request->credentialId)->write(
			uuid: (string)$credential->getUuid(),
			secret: $secret,
			scope: $this->scopeOf(data: $data),
			owner: (string)($data['owner'] ?? ($data['@self']['owner'] ?? ''))
		);
		$this->outbound->logger->info('[CredentialBroker] secret rewritten in place by ' . $request->appId . ': ' . $request->credentialId);
	}//end rewriteInjectable()

	/**
	 * The writer that rewrites a credential's secret in place, for a plain inject-only secret only.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The `credential` object UUID.
	 *
	 * @return InjectableSecretWriter The writer.
	 *
	 * @throws CredentialAccessDeniedException When there is no writer, or the credential is not a plain inject-only secret.
	 */
	private function rewriteWriterFor(array $data, string $credentialId): InjectableSecretWriter {
		$provider = $this->resolveProvider(data: $data, credentialId: $credentialId);
		$kind     = $this->kindOf(provider: $provider);
		$writer   = $this->outbound->tokens->secretWriter;
		if ($this->isInjectOnly(provider: $provider) === false || $writer === null
			|| in_array($kind, [self::KIND_OUTSIDE_VAULT, self::KIND_GITHUB_APP], true) === true
			|| $this->secretStaysInside(kind: $kind) === true
		) {
			$this->deny(reason: 'only a plain inject-only secret is rewritten in place', credentialId: $credentialId);
		}

		return $writer;
	}//end rewriteWriterFor()

	/**
	 * Set and unset top-level fields of an inject-only credential that stores a JSON document, atomically.
	 *
	 * Completing a credential (a provider-issued webhook secret, an installation id)
	 * then needs no read and rewrite of the whole document by the caller, which a
	 * concurrent writer could overwrite. Behind the same two guards as
	 * {@see rewriteInjectable()}; the document is read and written under the
	 * credential's lock ({@see InjectableSecretWriter::updateFields()}), and a
	 * caller may pass the version it read for an optimistic check. A proxy
	 * credential, a token set, a client secret and an outside-vault credential are
	 * refused. Every update writes one audit line with the credential, the app, the
	 * acting user, the field names and the result, never a value. TRUSTED
	 * IN-PROCESS PATH only: not HTTP-routed and not on {@see CredentialBrokerInterface}.
	 *
	 * @param InjectableSecretRequest $request The credential, the calling app and the identities a sessionless caller asserts.
	 * @param CredentialFieldChanges  $changes The fields to set and unset.
	 *
	 * @return string The version of the new document.
	 *
	 * @throws CredentialFieldConflictException When another write holds the lock or the document changed since it was read.
	 * @throws CredentialAccessDeniedException  When a guard refuses or the credential does not hold a JSON object.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
	 */
	public function updateInjectableFields(InjectableSecretRequest $request, CredentialFieldChanges $changes): string {
		$result = 'updated';
		try {
			return $this->applyFieldChanges(request: $request, changes: $changes);
		} catch (Throwable $e) {
			$result = 'refused: ' . get_class($e);
			throw $e;
		} finally {
			$this->outbound->logger->info(
				'[CredentialBroker] credential fields updated',
				[
					'credential' => $request->credentialId,
					'app'        => $request->appId,
					'actingUser' => $request->actingUserId,
					'set'        => $changes->setNames(),
					'unset'      => $changes->unset,
					'result'     => $result,
				]
			);
		}
	}//end updateInjectableFields()

	/**
	 * Admit the caller and apply field changes to the stored document under the credential's lock.
	 *
	 * @param InjectableSecretRequest $request The credential, the calling app and the identities a sessionless caller asserts.
	 * @param CredentialFieldChanges  $changes The fields to set and unset.
	 *
	 * @return string The version of the new document.
	 *
	 * @throws CredentialAccessDeniedException When a guard refuses, or the write does.
	 */
	private function applyFieldChanges(InjectableSecretRequest $request, CredentialFieldChanges $changes): string {
		$request = $this->byUuid(request: $request);
		$credential = $this->loadAdmittedCredential(ask: self::admissionOf(request: $request));
		$data = $credential->jsonSerialize();
		$this->assertAppAllowed(data: $data, appId: $request->appId, credentialId: $request->credentialId);

		$writer = $this->fieldWriterFor(data: $data, credentialId: $request->credentialId);
		$uuid   = (string)$credential->getUuid();
		$scope = $this->scopeOf(data: $data);

		return $writer->updateFields(
			slot: new CredentialSlot(uuid: $uuid, scope: $scope, owner: (string)($data['owner'] ?? ($data['@self']['owner'] ?? ''))),
			changes: $changes,
			read: fn (): ?string => $this->secretOf(credentialId: $uuid, scope: $scope, data: $data)
		);
	}//end applyFieldChanges()

	/**
	 * The writer that updates an inject-only credential's fields in place, for a credential held here.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The `credential` object UUID.
	 *
	 * @return InjectableSecretWriter The writer.
	 *
	 * @throws CredentialAccessDeniedException When there is no writer, or the credential is not inject-only,
	 *                                         is held in an outside vault or keeps its secret in custody.
	 */
	private function fieldWriterFor(array $data, string $credentialId): InjectableSecretWriter {
		$writer = $this->outbound->tokens->secretWriter;
		if ($writer === null || $this->heldHereInjectOnly(data: $data, credentialId: $credentialId) === false) {
			$this->deny(reason: 'only an inject-only credential held here has its fields updated', credentialId: $credentialId);
		}

		return $writer;
	}//end fieldWriterFor()

	/**
	 * Whether a credential is inject-only and its secret is held here, neither in an outside vault nor in custody.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The `credential` object UUID.
	 *
	 * @return bool True when an app may have the credential's fields updated.
	 *
	 * @throws CredentialAccessDeniedException When the provider is unknown.
	 */
	private function heldHereInjectOnly(array $data, string $credentialId): bool {
		$provider = $this->resolveProvider(data: $data, credentialId: $credentialId);
		$kind     = $this->kindOf(provider: $provider);

		return $this->isInjectOnly(provider: $provider) === true
			&& $kind !== self::KIND_OUTSIDE_VAULT && OutsideCustody::isOutside(data: $data) === false
			&& $this->secretStaysInside(kind: $kind) === false;
	}//end heldHereInjectOnly()

	/**
	 * Resolve every field of an inject-only credential, each with its sensitivity (#4009).
	 *
	 * The field-aware sibling of {@see resolveInjectableFor()}, behind the same two guards
	 * (access, allowed app) and the same inject-only, token-set and outside-vault rules: a
	 * proxy credential answers null so the caller routes to {@see request()}. A store that
	 * holds several named values (keepiq: `url`, `login`, `key` and the members of
	 * `additionalFields` a secret request filled) answers all of them; a single-value store,
	 * or a credential held in an outside vault, answers the one `key`. Fields with
	 * `secret: false` (a URL, a login or client id) may be shown to an operator; every
	 * `secret: true` field follows the same never-render, never-log rule as {@see resolveInjectable()}.
	 * TRUSTED IN-PROCESS PATH only, exactly as resolveInjectable().
	 *
	 * @param InjectableSecretRequest $request The credential, the calling app and the identities a sessionless caller asserts.
	 *
	 * @return array<string, array{value: string, secret: bool}>|null The fields by name, or null for a proxy credential.
	 *
	 * @throws CredentialAccessDeniedException When Guard 1 or 2 fails, or an inject-only credential has nothing stored.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
	 */
	public function resolveInjectableFields(InjectableSecretRequest $request): ?array {
		$request = $this->byUuid(request: $request);
		$credential = $this->loadAdmittedCredential(ask: self::admissionOf(request: $request));
		$data = $credential->jsonSerialize();

		$this->assertAppAllowed(data: $data, appId: $request->appId, credentialId: $request->credentialId);

		if ($this->answersOneField(data: $data, credentialId: $request->credentialId) === true) {
			$secret = $this->injectableSecret(data: $data, credentialId: $request->credentialId);
			if ($secret === null) {
				return null;
			}

			return [CredentialFieldReader::FIELD_KEY => ['value' => $secret, 'secret' => true]];
		}

		return $this->storedInjectableFields(data: $data, credentialId: $request->credentialId);
	}//end resolveInjectableFields()

	/**
	 * The named fields of an inject-only credential whose store holds several values.
	 *
	 * @param array<string, mixed> $data         The credential's data.
	 * @param string               $credentialId The credential id, for the refusal.
	 *
	 * @return array<string, array{value: string, secret: bool}>|null The fields, or null for a credential that never resolves app-side.
	 *
	 * @throws CredentialAccessDeniedException When the connection is an outside vault or nothing is stored.
	 */
	private function storedInjectableFields(array $data, string $credentialId): ?array {
		// The same routing as injectableSecret(), without reading the single value twice.
		$provider = $this->resolveProvider(data: $data, credentialId: $credentialId);
		$kind     = $this->kindOf(provider: $provider);
		if ($kind === self::KIND_OUTSIDE_VAULT) {
			$this->deny(reason: 'an outside-vault connection is never resolved app-side', credentialId: $credentialId);
		}

		if ($this->secretStaysInside(kind: $kind) === true || $this->isInjectOnly(provider: $provider) === false) {
			return null;
		}

		// AnswersOneField() answered false, so the store reads fields.
		$fields = $this->fieldsOf(credentialId: $credentialId, scope: $this->scopeOf(data: $data), data: $data);
		if ($fields === null || $fields === []) {
			$this->deny(reason: 'no secret stored for inject-only credential', credentialId: $credentialId);
		}

		return $fields;
	}//end storedInjectableFields()

	/**
	 * Check an inbound HMAC against the secret held under a credential; the secret never leaves this method.
	 *
	 * Runs Guard 1 (access) and Guard 2 (allowed app) with the check's acting user as the
	 * identity and any user session ignored, exactly as {@see requestForBackgroundUser()}.
	 * Only an inject-only credential is used; a token set, a client secret and a proxy
	 * credential answer false. Every check writes one audit line with the credential, the
	 * app, the acting user and the result, never the secret. Not HTTP-routed and not on
	 * {@see CredentialBrokerInterface}: its caller is OpenRegister's own webhook trigger,
	 * through {@see CredentialBrokerHmacInterface}.
	 *
	 * @param HmacCheck $check The credential, app, acting user and the signature to check.
	 *
	 * @return bool True only when the signature matches; false on a mismatch and on every refusal.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
	 */
	#[\Override]
	public function verifyHmac(HmacCheck $check): bool {
		$previous = $this->ignoreSession;
		$this->ignoreSession = true;
		try {
			$result = $this->hmacResult(check: $check);
		} catch (Throwable $e) {
			$result = 'refused: ' . get_class($e);
		} finally {
			$this->ignoreSession = $previous;
		}

		$this->outbound->logger->info(
			'[CredentialBroker] hmac verification',
			[
				'credential' => $check->credentialId,
				'app'        => $check->appId,
				'actingUser' => $check->actingUserId,
				'result'     => $result,
			]
		);

		return $result === 'valid';
	}//end verifyHmac()

	/**
	 * The outcome of one HMAC check behind the access and allowed-app guards.
	 *
	 * @param HmacCheck $check The check.
	 *
	 * @return string `valid`, `invalid` or the refusal.
	 *
	 * @throws CredentialAccessDeniedException When a guard refuses.
	 */
	private function hmacResult(HmacCheck $check): string {
		if (trim($check->actingUserId) === '') {
			$this->deny(reason: 'an HMAC check must name the identity it acts as', credentialId: $check->credentialId);
		}

		$credentialId = $this->credentialUuid(ask: new CredentialAdmissionRequest(credentialId: $check->credentialId, actingUserId: $check->actingUserId));
		$credential   = $this->loadAdmittedCredential(
			ask: new CredentialAdmissionRequest(credentialId: $credentialId, actingUserId: $check->actingUserId)
		);
		$data = $credential->jsonSerialize();
		$this->assertAppAllowed(data: $data, appId: $check->appId, credentialId: $credentialId);

		$provider = $this->resolveProvider(data: $data, credentialId: $credentialId);
		if ($this->isInjectOnly(provider: $provider) === false || $this->secretStaysInside(kind: $this->kindOf(provider: $provider)) === true) {
			return 'refused: not an inject-only credential';
		}

		$stored = $this->storedSecret(data: $data, credentialId: $credentialId);
		if ($stored !== null && $check->signature->matches(stored: $stored) === true) {
			return 'valid';
		}

		return 'invalid';
	}//end hmacResult()

	/**
	 * Whether a credential answers the single `key` field: a single-value store, an outside
	 * credential, or a GitHub App credential (which answers its minted token, never the key document).
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The credential uuid.
	 *
	 * @return bool
	 */
	private function answersOneField(array $data, string $credentialId): bool {
		if ($this->sources->credentialStore instanceof CredentialFieldReader === false || OutsideCustody::isOutside(data: $data) === true) {
			return true;
		}

		$provider = $this->resolveProvider(data: $data, credentialId: $credentialId);
		return $this->kindOf(provider: $provider) === self::KIND_GITHUB_APP;
	}//end answersOneField()

	/**
	 * The stored secret of an admitted credential, or null when its provider keeps it inside OpenRegister.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The `credential` object UUID.
	 *
	 * @return string|null The raw secret for an inject-only credential, or null for a proxy credential or a token set.
	 *
	 * @throws CredentialAccessDeniedException When the provider is unknown or an inject-only credential has no stored secret.
	 */
	private function injectableSecret(array $data, string $credentialId): ?string {
		// Only inject-only credentials may be resolved app-side; a proxy credential's secret
		// stays inside OR — signal that with null so the caller routes to request() instead.
		$provider = $this->resolveProvider(data: $data, credentialId: $credentialId);
		$kind     = $this->kindOf(provider: $provider);
		if ($this->staysInCustody(kind: $kind, credentialId: $credentialId) === true
			|| $this->isInjectOnly(provider: $provider) === false
		) {
			return null;
		}

		// Both guards ran in resolveInjectableFor() before this point, so an app
		// they refuse never makes the broker contact an outside vault.
		$secret = $this->requiredStoredSecret(data: $data, credentialId: $credentialId);
		if ($kind === self::KIND_GITHUB_APP) {
			return $this->installationToken(document: $secret, credentialId: $credentialId);
		}

		return $secret;
	}//end injectableSecret()

	/**
	 * The stored secret of an inject-only credential, which must have one.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The `credential` object UUID.
	 *
	 * @return string The stored secret.
	 *
	 * @throws CredentialAccessDeniedException When no secret is stored.
	 */
	private function requiredStoredSecret(array $data, string $credentialId): string {
		$secret = $this->storedSecret(data: $data, credentialId: $credentialId);
		if ($secret === null) {
			$this->deny(reason: 'no secret stored for inject-only credential', credentialId: $credentialId);
		}

		return (string)$secret;
	}//end requiredStoredSecret()

	/**
	 * Whether a credential of this kind keeps its secret in the broker's custody, refusing an outside-vault one.
	 *
	 * An OAuth2 token set is NEVER offered app-side, and the check deliberately runs BEFORE
	 * the inject-only one rather than resting on it. A token set's whole point is that the
	 * refresh token — a long-lived credential the owner cannot revoke piecemeal — stays in
	 * custody, and ADR-064 decision #8 says so; handing the stored document to an app would
	 * give it exactly that, plus a JSON blob where it expected a bearer token. Resting on
	 * `inject_only` being false would make the guarantee an accident of how a catalogue entry
	 * happens to be written, so a future entry that set both flags would silently start
	 * leaking. Both paths then refuse such an entry, which is the right answer for a catalogue
	 * that contradicts itself. A client secret is the same kind of long-lived custody secret:
	 * only the token it is exchanged for ever leaves the broker, and only inside a proxied call.
	 *
	 * @param string $kind         The provider's credential kind.
	 * @param string $credentialId The `credential` object UUID.
	 *
	 * @return bool True when the secret stays inside OpenRegister (the caller answers null).
	 *
	 * @throws CredentialAccessDeniedException When the kind is an outside-vault connection.
	 */
	private function staysInCustody(string $kind, string $credentialId): bool {
		if ($this->secretStaysInside(kind: $kind) === true) {
			$this->outbound->logger->warning(
				'[CredentialBroker] resolveInjectable refused for the ' . $kind . ' kind: ' . $credentialId
			);

			return true;
		}

		if ($kind === self::KIND_OUTSIDE_VAULT) {
			$this->deny(reason: 'an outside-vault connection is never resolved app-side', credentialId: $credentialId);
		}

		return false;
	}//end staysInCustody()

	/**
	 * A one-hour installation token for a stored GitHub App key document, which itself stays in custody.
	 *
	 * @param string $document     The stored App key document.
	 * @param string $credentialId The `credential` object UUID.
	 *
	 * @return string The installation token.
	 *
	 * @throws CredentialAccessDeniedException When GitHub App token minting is unavailable.
	 */
	private function installationToken(#[\SensitiveParameter] string $document, string $credentialId): string {
		$minter = $this->outbound->tokens->githubAppTokens;
		if ($minter === null) {
			$this->deny(reason: 'GitHub App token minting is unavailable', credentialId: $credentialId);
		}

		return $minter->tokenFor(document: $document, credentialId: $credentialId);
	}//end installationToken()

	/**
	 * The stored secret of an admitted credential.
	 *
	 * A personal secret sits in its OWNER's vault. A call admitted through a share runs
	 * as the recipient, so a store keyed by user is asked for the owner's entry; a store
	 * keyed by credential alone answers the plain read. Only called after admission.
	 *
	 * @param string               $credentialId The credential uuid.
	 * @param string               $scope        The credential scope.
	 * @param array<string, mixed> $data         The admitted credential's data.
	 *
	 * @return string|null The secret, or null when nothing is stored.
	 */
	private function secretOf(string $credentialId, string $scope, array $data): ?string {
		$store = $this->sources->credentialStore;
		$owner = (string)($data['owner'] ?? ($data['@self']['owner'] ?? ''));
		if ($scope !== self::SCOPE_ORGANISATION && $owner !== '' && $store instanceof OwnerVaultSecretReader) {
			return $store->getForOwner(uuid: $credentialId, ownerUid: $owner);
		}

		return $store->get($credentialId, $scope);
	}//end secretOf()

	/**
	 * The stored fields of an admitted credential, read like secretOf(): a personal
	 * credential's from its owner's vault where the store keys by user.
	 *
	 * @param string               $credentialId The credential uuid.
	 * @param string               $scope        The credential scope.
	 * @param array<string, mixed> $data         The admitted credential's data.
	 *
	 * @return array<string, array{value: string, secret: bool}>|null The fields, or null when nothing is stored.
	 */
	private function fieldsOf(string $credentialId, string $scope, array $data): ?array {
		$store = $this->sources->credentialStore;
		$owner = (string)($data['owner'] ?? ($data['@self']['owner'] ?? ''));
		if ($scope !== self::SCOPE_ORGANISATION && $owner !== '' && $store instanceof OwnerVaultSecretReader) {
			return $store->getFieldsForOwner(uuid: $credentialId, ownerUid: $owner);
		}

		if ($store instanceof CredentialFieldReader === false) {
			return null;
		}

		return $store->getFields($credentialId, $scope);
	}//end fieldsOf()

	/**
	 * The secret as held: read from the outside vault for an outside credential, else from the custody leaf.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The credential uuid.
	 *
	 * @return string|null The secret, or null when nothing is stored.
	 */
	private function storedSecret(array $data, string $credentialId): ?string {
		if (OutsideCustody::isOutside(data: $data) === true) {
			return $this->outsideSecret(data: $data, credentialId: $credentialId);
		}

		$secret = $this->secretOf(credentialId: $credentialId, scope: $this->scopeOf(data: $data), data: $data);
		if ($secret === null) {
			return null;
		}

		return (string)$secret;
	}//end storedSecret()

	/**
	 * The secret of an admitted outside credential, read from its vault now.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The credential uuid.
	 *
	 * @return string The secret, held only for this call.
	 *
	 * @throws CredentialAccessDeniedException When no reader is available or the reference is not usable.
	 * @throws CredentialUpstreamException When the vault cannot give the secret.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-authorization-is-decided-before-an-outside-secret-is-read
	 */
	private function outsideSecret(array $data, string $credentialId): string {
		$custody = $this->outbound->tokens->outsideCustody;
		if ($custody === null) {
			$this->deny(reason: 'outside vault reader is unavailable', credentialId: $credentialId);
		}

		return $custody->secretFor(data: $data, credentialId: $credentialId);
	}//end outsideSecret()

	/**
	 * Mint a credential: persist its metadata object and store its secret to the vault.
	 *
	 * The single mint path for the whole instance — the HTTP controller and any
	 * in-process caller (an openconnector migration repair step folding an inline
	 * plaintext source secret into the broker, say) go through here, so the metadata
	 * shape, the vault write, and the atomicity contract are defined exactly once.
	 *
	 * SESSIONLESS BY CONSTRUCTION: no `IUserSession` is consulted — the `$owner` is
	 * an ASSERTION by the trusted caller (the controller passes the session uid; a
	 * repair step derives it from durable job context, never from request input).
	 * This mirrors the `actingUserId` posture of {@see request()} / {@see resolveInjectable()}
	 * (design D-K) and lets a background job mint without an HTTP session.
	 *
	 * AUTHORIZATION IS THE CALLER'S: minting is not itself a guarded operation — the
	 * provider-catalogue validation and the organisation-administrator gate are
	 * request/authz concerns that live in {@see \OCA\OpenRegister\Controller\CredentialController}.
	 * This method takes an ALREADY-RESOLVED `$scope` + `$organisation` and trusts them.
	 *
	 * ATOMICITY: the metadata object and the vault secret are two stores with no shared
	 * transaction. When the vault write fails AFTER the object was saved we would be left
	 * with a metadata object that no secret backs — a credential that looks usable in the
	 * UI and fails closed at broker time with "no secret stored". Rather than ship that,
	 * the orphaned object is deleted and the original vault failure is rethrown, so a mint
	 * either yields a complete credential or yields nothing. A failure to delete the orphan
	 * is logged (secret-free) and does not mask the original error.
	 *
	 * The `$secret` NEVER reaches an OR object, a log line, or the return value — it is
	 * handed straight to the {@see CredentialStore} leaf and otherwise untouched
	 * (the CredentialStore contract).
	 *
	 * @param CredentialMint        $mint    The name, provider, owner and connection metadata.
	 * @param CredentialMintOptions $options The allowed apps, the secret, the resolved scope and the organisation.
	 *
	 * @return ObjectEntity The persisted credential entity (its `getUuid()` is the credential id / credentialRef).
	 *
	 * @throws \InvalidArgumentException When the name is empty, an organisation-scoped mint carries no organisation,
	 *                                   or the supplied instance host is not a safe public https origin.
	 * @throws Throwable When the object save or the vault write fails (the orphaned object is removed first).
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-per-account-host-is-pinned-at-mint-and-immutable-afterwards
	 */
	#[\Override]
	public function mintCredential(CredentialMint $mint, #[\SensitiveParameter] CredentialMintOptions $options): ObjectEntity {
		$data = $this->mintData(mint: $mint, options: $options);

		// Garbage-in prevention: a copy-pasted secret can carry a trailing
		// newline or stray whitespace that later fails header injection at
		// call time (openregister broker-error-swallow incident). Trim it
		// once, here, so every mint (HTTP create + any in-process minter)
		// stores the same normalised value. An all-whitespace secret trims
		// to '', which the empty-secret branch below already treats as
		// "metadata only, no vault write".
		$secret = $this->trimmedSecret(secret: $options->secret());
		$this->assertOutsideMintable(data: $data, secret: $secret);

		$saved = $this->savedCredential(data: $data);
		if ($secret === null || $secret === '') {
			return $saved;
		}

		$this->storeMintedSecret(uuid: (string)$saved->getUuid(), options: $options);

		return $saved;
	}//end mintCredential()

	/**
	 * Refuses to mint an outside credential this instance cannot hold or that names a vault connection it may not use.
	 *
	 * An outside credential holds no secret here, and must name a vault connection
	 * of its own organisation or owner (credential-outside-vault-reference 1.2).
	 *
	 * @param array<string, mixed> $data   The credential's metadata.
	 * @param string|null          $secret The trimmed secret, if any.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When outside vault credentials are unavailable or the reference is not mintable.
	 */
	private function assertOutsideMintable(array $data, #[\SensitiveParameter] ?string $secret): void {
		if (OutsideCustody::isOutside(data: $data) === false) {
			return;
		}

		if ($this->outbound->tokens->outsideCustody === null) {
			throw new InvalidArgumentException(message: 'Outside vault credentials are not available on this instance');
		}

		$this->outbound->tokens->outsideCustody->assertMintable(data: $data, secret: $secret);
	}//end assertOutsideMintable()

	/**
	 * Persists the credential-metadata object in system context.
	 *
	 * Mint is a trusted, caller-authorized operation ("authorization is the caller's" — the
	 * controller runs the provider-catalogue + organisation-admin gate; a repair-step migration
	 * is itself system-trusted), so the write MUST NOT be re-gated by RBAC here. Without
	 * `_rbac: false` a SESSIONLESS caller (an occ/repair migration folding an inline source
	 * secret into the broker) fails the create with NotAuthorizedException — the write ran as
	 * the anonymous principal. This mirrors the rollback delete in discardOrphanedCredential,
	 * which bypasses RBAC for exactly this reason.
	 *
	 * @param array<string, mixed> $data The credential's metadata.
	 *
	 * @return ObjectEntity The saved credential object.
	 */
	private function savedCredential(array $data): ObjectEntity {
		return $this->sources->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA)),
			_rbac: false,
			_multitenancy: false
		);
	}//end savedCredential()

	/**
	 * Writes a minted credential's secret to the vault, discarding the credential object when that fails.
	 *
	 * @param string                $uuid    The saved credential's UUID.
	 * @param CredentialMintOptions $options The mint options, carrying the secret and the scope.
	 *
	 * @return void
	 *
	 * @throws Throwable The vault's failure, after the orphaned credential object is removed.
	 */
	private function storeMintedSecret(string $uuid, #[\SensitiveParameter] CredentialMintOptions $options): void {
		try {
			$this->sources->credentialStore->put($uuid, (string)$this->trimmedSecret(secret: $options->secret()), self::mintScope(options: $options));
		} catch (Throwable $e) {
			$this->discardOrphanedCredential(uuid: $uuid);
			throw $e;
		}
	}//end storeMintedSecret()

	/**
	 * The credential object a mint persists, validated.
	 *
	 * Only an organisation-scoped credential carries scope/organisation: a personal
	 * credential's property bag stays byte-for-byte what it has always been (design D1).
	 *
	 * @param CredentialMint        $mint    The name, provider, owner and connection metadata.
	 * @param CredentialMintOptions $options The allowed apps, the resolved scope and the organisation.
	 *
	 * @return array<string, mixed> The object data.
	 *
	 * @throws InvalidArgumentException When the name or provider is empty, an organisation-scoped mint carries
	 *                                  no organisation, or the supplied instance host is not a safe public https origin.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function mintData(CredentialMint $mint, #[\SensitiveParameter] CredentialMintOptions $options): array {
		$name = self::mintName(mint: $mint);
		$data = array_merge(
			[
				'name' => $name,
				'provider' => $mint->provider,
				'owner' => $mint->owner,
				'allowedApps' => array_values($options->allowedApps),
				'createdAt' => (new DateTimeImmutable())->format(DATE_ATOM),
			],
			self::connectionMetadata(metadata: $mint->metadata)
		);

		return self::withMintScope(data: $data, options: $options);
	}//end mintData()

	/**
	 * The trimmed name of a credential to mint, which must name a provider too.
	 *
	 * @param CredentialMint $mint The name and provider to mint.
	 *
	 * @return string The trimmed name.
	 *
	 * @throws InvalidArgumentException When the name or the provider is empty.
	 */
	private static function mintName(CredentialMint $mint): string {
		$name = trim($mint->name);
		if ($name === '' || trim($mint->provider) === '') {
			throw new InvalidArgumentException(message: 'A credential requires a name and a provider');
		}

		return $name;
	}//end mintName()

	/**
	 * A credential's data with its organisation scope set, for an organisation-scoped mint.
	 *
	 * @param array<string, mixed>  $data    The credential's data.
	 * @param CredentialMintOptions $options The resolved scope and the organisation.
	 *
	 * @return array<string, mixed> The data, unchanged for a personal mint.
	 *
	 * @throws InvalidArgumentException When an organisation-scoped mint carries no organisation.
	 */
	private static function withMintScope(array $data, #[\SensitiveParameter] CredentialMintOptions $options): array {
		if (self::mintScope(options: $options) !== self::SCOPE_ORGANISATION) {
			return $data;
		}

		$organisation = trim((string)$options->organisation);
		if ($organisation === '') {
			throw new InvalidArgumentException(message: 'An organisation-scoped credential requires an organisation');
		}

		$data['scope']        = self::SCOPE_ORGANISATION;
		$data['organisation'] = $organisation;

		return $data;
	}//end withMintScope()

	/**
	 * The scope a mint stores under: organisation when asked for, personal for anything else.
	 *
	 * @param CredentialMintOptions $options The mint options.
	 *
	 * @return string `organisation` or `personal`.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private static function mintScope(#[\SensitiveParameter] CredentialMintOptions $options): string {
		if ($options->scope === self::SCOPE_ORGANISATION) {
			return self::SCOPE_ORGANISATION;
		}

		return self::SCOPE_PERSONAL;
	}//end mintScope()

	/**
	 * Reduce caller-supplied connection metadata to the properties a mint may set.
	 *
	 * An ALLOW-LIST rather than a filter of forbidden keys, because the failure mode
	 * of a deny-list is a property nobody thought of. `instanceBaseUrl` is validated
	 * here rather than trusted, because a mint is the one moment it may be written:
	 * afterwards it is the credential's host-lock and the controller refuses to
	 * change it.
	 *
	 * @param array<string, mixed> $metadata The caller's proposed metadata.
	 *
	 * @return array<string, mixed> The accepted subset.
	 *
	 * @throws InvalidArgumentException When `instanceBaseUrl` is not a safe public https origin.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-per-account-host-is-pinned-at-mint-and-immutable-afterwards
	 */
	public static function connectionMetadata(array $metadata): array {
		$accepted = [];
		foreach (self::CONNECTION_METADATA_KEYS as $key) {
			if (array_key_exists($key, $metadata) === true) {
				$accepted[$key] = $metadata[$key];
			}
		}

		$host = trim((string)($metadata['instanceBaseUrl'] ?? ''));
		if ($host !== '') {
			$accepted['instanceBaseUrl'] = OAuth2InstanceOrigin::normalise(candidate: $host);
		}

		return $accepted;
	}//end connectionMetadata()

	/**
	 * Remove a credential metadata object whose vault write failed (mint rollback).
	 *
	 * Best-effort by design: the caller is already unwinding a vault failure and that
	 * error must reach it unmasked, so a delete failure is logged (secret-free) and
	 * swallowed. Worst case the orphan survives and fails closed at broker time.
	 *
	 * @param string $uuid The orphaned credential object's UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function discardOrphanedCredential(string $uuid): void {
		try {
			$this->sources->objectService->deleteObject(
				deletion: new ObjectDeletion(
					uuid: $uuid,
					target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA)
				),
				_rbac: false
			);
		} catch (Throwable $e) {
			$this->outbound->logger->error(
				'Credential broker: failed to roll back credential {uuid} after its secret could not be stored',
				['uuid' => $uuid, 'exception' => $e]
			);
		}
	}//end discardOrphanedCredential()

	/**
	 * The provider of a credential, or null when there is no such credential or it cannot be read.
	 *
	 * @param string $credentialId The credential object UUID.
	 *
	 * @return string|null The provider id.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	#[\Override]
	public function providerOf(string $credentialId): ?string {
		try {
			$entity = (new OAuth2CredentialObjects(objectService: $this->sources->objectService))->find(credentialId: $credentialId);
		} catch (Throwable $e) {
			return null;
		}

		$provider = $entity?->getObject()['provider'] ?? null;
		if (is_string($provider) === false) {
			return null;
		}

		return $provider;
	}//end providerOf()

	/**
	 * Remove a credential object and its stored secret; both are attempted.
	 *
	 * @param string $credentialId The credential object UUID.
	 * @param string $scope        The scope the secret is stored under.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the object or the secret could not be removed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	#[\Override]
	public function forget(string $credentialId, string $scope): void {
		$failed = [];
		try {
			(new OAuth2CredentialObjects(objectService: $this->sources->objectService))->delete(credentialId: $credentialId);
		} catch (Throwable $e) {
			$failed[] = 'credential object';
		}

		try {
			$this->sources->credentialStore->delete($credentialId, $scope);
		} catch (Throwable $e) {
			$failed[] = 'stored secret';
		}

		if ($failed !== []) {
			throw new RuntimeException(message: 'Could not remove the '.implode(' and the ', $failed).' of credential '.$credentialId);
		}
	}//end forget()

	/**
	 * Trim leading/trailing whitespace (including newlines) from an incoming secret.
	 *
	 * A `null` secret ("metadata only, no vault write") passes through unchanged.
	 * An all-whitespace secret trims to `''`, which the caller's existing
	 * empty-secret check already treats as "no secret supplied" — introducing
	 * no new edge case.
	 *
	 * @param string|null $secret The raw, caller-supplied secret, or null.
	 *
	 * @return string|null The trimmed secret, or null unchanged.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-secret-is-trimmed-of-surrounding-whitespace-before-storage
	 */
	private function trimmedSecret(#[\SensitiveParameter] ?string $secret): ?string {
		if ($secret === null) {
			return null;
		}

		return trim($secret);
	}//end trimmedSecret()

	/**
	 * Whether a resolved provider entry is inject-only (app-side injection, never proxied).
	 *
	 * @param array<string, mixed> $provider The catalogue provider entry.
	 *
	 * @return bool True when the provider is flagged `inject_only`.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function isInjectOnly(array $provider): bool {
		return ($provider['inject_only'] ?? false) === true;
	}//end isInjectOnly()

	/**
	 * Guard 1 — load the credential and admit the caller per the credential's SCOPE.
	 *
	 * The owner guard is scope-dispatched (design D3), and the change is strictly
	 * ADDITIVE — the personal branch is byte-for-byte the pre-existing owner check:
	 *
	 *   - `personal` (or absent): admit only when the acting identity equals the
	 *     credential `owner`. The acting identity is the SESSION user whenever one
	 *     exists (unconditionally — a session caller cannot impersonate via
	 *     `actingUserId`); only a sessionless in-process caller may assert
	 *     `actingUserId` (design D-K); no identity at all denies as before.
	 *   - `organisation`: admit when a REAL session user is a member of the
	 *     credential's `organisation`, OR — for a SESSIONLESS trusted in-process
	 *     caller (openregister#450) — when the asserted `actingOrganisationId`
	 *     matches the credential's `organisation`. The `actingUserId` fallback is
	 *     never consulted for the organisation branch (org scope is deliberately
	 *     decoupled from any one user's membership, ADR-064 Rule 4).
	 *
	 * The `allowedApps`, provider allow-rule, and host-lock guards then run for
	 * BOTH scopes, unchanged, in {@see request()}.
	 *
	 * @param CredentialAdmissionRequest $ask The `credential` object UUID, the user asserted by sessionless in-process
	 *                                        callers (personal branch only) and the organisation they assert
	 *                                        (organisation branch only).
	 *
	 * @return ObjectEntity The admitted credential entity.
	 *
	 * @throws CredentialAccessDeniedException When missing, unauthenticated, or not admitted.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function loadAdmittedCredential(CredentialAdmissionRequest $ask): ObjectEntity {
		$credential = $this->findCredential(credentialId: $ask->credentialId);
		if ($credential === null) {
			$this->deny(reason: 'credential not found', credentialId: $ask->credentialId);
		}

		$data = $credential->jsonSerialize();

		// Guard 1c — an explicit SHARE admits, subject to the tenant edge.
		//
		// Evaluated before the scope asserts purely so that when nothing admits,
		// the reported denial is still the scope guard's specific reason rather
		// than a generic "not shared". The outcome is identical either way: this
		// branch only ever ADMITS, never denies, and a credential with no
		// `sharedWith` cannot admit here — so every pre-existing verdict is
		// unchanged.
		//
		// A share grants USE. It does not bypass anything downstream: the
		// allowedApps, provider allow-rule and host-lock guards still run on
		// every admitted call, and the secret is still injected server-side and
		// never returned (ADR-004 Rules 1 and 4).
		if ($this->sharedPrincipalAdmits(data: $data, ask: $ask) === true) {
			return $credential;
		}

		// Guard 1d — an OBJECT GRANT on this credential admits (task 8.4).
		//
		// A brokered credential IS an OpenRegister object, so the per-object
		// grant primitive applies to it directly. This is the bridge that lets
		// the bespoke `sharedWith[]` be retired: both are read here, so a
		// credential shared either way is admitted, and nothing has to be
		// migrated before the new path works.
		//
		// The verb is `use`, NOT `read`. Seeing that a credential exists is
		// strictly weaker than spending it (design Q6), and core's bitmask has
		// no `use` — so it rides in the share's attribute bag and is asked for
		// here, at the endpoint that performs the action, exactly as ADR-010
		// Rule 4 requires. A plain read grant does not admit a broker call.
		//
		// ADMIT-ONLY, like 1c: a credential with no grant cannot admit here, so
		// every pre-existing verdict is unchanged.
		if ($this->objectGrantAdmits(data: $data, actingOrganisationId: $ask->actingOrganisationId) === true) {
			return $credential;
		}

		return $this->admitByScope(credential: $credential, data: $data, ask: $ask);
	}//end loadAdmittedCredential()

	/**
	 * The uuid a credential reference stands for: a uuid as given, a name resolved to the one
	 * credential with that name the caller is admitted to.
	 *
	 * @param CredentialAdmissionRequest $ask The reference and the asserted identities.
	 *
	 * @return string The uuid, or the reference unchanged when no admitted credential has that name.
	 *
	 * @throws CredentialAccessDeniedException When the name stands for more than one admitted credential.
	 *
	 * @spec openspec/changes/credential-broker-ref-by-name/specs/credential-broker/spec.md#requirement-a-credential-reference-may-be-the-credentials-name
	 */
	private function credentialUuid(CredentialAdmissionRequest $ask): string {
		$names = new CredentialNames(objectService: $this->sources->objectService);

		return $names->uuidOf(
			ref: $ask->credentialId,
			multitenancy: ($this->sessionUser() !== null),
			admits: fn (string $uuid): bool => $this->admits(
				ask: new CredentialAdmissionRequest(credentialId: $uuid, actingUserId: $ask->actingUserId, actingOrganisationId: $ask->actingOrganisationId)
			)
		);
	}//end credentialUuid()

	/**
	 * Whether the caller is admitted to a credential.
	 *
	 * @param CredentialAdmissionRequest $ask The credential and the asserted identities.
	 *
	 * @return bool
	 */
	private function admits(CredentialAdmissionRequest $ask): bool {
		try {
			$this->loadAdmittedCredential(ask: $ask);
		} catch (CredentialAccessDeniedException) {
			return false;
		}

		return true;
	}//end admits()

	/**
	 * The request with its credential reference resolved to a uuid.
	 *
	 * @param InjectableSecretRequest $request The request.
	 *
	 * @return InjectableSecretRequest
	 *
	 * @throws CredentialAccessDeniedException When the name stands for more than one admitted credential.
	 */
	private function byUuid(InjectableSecretRequest $request): InjectableSecretRequest {
		$uuid = $this->credentialUuid(ask: self::admissionOf(request: $request));
		if ($uuid === $request->credentialId) {
			return $request;
		}

		return new InjectableSecretRequest(
			credentialId: $uuid,
			appId: $request->appId,
			actingUserId: $request->actingUserId,
			actingOrganisationId: $request->actingOrganisationId
		);
	}//end byUuid()

	/**
	 * The admission an in-process app's injectable-secret request asks for.
	 *
	 * @param InjectableSecretRequest $request The credential, calling app and asserted identities.
	 *
	 * @return CredentialAdmissionRequest The credential and the asserted identities.
	 */
	private static function admissionOf(InjectableSecretRequest $request): CredentialAdmissionRequest {
		return new CredentialAdmissionRequest(
			credentialId: $request->credentialId,
			actingUserId: $request->actingUserId,
			actingOrganisationId: $request->actingOrganisationId
		);
	}//end admissionOf()

	/**
	 * Look up a credential object; a lookup that throws is logged with its reason and answers null.
	 *
	 * @param string $credentialId The `credential` object UUID.
	 *
	 * @return ObjectEntity|null The credential, or null when absent or the lookup threw.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function findCredential(string $credentialId): ?ObjectEntity {
		// A sessionless caller (a counterparty request, a background job) has no
		// active organisation, so a tenant-filtered lookup never finds an
		// organisation credential and every guard below is skipped with
		// "credential not found". Without a session the lookup is unscoped and
		// Guard 1 alone decides, on the explicit acting user and organisation;
		// with a session it stays scoped to that session's tenant.
		$sessionless = ($this->sessionUser() === null);
		try {
			return (new WriteCause())->asLookup(fn () => $this->sources->objectService->find(
				id: $credentialId,
				options: new ObjectFindOptions(register: self::REGISTER, schema: self::SCHEMA),
				_rbac: false,
				_multitenancy: ($sessionless === false)
			));
		} catch (Throwable $e) {
			// Log the REASON. A credential that is genuinely absent and a lookup
			// that THREW are entirely different problems, and collapsing both
			// into `$credential = null` makes them indistinguishable — the
			// operator is told "credential not found" about a credential that
			// demonstrably exists.
			//
			// Measured 2026-08-01: a brokered call that returns 200 outside a
			// flow run is denied inside one with `credential not found`, and the
			// reason it is really failing was sitting in this swallowed
			// exception. Diagnosing it without this meant guessing at guards
			// that were never reached.
			//
			// Not re-thrown: a missing credential must still deny rather than
			// 500, and the caller's contract is unchanged. Only the diagnosis
			// improves.
			$this->outbound->logger->warning(
				'[CredentialBrokerService] the credential lookup threw; treating as not found',
				[
					'credential' => $credentialId,
					'reason' => $e->getMessage(),
					'class' => get_class($e),
				]
			);

			return null;
		}//end try
	}//end findCredential()

	/**
	 * The scope half of Guard 1 — organisation membership, or personal ownership.
	 *
	 * Extracted from {@see loadAdmittedCredential()} so that chain stays under the
	 * length budget as guards are added. The order and the verdicts are unchanged:
	 * the same code, in the same sequence, one call further down.
	 *
	 * @param object                     $credential The credential entity.
	 * @param array<string, mixed>       $data       Its serialised data.
	 * @param CredentialAdmissionRequest $ask        The credential UUID (for the denial message) and the asserted
	 *                                               acting user and organisation.
	 *
	 * @return object The admitted credential.
	 */
	private function admitByScope(object $credential, array $data, CredentialAdmissionRequest $ask): object {
		if ($this->scopeOf(data: $data) === self::SCOPE_ORGANISATION) {
			$this->assertOrganisationMember(data: $data, ask: $ask);
			return $credential;
		}

		$this->assertPersonalOwner(credential: $credential, ask: $ask);

		return $credential;
	}//end admitByScope()

	/**
	 * Whether an explicit share admits the acting identity (Guard 1c).
	 *
	 * Returns a boolean rather than denying, so a failed share falls through to
	 * the scope guards and their specific denial reasons. It admits only on a
	 * positive match and fails closed on everything else: no acting identity, an
	 * absent or malformed `sharedWith`, an unresolvable principal, or a principal
	 * outside the credential's organisation.
	 *
	 * TENANT EDGE: when the credential declares an `organisation`, a named
	 * principal is admitted ONLY if it is also inside that organisation. A share
	 * narrows access within a tenant; it can never cross one, and a group is
	 * never consulted as the tenant key (ADR-002 Rule 1) — the organisation UUID
	 * is.
	 *
	 * GROUPS come from the acting identity, resolved the same way the owner guard
	 * resolves it: the session when there is one, otherwise the trusted
	 * in-process `actingUserId` assertion (never request input). With no group
	 * manager wired, no group resolves and a group share admits nobody.
	 *
	 * @param array<string, mixed>       $data The credential's serialised data.
	 * @param CredentialAdmissionRequest $ask  The user and organisation asserted by sessionless in-process callers only.
	 *
	 * @return bool True when a share admits the acting identity.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-broker/spec.md#requirement-share-principal-broker-guard
	 */
	private function sharedPrincipalAdmits(array $data, CredentialAdmissionRequest $ask): bool {
		$sharedWith = ($data[SharePrincipalsInterface::PROP_SHARED_WITH] ?? null);
		if ($this->sharePrincipals === null || is_array($sharedWith) === false || $sharedWith === []) {
			return false;
		}

		$uid = $this->resolveActingIdentity(actingUserId: $ask->actingUserId);
		if ($uid === null) {
			return false;
		}

		if ($this->shareWithinTenant(data: $data, actingOrganisationId: $ask->actingOrganisationId) === false) {
			return false;
		}

		// A credential share grants `use`. The schema's `default: use` is not
		// applied to stored data, so an entry that omits `permission` is treated
		// as the default here rather than being silently dropped.
		return $this->sharePrincipals->grants(
			grantee: new ShareGrantee(userId: $uid, groups: $this->groupsOf(uid: $uid)),
			check: new ShareListCheck(sharedWith: $sharedWith, permissions: ['use', null])
		);
	}//end sharedPrincipalAdmits()

	/**
	 * Whether a per-object GRANT admits the acting identity (Guard 1d).
	 *
	 * A brokered credential is an OpenRegister object, so the object-grant
	 * primitive addresses it directly by UUID — no second share shape is needed
	 * here, which is the whole point of task 8.4.
	 *
	 * THE VERB IS `use`, NOT `read`. Being able to see that a credential exists
	 * is strictly weaker than being able to spend it (design Q6), and core's
	 * permission bitmask has no `use` to carry. So the verb rides in the share's
	 * attribute bag and is asked for HERE — at the endpoint that performs the
	 * action — which is what ADR-010 Rule 4 requires and what keeps the RBAC
	 * evaluator answering only for verbs it defines. A plain read grant on a
	 * credential does not admit a broker call.
	 *
	 * TENANT EDGE: identical to Guard 1c's. When the credential declares an
	 * organisation, a grant admits only inside it. The same helper decides both,
	 * so the two guards cannot drift on the edge that matters most.
	 *
	 * @param array<string, mixed> $data The credential's serialised data.
	 * @param string|null $actingOrganisationId Asserted organisation for sessionless in-process callers.
	 *
	 * @return bool True when a grant carrying `use` admits the acting identity.
	 */
	private function objectGrantAdmits(array $data, ?string $actingOrganisationId = null): bool {
		if ($this->objectGrants === null) {
			// Fail CLOSED. No resolver means no grant, which denies rather than
			// admits — and 1c plus the scope guards still run.
			return false;
		}

		$uuid = (string)($data['id'] ?? $data['uuid'] ?? '');
		if ($uuid === '') {
			return false;
		}

		if ($this->shareWithinTenant(data: $data, actingOrganisationId: $actingOrganisationId) === false) {
			return false;
		}

		$userId = $this->sessionUser()?->getUID();

		return $this->objectGrants->grantCarriesVerb(lookup: new GrantLookup(userId: $userId, objectUuid: $uuid), verb: 'use');
	}//end objectGrantAdmits()

	/**
	 * Whether the acting identity is inside the credential's organisation, when it declares one.
	 *
	 * A credential with no `organisation` carries no tenant constraint (a purely
	 * personal credential), so a share on it is bounded only by its principals.
	 *
	 * @param array<string, mixed> $data The credential's serialised data.
	 * @param string|null $actingOrganisationId Asserted organisation for sessionless in-process callers only.
	 *
	 * @return bool True when there is no tenant constraint, or the caller satisfies it.
	 */
	private function shareWithinTenant(array $data, ?string $actingOrganisationId = null): bool {
		$organisation = (string)($data['organisation'] ?? '');
		if ($organisation === '') {
			return true;
		}

		// Session present: the session is authoritative and any asserted
		// organisation is ignored, so a request-context caller can never escalate
		// by asserting one.
		if ($this->sessionUser() !== null) {
			return $this->principals->organisationService->hasAccessToOrganisation($organisation) === true;
		}

		return $actingOrganisationId !== null && $actingOrganisationId === $organisation;
	}//end shareWithinTenant()

	/**
	 * The acting identity's group ids.
	 *
	 * Resolves through the session user when there is one, else through the
	 * asserted uid. Returns an empty list when groups cannot be resolved, which
	 * makes a group share admit nobody rather than everybody.
	 *
	 * @param string $uid The acting user id.
	 *
	 * @return string[] Group ids, empty when unresolvable.
	 */
	private function groupsOf(string $uid): array {
		if ($this->principals->groupManager === null) {
			return [];
		}

		$user = $this->sessionUser();
		if ($user === null || $user->getUID() !== $uid) {
			$user = $this->principals->userManager?->get($uid);
		}

		if ($user === null) {
			return [];
		}

		return $this->principals->groupManager->getUserGroupIds($user);
	}//end groupsOf()

	/**
	 * Personal owner guard — UNCHANGED: admit only when the acting identity owns it.
	 *
	 * @param ObjectEntity               $credential The loaded credential entity.
	 * @param CredentialAdmissionRequest $ask        The `credential` object UUID (for logging) and the user asserted
	 *                                               by sessionless in-process callers only.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When unauthenticated or not owned.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function assertPersonalOwner(ObjectEntity $credential, CredentialAdmissionRequest $ask): void {
		$ownerUid = $this->resolveActingIdentity(actingUserId: $ask->actingUserId);
		if ($ownerUid === null) {
			$this->deny(reason: 'unauthenticated', credentialId: $ask->credentialId);
		}

		if ($credential->getOwner() !== $ownerUid) {
			$this->deny(reason: 'caller is not the credential owner', credentialId: $ask->credentialId);
		}
	}//end assertPersonalOwner()

	/**
	 * Organisation membership guard — a session member, a matching organisation assertion, or an asserted member.
	 *
	 * ADR-064 Rule 4 REQUIRES an infrastructure credential (a source/consumer secret) to be
	 * `organisation`-scoped, never `personal` — coupling it to one employee would break the
	 * integration the moment that employee leaves. But its trusted in-process consumers (an
	 * openconnector migration repair step, a background sync job) run with NO user session, so
	 * the original design D3 "no session denies" rule left org-scoped infrastructure credentials
	 * unresolvable (openregister#450). This guard therefore admits on TWO paths:
	 *
	 *   - Session present: the session is AUTHORITATIVE. Membership is resolved through
	 *     {@see OrganisationService::hasAccessToOrganisation()} (the session user is a member of —
	 *     or a Nextcloud admin over — the organisation), exactly as before. Any asserted
	 *     `actingOrganisationId` is IGNORED here, so a request-context caller can NEVER escalate
	 *     via the assertion (a session is proof of identity; the assertion is not).
	 *   - Sessionless: admit IFF a non-null `actingOrganisationId` EQUALS the credential's
	 *     `organisation`. This is the only new admit path. It is safe because the assertion is
	 *     settable only by trusted in-process code — request input never reaches it (the routed
	 *     {@see request()} passes null; the controller never reads it; {@see resolveInjectable()}
	 *     is not HTTP-routed). The match is a consistency guard so an org-A assertion cannot
	 *     resolve an org-B credential; resolution stays DECOUPLED from any individual user's
	 *     membership, which is the entire point of organisation scope (ADR-064 Rule 4).
	 *   - Sessionless, acting for a person: a trusted in-process caller that asserts
	 *     `actingUserId` (an Assistant task run from cron for its user) is admitted only when
	 *     that user exists, is enabled and is on the organisation's own member list
	 *     ({@see OrganisationService::isMemberOfOrganisation()}). A Nextcloud administrator gets
	 *     no blanket pass on this path. Any member's task may use the credential, so it is not
	 *     coupled to one employee, and the user it names could already use it in a session.
	 *
	 * @param array<string, mixed>       $data The credential's serialised data.
	 * @param CredentialAdmissionRequest $ask  The `credential` object UUID (for logging) and the organisation and user
	 *                                         asserted by sessionless in-process callers only.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When the org is malformed, the session user is not a member, or the
	 *                                         sessionless caller asserts neither the credential organisation nor
	 *                                         an enabled member of it.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md#requirement-background-acting-user-resolution
	 */
	private function assertOrganisationMember(array $data, CredentialAdmissionRequest $ask): void {
		$organisation = $this->organisationOf(data: $data, credentialId: $ask->credentialId);

		// Session present: the session identity is authoritative and the asserted acting
		// organisation is ignored — membership is resolved exactly as before.
		if ($this->sessionUser() !== null) {
			$this->assertSessionMember(organisation: $organisation, credentialId: $ask->credentialId);
			return;
		}

		if ($this->sessionlessAdmits(organisation: $organisation, ask: $ask) === false) {
			$this->deny(
				reason: 'sessionless organisation resolution requires a matching acting organisation or an acting member',
				credentialId: $ask->credentialId
			);
		}
	}//end assertOrganisationMember()

	/**
	 * The organisation of an organisation credential, which must name one.
	 *
	 * @param array<string, mixed> $data         The credential's data.
	 * @param string               $credentialId The `credential` object UUID.
	 *
	 * @return string The organisation.
	 *
	 * @throws CredentialAccessDeniedException When the credential names no organisation.
	 */
	private function organisationOf(array $data, string $credentialId): string {
		$organisation = (string)($data['organisation'] ?? '');
		if ($organisation === '') {
			$this->deny(reason: 'organisation credential has no organisation', credentialId: $credentialId);
		}

		return $organisation;
	}//end organisationOf()

	/**
	 * Refuses a signed-in caller who is not a member of the credential's organisation.
	 *
	 * @param string $organisation The credential's organisation.
	 * @param string $credentialId The `credential` object UUID.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When the session user is not a member.
	 */
	private function assertSessionMember(string $organisation, string $credentialId): void {
		if ($this->principals->organisationService->hasAccessToOrganisation($organisation) === false) {
			$this->deny(reason: 'caller is not a member of the credential organisation', credentialId: $credentialId);
		}
	}//end assertSessionMember()

	/**
	 * Whether a sessionless, in-process caller may use an organisation credential.
	 *
	 * @param string                     $organisation The credential's organisation.
	 * @param CredentialAdmissionRequest $ask          The asserted acting organisation and acting user.
	 *
	 * @return bool True when the caller asserts this organisation or acts for an enabled member.
	 */
	private function sessionlessAdmits(string $organisation, CredentialAdmissionRequest $ask): bool {
		// Sessionless (in-process by construction — request input never reaches
		// actingOrganisationId). Admit when the trusted caller asserts THIS
		// credential's organisation; matching decouples resolution from any one user.
		if ($ask->actingOrganisationId !== null && $ask->actingOrganisationId === $organisation) {
			return true;
		}

		// Sessionless, acting for a named person: admitted only when that person is an
		// enabled member of the organisation, so the assertion never reaches a credential
		// its user could not use in a session of their own.
		return $this->actingUserIsMember(organisation: $organisation, actingUserId: $ask->actingUserId) === true;
	}//end sessionlessAdmits()

	/**
	 * Whether a sessionless caller's asserted user may use an organisation credential.
	 *
	 * Reached only without a session: {@see assertOrganisationMember()} returns from its
	 * session branch first. Fails closed on every gap: no asserted id, no user manager, an
	 * unknown or disabled user, or a user not on the organisation's member list. A Nextcloud
	 * administrator gets no blanket pass here.
	 *
	 * @param string      $organisation The credential's organisation UUID (non-empty).
	 * @param string|null $actingUserId The asserted user, from trusted in-process code only.
	 *
	 * @return bool True when the asserted user exists, is enabled and is a member of the organisation.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-background-acting-user-resolution
	 */
	private function actingUserIsMember(string $organisation, ?string $actingUserId): bool {
		if ($actingUserId === null || $actingUserId === '' || $this->principals->userManager === null) {
			return false;
		}

		$user = $this->principals->userManager->get($actingUserId);
		if ($user === null || $user->isEnabled() === false) {
			return false;
		}

		return $this->principals->organisationService->isMemberOfOrganisation(
			organisationUuid: $organisation,
			userId: $user->getUID()
		) === true;
	}//end actingUserIsMember()

	/**
	 * Resolve a credential's scope from its serialised data (absent ⇒ personal).
	 *
	 * @param array<string, mixed> $data The credential's serialised data.
	 *
	 * @return string The scope (`personal`|`organisation`).
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function scopeOf(array $data): string {
		$scope = (string)($data['scope'] ?? self::SCOPE_PERSONAL);
		if ($scope === self::SCOPE_ORGANISATION) {
			return self::SCOPE_ORGANISATION;
		}

		return self::SCOPE_PERSONAL;
	}//end scopeOf()

	/**
	 * Resolve the identity the owner guard evaluates against (design D-K).
	 *
	 * Session identity wins UNCONDITIONALLY when a user session exists —
	 * `actingUserId` is ignored there, so a session-context caller can never
	 * impersonate another user. Only when no session exists (background /
	 * cron, in-process by construction: the HTTP controller never forwards an
	 * acting user) is a non-empty `actingUserId` honored. Returns null when
	 * neither identity exists (the caller then denies, failing closed).
	 *
	 * @param string|null $actingUserId Asserted user for sessionless in-process callers only.
	 *
	 * @return string|null The identity for the owner guard, or null when unauthenticated.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function resolveActingIdentity(?string $actingUserId): ?string {
		$user = $this->sessionUser();
		if ($user !== null) {
			return $user->getUID();
		}

		if ($actingUserId !== null && $actingUserId !== '') {
			return $actingUserId;
		}

		return null;
	}//end resolveActingIdentity()

	/**
	 * Guard 2 — assert the calling app is in the credential's allow-list.
	 *
	 * @param array<string, mixed> $data The credential's serialised data.
	 * @param string $appId The authenticated calling app id.
	 * @param string $credentialId The credential UUID (for logging).
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When the app is not allowed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function assertAppAllowed(array $data, string $appId, string $credentialId): void {
		$allowedApps = ($data['allowedApps'] ?? []);
		if (is_array($allowedApps) === false || in_array($appId, $allowedApps, true) === false) {
			$this->deny(reason: 'app "' . $appId . '" not in allowedApps', credentialId: $credentialId);
		}
	}//end assertAppAllowed()

	/**
	 * Resolve the credential's provider: the read-only catalogue first, then an admitted declaration.
	 *
	 * The reviewed catalogue always wins: its identifiers carry no colon, and it is
	 * consulted before the declaration layer is reached. Anything not admitted denies.
	 *
	 * @param array<string, mixed> $data The credential's serialised data.
	 * @param string $credentialId The credential UUID (for logging).
	 *
	 * @return array<string, mixed> The catalogue provider entry.
	 *
	 * @throws CredentialAccessDeniedException When the provider is unknown or not admitted.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function resolveProvider(array $data, string $credentialId): array {
		$providerId = (string)($data['provider'] ?? '');
		$provider = $this->sources->catalogue->get($providerId);
		if ($provider !== null) {
			return $provider;
		}

		$declared = $this->sources->declared;
		if ($declared === null || $declared->isDeclaredIdentifier(identifier: $providerId) === false) {
			$this->deny(reason: 'unknown provider "' . $providerId . '"', credentialId: $credentialId);
		}

		return $this->admittedDeclaredProvider(declared: $declared, data: $data, credentialId: $credentialId);
	}//end resolveProvider()

	/**
	 * The entry of an admitted declared provider, for a credential scoped to the declaring app only.
	 *
	 * The credential must allow exactly the declaring app. Guard 2 has already checked the
	 * calling app is in `allowedApps`, so together they keep a declared provider usable by
	 * the app that declared it and nobody else, whatever path minted the credential.
	 *
	 * @param DeclaredProviderResolver $declared     The declaration admission.
	 * @param array<string, mixed>     $data         The credential's serialised data.
	 * @param string                   $credentialId The credential UUID (for logging).
	 *
	 * @return array<string, mixed> The admitted entry.
	 *
	 * @throws CredentialAccessDeniedException When the declaration is not admitted or the credential is shared wider.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	private function admittedDeclaredProvider(DeclaredProviderResolver $declared, array $data, string $credentialId): array {
		$providerId = (string)($data['provider'] ?? '');
		$state = $declared->resolve(identifier: $providerId);
		if ($state['entry'] === null) {
			$this->deny(
				reason: 'declared provider "' . $providerId . '" is not admitted (' . $state['status'] . ')',
				credentialId: $credentialId
			);
		}

		if (($data['allowedApps'] ?? null) !== [$state['origin']]) {
			$this->deny(
				reason: 'declared provider "' . $providerId . '" is usable only by its declaring app',
				credentialId: $credentialId
			);
		}

		return $state['entry'];
	}//end admittedDeclaredProvider()

	/**
	 * Resolve the value the provider's auth template is substituted with.
	 *
	 * ONE dispatch point for the whole broker, chosen by the CATALOGUE's kind rather
	 * than by the credential object's mirrored one. The catalogue is read-only at
	 * runtime and reviewed on release; the object is writable by its owner. If the
	 * object chose the injection path, an owner could change what their own
	 * credential does with an ordinary object write, which is the sort of thing an
	 * allow-list is supposed to make impossible.
	 *
	 * @param BrokerCallRun $run The admitted call: the credential object's serialised data, the catalogue provider
	 *                           entry, the credential UUID, its scope (selects the custody-leaf owner) and the
	 *                           asserted user for a sessionless in-process caller.
	 *
	 * @return string The value to substitute into the auth header template.
	 *
	 * @throws CredentialAccessDeniedException When nothing usable is stored, or the kind cannot be served.
	 * @throws CredentialRelinkRequiredException When the credential's grant is gone.
	 * @throws CredentialUpstreamException When a required refresh could not be completed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-injection-is-selected-by-kind
	 */
	private function injectionSecret(BrokerCallRun $run): string {
		if (OutsideCustody::isOutside(data: $run->data) === true) {
			return $this->outsideInjectionSecret(run: $run);
		}

		if ($this->kindOf(provider: $run->provider) !== self::KIND_OAUTH2_SET) {
			return $this->storedInjectionSecret(run: $run);
		}

		return $this->tokenSetAccessToken(run: $run);
	}//end injectionSecret()

	/**
	 * The secret of a credential held in an outside vault; only a plain secret can live there.
	 *
	 * @param BrokerCallRun $run The admitted call.
	 *
	 * @return string The secret read from the outside vault.
	 *
	 * @throws CredentialAccessDeniedException When the credential is not of the secret kind.
	 */
	private function outsideInjectionSecret(BrokerCallRun $run): string {
		// A token set is rotated by the broker, so it never lives outside.
		if ($this->kindOf(provider: $run->provider) !== self::KIND_SECRET) {
			$this->deny(reason: 'only a secret-kind credential can be held in an outside vault', credentialId: $run->credentialId);
		}

		return $this->outsideSecret(data: $run->data, credentialId: $run->credentialId);
	}//end outsideInjectionSecret()

	/**
	 * The stored secret of a credential that is not a token set, which must have one.
	 *
	 * @param BrokerCallRun $run The admitted call.
	 *
	 * @return string The stored secret.
	 *
	 * @throws CredentialAccessDeniedException When no secret is stored.
	 */
	private function storedInjectionSecret(BrokerCallRun $run): string {
		$secret = $this->secretOf(credentialId: $run->credentialId, scope: $run->scope, data: $run->data);
		if ($secret === null) {
			$this->deny(reason: 'no secret stored for credential', credentialId: $run->credentialId);
		}

		return (string)$secret;
	}//end storedInjectionSecret()

	/**
	 * A current access token of an OAuth2 token-set credential, refreshed when due.
	 *
	 * @param BrokerCallRun $run The admitted call.
	 *
	 * @return string The access token.
	 *
	 * @throws CredentialAccessDeniedException When the provider has no oauth2 block or the refresh service is unavailable.
	 * @throws CredentialRelinkRequiredException When the credential's grant is gone.
	 * @throws CredentialUpstreamException When a required refresh could not be completed.
	 */
	private function tokenSetAccessToken(BrokerCallRun $run): string {
		if (is_array(($run->provider['oauth2'] ?? null)) === false) {
			$this->deny(reason: 'provider declares the oauth2-token-set kind but carries no oauth2 block', credentialId: $run->credentialId);
		}

		if ($this->outbound->tokens->oauth2Refresh === null) {
			// Fail CLOSED. Without the refresh service the stored document is a
			// token SET, not a bearer token, so falling through to the `secret`
			// branch would inject a JSON blob into an Authorization header and read
			// the provider's refusal as a credential problem.
			$this->deny(reason: 'oauth2 refresh service is unavailable', credentialId: $run->credentialId);
		}

		$address = new TokenSetAddress(credentialId: $run->credentialId, scope: $run->scope);

		return $this->outbound->tokens->oauth2Refresh->accessTokenFor(
			target: new OAuth2RefreshTarget(credential: $run->data, provider: $run->provider, address: $address, actingUserId: $run->actingUserId)
		);
	}//end tokenSetAccessToken()

	/**
	 * Read a provider entry's credential kind, defaulting to the pre-existing one.
	 *
	 * @param array<string, mixed> $provider The catalogue provider entry.
	 *
	 * @return string One of `secret`, `oauth2-token-set`, `client-credentials` or the outside-vault kind.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-credential-kind-is-declared-by-the-provider-catalogue-never-by-the-credential-object
	 */
	private function kindOf(array $provider): string {
		$kind = trim((string)($provider['kind'] ?? ''));

		if ($kind === self::KIND_OAUTH2_SET) {
			return self::KIND_OAUTH2_SET;
		}

		if ($kind === self::KIND_OUTSIDE_VAULT) {
			return self::KIND_OUTSIDE_VAULT;
		}

		if ($kind === self::KIND_GITHUB_APP) {
			return self::KIND_GITHUB_APP;
		}

		if ($kind === self::KIND_CLIENT_CREDENTIALS) {
			return self::KIND_CLIENT_CREDENTIALS;
		}

		return self::KIND_SECRET;
	}//end kindOf()

	/**
	 * Whether a kind's stored secret is a long-lived grant that only the broker may use:
	 * a token set's refresh token, or a client secret. Neither is ever resolved app-side.
	 *
	 * @param string $kind The provider's kind.
	 *
	 * @return bool True for `oauth2-token-set` and `client-credentials`.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-client-credentials-provider-exchanges-its-secret-for-a-token-before-the-call
	 */
	private function secretStaysInside(string $kind): bool {
		return $kind === self::KIND_OAUTH2_SET || $kind === self::KIND_CLIENT_CREDENTIALS;
	}//end secretStaysInside()

	/**
	 * Resolve the base URL a call is host-locked to.
	 *
	 * Almost every entry declares a fixed `baseUrl`. The two whose API host belongs
	 * to the connected ACCOUNT rather than to the provider declare
	 * `baseUrlFrom: "instanceBaseUrl"` instead, and the host then comes from the
	 * credential itself. That MOVES the lock rather than removing it: the value was
	 * validated and pinned at mint and cannot be edited afterwards, so the credential
	 * is locked to one host for its whole life, and every allow-rule still applies.
	 *
	 * @param BrokerCallRun $run The admitted call: its catalogue provider entry, the credential object's serialised
	 *                           data and the credential UUID (for logging).
	 *
	 * @return string The base URL to resolve the caller's path against.
	 *
	 * @throws CredentialAccessDeniedException When a per-credential host is required and is missing or unsafe.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-per-account-host-is-pinned-at-mint-and-immutable-afterwards
	 */
	private function baseUrlFor(BrokerCallRun $run): string {
		$from = trim((string)($run->provider['baseUrlFrom'] ?? ''));
		if ($from === '') {
			return (string)($run->provider['baseUrl'] ?? '');
		}

		if ($from !== 'instanceBaseUrl') {
			$this->deny(reason: 'unsupported baseUrlFrom "' . $from . '"', credentialId: $run->credentialId);
		}

		try {
			return OAuth2InstanceOrigin::normalise(candidate: (string)($run->data['instanceBaseUrl'] ?? ''));
		} catch (InvalidArgumentException $badHost) {
			$this->deny(reason: 'per-credential host is unusable: ' . $badHost->getMessage(), credentialId: $run->credentialId);
		}
	}//end baseUrlFor()

	/**
	 * Guard 3 — assert method + normalised path match one of the provider's allow-rules.
	 *
	 * @param BrokerCallRun $run The admitted call: its catalogue provider entry, upper-cased HTTP method, normalised
	 *                           path (query stripped) and credential UUID (for logging).
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When no allow-rule matches.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function assertRuleAllowed(BrokerCallRun $run): void {
		$method = $run->method;
		$matchPath = $run->matchPath;
		$rules = ($run->provider['allowRules'] ?? []);
		if (is_array($rules) === true) {
			foreach ($rules as $rule) {
				if (is_array($rule) === false) {
					continue;
				}

				$ruleMethod = strtoupper((string)($rule['method'] ?? ''));
				$rulePattern = (string)($rule['pathPattern'] ?? '');
				if ($ruleMethod === $method && $rulePattern !== '' && fnmatch($rulePattern, $matchPath) === true) {
					return;
				}
			}
		}

		$this->deny(reason: 'no allow-rule matches ' . $method . ' ' . $matchPath, credentialId: $run->credentialId);
	}//end assertRuleAllowed()

	/**
	 * Guard 4 — build the resolved URL and verify its host equals the provider host.
	 *
	 * The caller supplies only a path; the URL is `baseUrl . path`. The host of the
	 * resolved URL MUST equal the host of `baseUrl` — defence-in-depth against a path
	 * that tries to smuggle a new authority.
	 *
	 * @param BrokerCallRun $run The admitted call: its catalogue provider entry, caller-supplied path (with any query),
	 *                           credential UUID (for logging) and the credential object's data, for an entry whose
	 *                           host is per credential.
	 *
	 * @return string The host-locked resolved URL.
	 *
	 * @throws CredentialAccessDeniedException When the resolved host does not match the base host.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function resolveAndLockUrl(BrokerCallRun $run): string {
		$baseUrl = $this->baseUrlFor(run: $run);
		$resolvedUrl = $baseUrl . $run->path;

		$baseHost = parse_url($baseUrl, PHP_URL_HOST);
		$resolvedHost = parse_url($resolvedUrl, PHP_URL_HOST);
		if (is_string($baseHost) === false || $baseHost === '' || $resolvedHost !== $baseHost) {
			$this->deny(reason: 'host-lock violation for provider host "' . (string)$baseHost . '"', credentialId: $run->credentialId);
		}

		return $resolvedUrl;
	}//end resolveAndLockUrl()

	/**
	 * Inject the provider's auth scheme (secret substituted) into the request headers.
	 *
	 * The broker owns the auth header: any caller-supplied value for that header (and
	 * for `Host`) is discarded, then the templated secret header is set.
	 *
	 * @param BrokerCallRun $run    The admitted call: its catalogue provider entry and caller-supplied extra headers.
	 * @param string        $secret The raw secret (never logged).
	 *
	 * @return array<string, string> The final request headers with auth injected.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function injectAuth(BrokerCallRun $run, #[\SensitiveParameter] string $secret): array {
		$scheme = ($run->provider['authScheme'] ?? []);
		$headerName = (string)($scheme['header'] ?? 'Authorization');
		$template = (string)($scheme['template'] ?? '{secret}');

		// Discard any caller attempt to set the auth header or the Host header.
		$sanitised = [];
		foreach ($run->headers as $key => $value) {
			$lower = strtolower((string)$key);
			if ($lower === strtolower($headerName) || $lower === 'host') {
				continue;
			}

			$sanitised[(string)$key] = (string)$value;
		}

		$sanitised[$headerName] = str_replace('{secret}', $secret, $template);
		return $sanitised;
	}//end injectAuth()

	/**
	 * Perform the outbound call and return the upstream status, headers, and body.
	 *
	 * A non-2xx upstream status is a COMPLETED call and is returned verbatim
	 * (`http_errors` disabled). Only a transport-level failure throws.
	 *
	 * @param BrokerCallRun $run    The admitted call: its upper-cased HTTP method, caller headers, optional raw
	 *                              request body and credential UUID (for logging).
	 * @param string        $url    The host-locked resolved URL.
	 * @param string        $secret The raw secret injected into this call's headers, redacted out of any
	 *                              transport failure's message before it is logged or re-thrown (design D1).
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The upstream response.
	 *
	 * @throws CredentialUpstreamException When the call fails at the transport level.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-upstream-transport-failures-carry-a-secret-free-real-reason
	 */
	private function performCall(BrokerCallRun $run, string $url, #[\SensitiveParameter] string $secret): array {
		try {
			$client   = $this->outbound->clientService->newClient();
			$response = $client->request($run->method, $url, $this->requestOptions(run: $run, secret: $secret));
		} catch (Throwable $e) {
			// The secret was just injected into these headers a few lines above,
			// so a transport exception's OWN message can embed it verbatim (e.g.
			// NC's HTTP client rejects an invalid header value by quoting the
			// value it rejected — openregister broker-error-swallow incident,
			// where the rejected value WAS the header carrying the secret).
			// Redact before this reaches a log line or an exception object.
			$reason = $this->describeUpstreamFailure(exception: $e, secret: $secret);
			$this->outbound->logger->error(
				'[CredentialBrokerService] upstream call failed',
				['credential' => $run->credentialId, 'error' => $reason]
			);
			throw new CredentialUpstreamException(message: 'Upstream request failed: ' . $reason);
		}

		return self::responseShape(response: $response);
	}//end performCall()

	/**
	 * The HTTP client options of an admitted call: its headers with the secret injected, and its body if any.
	 *
	 * @param BrokerCallRun $run    The admitted call.
	 * @param string        $secret The raw secret to inject.
	 *
	 * @return array<string, mixed> The client options; `http_errors` is off, so a non-2xx status is returned.
	 */
	private function requestOptions(BrokerCallRun $run, #[\SensitiveParameter] string $secret): array {
		$options = [
			'headers' => $this->injectAuth(run: $run, secret: $secret),
			'http_errors' => false,
		];
		if ($run->body !== null) {
			$options['body'] = $run->body;
		}

		return $options;
	}//end requestOptions()

	/**
	 * The upstream response as the broker returns it, with a streamed body read out.
	 *
	 * @param IResponse $response The upstream response.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The upstream response.
	 */
	private static function responseShape(IResponse $response): array {
		$rawBody = $response->getBody();
		if (is_resource($rawBody) === true) {
			$rawBody = stream_get_contents($rawBody);
		}

		return [
			'status' => $response->getStatusCode(),
			'headers' => $response->getHeaders(),
			'body' => (string)$rawBody,
		];
	}//end responseShape()

	/**
	 * Describe a transport failure with the credential's secret redacted.
	 *
	 * Redacts by exact substring rather than by heuristic: the broker already
	 * knows the precise secret value injected into this call, so removing
	 * exactly that string (and its trimmed variant, in case a transport layer
	 * normalises whitespace before surfacing the value) cannot under- or
	 * over-redact the way a generic "looks like a token" pattern could. The
	 * exception's class name is kept — it is real diagnostic signal (a header
	 * rejection vs. a DNS failure vs. a timeout look nothing alike) and cannot
	 * itself carry a secret.
	 *
	 * This description is used for the server-side log line and the
	 * `CredentialUpstreamException` thrown to in-process callers. It is
	 * deliberately NOT surfaced in the HTTP API response — the controller
	 * maps every `CredentialUpstreamException` to a single static generic
	 * message regardless of its content (design D2), so a redaction bug here
	 * can never become a cross-app disclosure over HTTP.
	 *
	 * @param Throwable $exception The transport-level exception.
	 * @param string $secret The exact secret value injected into this call's headers.
	 *
	 * @return string A secret-redacted `ClassName: message` description.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-upstream-transport-failures-carry-a-secret-free-real-reason
	 */
	private function describeUpstreamFailure(Throwable $exception, string $secret): string {
		$message = $exception->getMessage();

		if ($secret !== '') {
			$message = str_replace($secret, '[redacted]', $message);

			$trimmedSecret = trim($secret);
			if ($trimmedSecret !== '' && $trimmedSecret !== $secret) {
				$message = str_replace($trimmedSecret, '[redacted]', $message);
			}
		}

		return get_class($exception) . ': ' . $message;
	}//end describeUpstreamFailure()

	/**
	 * Normalise and validate a caller-supplied path (reject `..`, require a single leading `/`).
	 *
	 * Returns the query-stripped, single-decoded path used for allow-rule matching.
	 *
	 * The query is split off at the first LITERAL `?` of the raw path, the
	 * same place the HTTP client splits the URL it sends. A percent-encoded
	 * `?` or `#` in the path part, or a literal `#`, is refused (#4653): the
	 * check would otherwise see the path cut at the decoded separator while the
	 * outbound call keeps the rest (`/search/code%3F/../../user/keys` matched
	 * `/search/code` and reached `/user/keys`). With the separators refused, the
	 * single decode of the sent path part IS the matched path.
	 *
	 * @param string $path The caller-supplied path.
	 *
	 * @return string The normalised path for matching.
	 *
	 * @throws CredentialAccessDeniedException When the path is empty, protocol-relative, carries an encoded
	 *                                         query or fragment separator, or contains traversal.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function normalisePath(string $path): string {
		if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//') === true) {
			$this->deny(reason: 'path must be a single-slash-rooted relative path', credentialId: '');
		}

		$rawPathPart = $this->rawPathPart(path: $path);
		$this->refuseHiddenSeparators(rawPathPart: $rawPathPart);

		// Single-decode, then reject traversal in the decoded form.
		$matchPath = rawurldecode($rawPathPart);

		// Traversal is a path SEGMENT equal to `..`, not the substring `..`
		// appearing anywhere.
		//
		// The substring test rejected legitimate paths whose segments merely
		// contain dots — GitHub's diff endpoint is `/repos/{o}/{r}/compare/
		// {base}...{head}`, so EVERY commit comparison was denied as traversal.
		// That is not a cosmetic refusal: `hydra-flows-first-port` task 2.5
		// makes "diff the produced tree against the base before moving the ref"
		// a mandatory rail on the commit-by-API path, precisely because
		// `base_tree` overwrites rather than merges and a tree built against a
		// moved base silently reverts files while producing a clean-looking
		// commit. The rail could not be built at all while this guard stood.
		//
		// The security property is unchanged, and is checked both ways in the
		// tests: `/a/../b` and `/a/%2e%2e/b` are still denied, because a
		// traversal always presents as a segment that IS `..` once decoded.
		// A segment like `..b`, `a..b` or `...` is a literal name and never
		// walks anywhere. Double-encoding is unaffected: `%252e%252e` single-
		// decodes to `%2e%2e`, which is not `..`, exactly as before.
		if (in_array('..', explode('/', $matchPath), true) === true) {
			$this->deny(reason: 'path contains traversal', credentialId: '');
		}

		return $matchPath;
	}//end normalisePath()

	/**
	 * Refuse a literal `#` or a percent-encoded `?` or `#` in the path part (#4653).
	 *
	 * See {@see normalisePath()}: with these refused, the single decode of the sent path part is the matched path.
	 *
	 * @param string $rawPathPart The path before its first literal `?`.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When the path part carries such a separator.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function refuseHiddenSeparators(string $rawPathPart): void {
		if (str_contains($rawPathPart, '#') === true || preg_match('/%(3f|23)/i', $rawPathPart) === 1) {
			$this->deny(reason: 'path contains an encoded query or fragment separator', credentialId: '');
		}
	}//end refuseHiddenSeparators()

	/**
	 * The part of a caller path before its first literal `?`, as the outbound URL is split.
	 *
	 * @param string $path The caller-supplied path.
	 *
	 * @return string The path without its query string.
	 */
	private function rawPathPart(string $path): string {
		$queryPos = strpos($path, '?');
		if ($queryPos === false) {
			return $path;
		}

		return substr($path, 0, $queryPos);
	}//end rawPathPart()

	/**
	 * Log a secret-free reason and throw the static access-denied exception.
	 *
	 * @param string $reason The real, secret-free reason (server-side only).
	 * @param string $credentialId The credential UUID (for correlation), or empty.
	 *
	 * @return never
	 *
	 * @throws CredentialAccessDeniedException Always.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function deny(string $reason, string $credentialId): never {
		$this->outbound->logger->warning(
			'[CredentialBrokerService] request denied: ' . $reason,
			['credential' => $credentialId]
		);
		throw new CredentialAccessDeniedException(message: 'Request not permitted');
	}//end deny()
}//end class
