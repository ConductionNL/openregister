<?php

/**
 * CredentialOauth2Controller — the authorise, callback and mint dance.
 *
 * ONE CONTROLLER PLAYS BOTH ROLES. `callback()` reads the receiving callback out of
 * the state and compares it to this instance's own: the same means receive, a
 * different one means relay. There is no mode flag and no deployment switch, so a
 * Conduction-hosted relay is an ordinary OpenRegister install whose administrator
 * populated the allow-list, and the relay path is exercised by the same tests every
 * tenant's code runs.
 *
 * The two roles check DIFFERENT things, and the split is deliberate rather than a
 * gap. The relay cannot verify a signature it does not hold the key for, so it
 * checks only that the destination is on its administrator-managed allow-list and
 * forwards; it exchanges nothing and mints nothing. The receiving instance verifies
 * the HMAC with its own key, checks the expiry, consumes the nonce, and looks up the
 * PKCE verifier it stored at start. So a code can only ever be exchanged by the
 * instance that began the flow, whether the relay is honest, compromised or absent.
 *
 * THROTTLING FOLLOWS ADR-082'S TWO-HALVES RULE. The attribute alone does nothing:
 * `sleepDelayOrThrowOnMax()` runs on the way in, but the delay only grows if
 * somebody registers the failed attempts. Every rejection branch below therefore
 * calls `registerAttempt()`. The ADR's own finding was that openregister had 23
 * public endpoints and zero brute-force machinery; adding one whose only credential
 * is a signed opaque string without registering its failures would repeat that.
 *
 * Failures are UNIFORM. The callback never says which check failed and never
 * forwards the provider's own error text, because either would be an oracle for
 * forging a state.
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
 *
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\CredentialOauth2ControllerServices;
use OCA\OpenRegister\Controller\Support\OAuth2StartRequest;
use OCA\OpenRegister\Controller\Support\OAuth2StartRun;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\OAuth2ClientNotConfiguredException;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectionRecord;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectionRepositoryInterface;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectServiceInterface;
use OCA\OpenRegister\Service\Credential\OAuth2EndpointsInterface;
use OCA\OpenRegister\Service\Credential\OAuth2InstanceClientInterface;
use OCA\OpenRegister\Service\Credential\OAuth2InstanceHostInterface;
use OCA\OpenRegister\Service\Credential\OAuth2RegistrationFailedException;
use OCA\OpenRegister\Service\Credential\OAuth2RelayGuardInterface;
use OCA\OpenRegister\Service\Credential\OAuth2StateServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Service\Credential\OAuth2ClientRegistration;
use OCA\OpenRegister\Service\Credential\OAuth2CodeGrant;
use OCA\OpenRegister\Service\Credential\OAuth2Revocation;
use OCA\OpenRegister\Service\Credential\TokenSetAddress;

/**
 * Connects, reconnects and disconnects a tenant's OAuth2 accounts.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A connect endpoint is by nature the
 * seam between the connect service, the flow state, the relay guard, the throttler
 * and this instance's own endpoints, plus the response types it returns. The storage
 * and authorization questions moved out into {@see OAuth2ConnectionRepository} and
 * the URL ones into {@see OAuth2Endpoints}; what remains is what a connect genuinely
 * touches.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The class is one request shape
 * with a long list of ways to refuse it, and every refusal is a separate branch on
 * purpose: a callback that answered fewer questions would be answering some of them
 * by accident.
 */
class CredentialOauth2Controller extends Controller {

	/**
	 * Reopens the user settings dialog, where Connected accounts lives, on the
	 * page the person comes back to. OpenRegister has no form in Nextcloud's
	 * personal settings any more (11 Oct 2026).
	 *
	 * @var string
	 */
	private const USER_SETTINGS_HASH = '#user-settings';

	/**
	 * The brute-force action every failed callback is registered under.
	 *
	 * @var string
	 */
	public const THROTTLE_ACTION = 'openregisterOauth2Callback';

	/**
	 * Builds authorization URLs and redeems codes.
	 *
	 * @var OAuth2ConnectServiceInterface
	 */
	private readonly OAuth2ConnectServiceInterface $connect;

	/**
	 * Issues and redeems the signed state.
	 *
	 * @var OAuth2StateServiceInterface
	 */
	private readonly OAuth2StateServiceInterface $states;

	/**
	 * Decides where a relay may forward.
	 *
	 * @var OAuth2RelayGuardInterface
	 */
	private readonly OAuth2RelayGuardInterface $relay;

	/**
	 * Loads, gates and disables a stored connection.
	 *
	 * @var OAuth2ConnectionRepositoryInterface
	 */
	private readonly OAuth2ConnectionRepositoryInterface $connections;

	/**
	 * This instance's own callback, metadata and return URLs.
	 *
	 * @var OAuth2EndpointsInterface
	 */
	private readonly OAuth2EndpointsInterface $endpoints;

	/**
	 * The current session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Registers failed callback attempts (ADR-082).
	 *
	 * @var IThrottler
	 */
	private readonly IThrottler $throttler;

	/**
	 * Secret-free diagnostics.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Validates the per-account host a start supplies.
	 *
	 * @var OAuth2InstanceHostInterface
	 */
	private readonly OAuth2InstanceHostInterface $instanceHost;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The current request.
	 * @param CredentialOauth2ControllerServices $services The credential oauth2 controller services.
	 * @param OAuth2InstanceHostInterface $instanceHost The per-account host check, a guard kept as its own parameter.
	 *
	 * @return void
	 *
	 * and `$request` — are the framework's and cannot be removed from a Nextcloud
	 * controller. The remaining eight are each a distinct role, and the list is
	 * already the result of splitting two of them out: the storage and authorization
	 * questions went to {@see OAuth2ConnectionRepository} and the URL ones to
	 * {@see OAuth2Endpoints}. Bundling any two of what is left — the connect service,
	 * the flow state and the relay guard in particular — would join things the design
	 * deliberately keeps apart, because the relay's ignorance of the state's signature
	 * is the security property, not an accident of layering.
	 */
	public function __construct(
		IRequest $request,
		CredentialOauth2ControllerServices $services,
		OAuth2InstanceHostInterface $instanceHost,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->connect = $services->domain->connect;
		$this->states = $services->domain->states;
		$this->relay = $services->domain->relay;
		$this->connections = $services->mappers->connections;
		$this->endpoints = $services->domain->endpoints;
		$this->userSession = $services->platform->userSession;
		$this->throttler = $services->platform->throttler;
		$this->logger = $services->platform->logger;
		$this->instanceHost = $instanceHost;
	}//end __construct()

	/**
	 * POST /api/credentials/oauth2/start — begin connecting an account.
	 *
	 * A refusal answers with the status of its cause, and only a genuine fault
	 * with a 500: 400 for a request that names no usable provider or host, 403
	 * for a guard that refuses the caller, 409 when the provider has no OAuth2
	 * client configured on this server, and 502 when a per-instance provider's
	 * server will not register a client. A client credential this start minted,
	 * and the pending state it stored, are removed again when a later step fails.
	 *
	 * @return JSONResponse `{authorizationUrl, expiresIn}`, or a static error.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
	 */
	#[NoAdminRequired]
	public function start(): JSONResponse {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$start = $this->startRequest(uid: $uid);
		$prepared = $this->startClaims(start: $start);
		if ($prepared instanceof JSONResponse) {
			return $prepared;
		}

		return $this->authorise(start: $start, prepared: $prepared);
	}//end start()

	/**
	 * Who starts, with the provider and scope the request names.
	 *
	 * @param string $uid The signed-in caller.
	 *
	 * @return OAuth2StartRequest The start request.
	 */
	private function startRequest(string $uid): OAuth2StartRequest {
		return new OAuth2StartRequest(
			uid: $uid,
			providerId: (string)$this->request->getParam('provider', ''),
			scope: (string)$this->request->getParam('scope', 'personal')
		);
	}//end startRequest()

	/**
	 * Resolve the provider, the gated organisation and the host, and assemble the claims.
	 *
	 * The request and the caller: a refusal here is theirs, so 400 or 403.
	 *
	 * @param OAuth2StartRequest $start Who starts, with which provider and scope.
	 *
	 * @return array{provider: array<string, mixed>, claims: array<string, mixed>}|JSONResponse
	 *         The provider entry and the claims, or the 403 / 400 / 500.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
	 */
	private function startClaims(OAuth2StartRequest $start): array|JSONResponse {
		try {
			return $this->providerAndClaims(start: $start);
		} catch (CredentialAccessDeniedException $denied) {
			return $this->startDenied(start: $start, denied: $denied);
		} catch (InvalidArgumentException $invalid) {
			return new JSONResponse(['message' => 'Invalid connection request'], Http::STATUS_BAD_REQUEST);
		} catch (Throwable $failure) {
			return $this->startFailed(failure: $failure);
		}//end try
	}//end startClaims()

	/**
	 * The provider entry and the claims a start's state carries.
	 *
	 * @param OAuth2StartRequest $start Who starts, with which provider and scope.
	 *
	 * @return array{provider: array<string, mixed>, claims: array<string, mixed>} The provider entry and the claims.
	 *
	 * @throws CredentialAccessDeniedException When a guard refuses the caller.
	 * @throws InvalidArgumentException        When the request names no usable provider or host.
	 */
	private function providerAndClaims(OAuth2StartRequest $start): array {
		$provider = $this->connect->oauth2Provider(providerId: $start->providerId);
		$organisation = $this->connections->gatedOrganisation(uid: $start->uid, requestedScope: $start->scope);
		$host = $this->requestedHost(provider: $provider);
		// Who, which provider, which scope, organisation and host come
		// first; the claims the request names follow them.
		$claims = ['u' => $start->uid, 'p' => $start->providerId, 's' => $start->scope, 'o' => $organisation, 'h' => $host];

		return ['provider' => $provider, 'claims' => $claims + $this->buildClaims(start: $start, provider: $provider)];
	}//end providerAndClaims()

	/**
	 * Log a refused start and answer 403.
	 *
	 * A warning, so it reaches a default install's log: this is where an admin
	 * looks when a person cannot connect a shared account. The reason is static.
	 *
	 * @param OAuth2StartRequest              $start  Who started, with which provider.
	 * @param CredentialAccessDeniedException $denied The guard's refusal.
	 *
	 * @return JSONResponse The 403.
	 */
	private function startDenied(OAuth2StartRequest $start, CredentialAccessDeniedException $denied): JSONResponse {
		$this->logger->warning(
			'[CredentialOauth2Controller] refused a connection start: ' . $denied->getMessage(),
			['uid' => $start->uid, 'provider' => $start->providerId]
		);

		return new JSONResponse(['message' => 'Connection not permitted'], Http::STATUS_FORBIDDEN);
	}//end startDenied()

	/**
	 * Ensure the provider client, store the state and build the authorization URL.
	 *
	 * @param OAuth2StartRequest                                                  $start    Who starts, in which scope.
	 * @param array{provider: array<string, mixed>, claims: array<string, mixed>} $prepared The provider entry and the claims.
	 *
	 * @return JSONResponse `{authorizationUrl, expiresIn}`, or the 409 / 502 / 500.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
	 */
	private function authorise(OAuth2StartRequest $start, array $prepared): JSONResponse {
		$run = new OAuth2StartRun(start: $start, prepared: $prepared);

		// This server's own setup and the provider's: nothing here is the caller's
		// fault, so anything but the two named states is a 500.
		try {
			$url = $this->authorizationUrlFor(run: $run);
		} catch (OAuth2ClientNotConfiguredException $notConfigured) {
			$this->abandonStart(run: $run);

			return new JSONResponse(['message' => 'This provider is not configured on this server'], Http::STATUS_CONFLICT);
		} catch (OAuth2RegistrationFailedException $upstream) {
			return $this->registrationRefused(upstream: $upstream);
		} catch (Throwable $failure) {
			$this->abandonStart(run: $run);

			return $this->startFailed(failure: $failure);
		}

		return new JSONResponse(['authorizationUrl' => $url, 'expiresIn' => OAuth2StateServiceInterface::STATE_TTL_SECONDS]);
	}//end authorise()

	/**
	 * Log that a per-instance provider's server would not register a client, and answer 502.
	 *
	 * @param OAuth2RegistrationFailedException $upstream The provider server's refusal.
	 *
	 * @return JSONResponse The 502.
	 */
	private function registrationRefused(OAuth2RegistrationFailedException $upstream): JSONResponse {
		$this->logger->warning('[CredentialOauth2Controller] the provider server did not register a client: ' . $upstream->getMessage());

		return new JSONResponse(['message' => 'The provider server did not accept the connection'], Http::STATUS_BAD_GATEWAY);
	}//end registrationRefused()

	/**
	 * Ensure the provider client, store the state and build the authorization URL.
	 *
	 * @param OAuth2StartRun $run The start; records the minted client and the stored nonce.
	 *
	 * @return string The authorization URL.
	 */
	private function authorizationUrlFor(OAuth2StartRun $run): string {
		$this->mintInstanceClient(run: $run);

		$issued = $this->states->issue(claims: $run->claims);
		$run->nonce = $issued['nonce'];

		return $this->connect->authorizationUrl(
			provider: $run->provider,
			claims: $run->claims,
			request: $this->connect->authorizationRequest(redirectUri: $this->endpoints->callbackUrl(), issued: $issued)
		);
	}//end authorizationUrlFor()

	/**
	 * Create the per-instance client a provider needs, before the URL that names it is built.
	 *
	 * A per-instance provider has no application to bring, so one is created at
	 * the account's own server HERE, before the URL that names its client id is
	 * built. The client secret it issues goes straight to the broker as its own
	 * credential; only the non-secret client id travels on in the claims.
	 *
	 * @param OAuth2StartRun $run The start; its claims gain the client id, its minted id is recorded.
	 *
	 * @return void
	 */
	private function mintInstanceClient(OAuth2StartRun $run): void {
		$claims = $this->connect->ensureInstanceClient(
			registration: new OAuth2ClientRegistration(provider: $run->provider, claims: $run->claims, redirectUri: $this->endpoints->callbackUrl())
		);
		$run->minted = (string)($claims[OAuth2InstanceClientInterface::MINTED_KEY] ?? '');
		unset($claims[OAuth2InstanceClientInterface::MINTED_KEY]);
		$run->claims = $claims;
	}//end mintInstanceClient()

	/**
	 * Undo what a failed start set up: the stored state and the minted client.
	 *
	 * @param OAuth2StartRun $run The failed start.
	 *
	 * @return void
	 */
	private function abandonStart(OAuth2StartRun $run): void {
		$this->withdrawState(nonce: $run->nonce);
		$this->discardMintedClient(credentialId: $run->minted, scope: $run->start->scope);
	}//end abandonStart()

	/**
	 * Answer a genuine fault: log it and return a static 500.
	 *
	 * The class and message only, never the exception itself. Nextcloud writes an
	 * exception's trace with its arguments, and a failed per-instance mint has the
	 * freshly issued client secret among them.
	 *
	 * @param Throwable $failure The fault.
	 *
	 * @return JSONResponse The static 500.
	 */
	private function startFailed(Throwable $failure): JSONResponse {
		$this->logger->error(
			'[CredentialOauth2Controller] could not start a connection: ' . $failure::class . ': ' . $failure->getMessage()
		);

		return new JSONResponse(['message' => 'Unable to start the connection'], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end startFailed()

	/**
	 * Remove the pending state a failed start stored, so it does not linger.
	 *
	 * Only the callback's consume() deletes a pending record otherwise, and a start
	 * that failed hands out no state for a callback to bring back. Best effort, as
	 * for the minted client: a cleanup fault is logged by class and not raised.
	 *
	 * @param string $nonce The nonce of the issued state, or an empty string when none was issued.
	 *
	 * @return void
	 */
	private function withdrawState(string $nonce): void {
		if ($nonce === '') {
			return;
		}

		try {
			$this->states->withdraw(nonce: $nonce);
		} catch (Throwable $failure) {
			$this->logger->warning(
				'[CredentialOauth2Controller] could not remove the pending state of a failed start: ' . $failure::class
			);
		}
	}//end withdrawState()

	/**
	 * Remove the client credential a failed start minted, so it does not linger.
	 *
	 * Best effort: the start has already failed, so a cleanup fault is logged by
	 * class and not raised over it.
	 *
	 * @param string $credentialId The minted client credential, or an empty string when none was.
	 * @param string $scope The scope it was minted in.
	 *
	 * @return void
	 */
	private function discardMintedClient(string $credentialId, string $scope): void {
		if ($credentialId === '') {
			return;
		}

		try {
			$this->connections->discard(credentialId: $credentialId, scope: $scope);
		} catch (Throwable $failure) {
			$this->logger->warning(
				'[CredentialOauth2Controller] could not remove the client credential a failed start minted: ' . $failure::class,
				['credentialId' => $credentialId]
			);
		}
	}//end discardMintedClient()

	/**
	 * GET /oauth2/callback — receive a provider's redirect, or relay it onward.
	 *
	 * @return RedirectResponse|JSONResponse A redirect to the return URL or the relay target, or a static error.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-the-callback-exchanges-the-code-and-mints-a-token-set-credential
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-relay-forwards-a-code-and-never-exchanges-it
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 30, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function callback(): RedirectResponse | JSONResponse {
		$state = (string)$this->request->getParam('state', '');
		$code = (string)$this->request->getParam('code', '');

		$shape = $this->states->parseUnverified(state: $state);
		if ($shape === null || $code === '') {
			return $this->refuse();
		}

		$destination = $this->foreignCallback(shape: $shape);
		if ($destination !== '') {
			return $this->forward(destination: $destination, query: ['code' => $code, 'state' => $state]);
		}

		return $this->redeem(state: $state, code: $code);
	}//end callback()

	/**
	 * Consume this instance's own state and complete the connection with the code.
	 *
	 * @param string $state The signed state from the callback.
	 * @param string $code  The authorization code.
	 *
	 * @return RedirectResponse|JSONResponse The redirect to the return URL, or a refusal.
	 */
	private function redeem(string $state, string $code): RedirectResponse | JSONResponse {
		$redeemed = $this->states->consume(state: $state);
		if ($redeemed === null) {
			return $this->refuse();
		}

		return $this->completeConnection(redeemed: $redeemed, code: $code);
	}//end redeem()

	/**
	 * The callback a state names when it is another instance's, or an empty string.
	 *
	 * @param array<string, mixed> $shape The state's unverified claims.
	 *
	 * @return string The foreign callback URL to relay to, or '' when the code is this server's.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-relay-forwards-a-code-and-never-exchanges-it
	 */
	private function foreignCallback(array $shape): string {
		$destination = (string)($shape['cb'] ?? '');
		if ($destination !== '' && rtrim($destination, '/') !== rtrim($this->endpoints->callbackUrl(), '/')) {
			return $destination;
		}

		return '';
	}//end foreignCallback()

	/**
	 * Exchange the code for the redeemed state and send the browser back.
	 *
	 * @param array{claims: array<string, mixed>, verifier: string} $redeemed The consumed state.
	 * @param string                                               $code     The authorization code.
	 *
	 * @return RedirectResponse To the return URL, marked ok or failed.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-the-callback-exchanges-the-code-and-mints-a-token-set-credential
	 */
	private function completeConnection(array $redeemed, string $code): RedirectResponse {
		$returnUrl = $this->endpoints->safeReturnUrl(candidate: (string)($redeemed['claims']['r'] ?? ''));

		try {
			$this->connect->complete(
				claims: $redeemed['claims'],
				grant: new OAuth2CodeGrant(code: $code, verifier: $redeemed['verifier'], redirectUri: $this->endpoints->callbackUrl())
			);
		} catch (Throwable $failure) {
			// Nothing was written: complete() mints only once the token response is
			// in hand. Report failure without echoing the provider's own words.
			$this->logger->warning('[CredentialOauth2Controller] connect failed: ' . $failure->getMessage());

			return new RedirectResponse($returnUrl . '?connected=failed' . self::USER_SETTINGS_HASH);
		}

		return new RedirectResponse($returnUrl . '?connected=ok' . self::USER_SETTINGS_HASH);
	}//end completeConnection()

	/**
	 * DELETE /api/credentials/oauth2/{id} — revoke upstream and disable locally.
	 *
	 * @param string $id The credential UUID.
	 *
	 * @return JSONResponse The disabled credential's status, or a static error.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-disconnecting-revokes-upstream-where-it-can-and-disables-locally
	 */
	#[NoAdminRequired]
	public function disconnect(string $id): JSONResponse {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$entity = $this->connections->findManageable(credentialId: $id, uid: $uid);
		// Written by the uuid of the row the guard found, not by the identifier as
		// sent; a row without a uuid is refused like one the caller may not manage.
		$uuid = (string) ($entity?->getUuid() ?? '');
		if ($uuid === '') {
			return new JSONResponse(['message' => 'Request not permitted'], Http::STATUS_FORBIDDEN);
		}

		$data = $entity->jsonSerialize();
		unset($data['@self']);

		return $this->disconnected(connection: new OAuth2ConnectionRecord(credentialId: $uuid, data: $data));
	}//end disconnect()

	/**
	 * Revoke the connection at the provider, then disable it here whatever the provider said.
	 *
	 * @param OAuth2ConnectionRecord $connection The guarded row, by its uuid
	 *
	 * @return JSONResponse Disabled, with whether the provider revoked it; or a 500 when disabling failed
	 */
	private function disconnected(OAuth2ConnectionRecord $connection): JSONResponse {
		$lastError = $this->upstreamRevocationError(connection: $connection);

		try {
			$this->connections->disable(connection: $connection, lastError: $lastError);
		} catch (Throwable $failure) {
			return new JSONResponse(['message' => 'Unable to disconnect'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(['status' => 'disabled', 'revoked' => ($lastError === '')]);
	}//end disconnected()

	/**
	 * Revoke the connection's tokens at the provider.
	 *
	 * An unreachable or unknown provider must not keep a tenant connected: its
	 * failure is reported as `revoke_failed` and the local disable still happens.
	 *
	 * @param OAuth2ConnectionRecord $connection The guarded row, by its uuid
	 *
	 * @return string The provider's last error, empty when it revoked
	 */
	private function upstreamRevocationError(OAuth2ConnectionRecord $connection): string {
		$data = $connection->data;

		try {
			return $this->connect->revokeUpstream(
				revocation: new OAuth2Revocation(
					provider: $this->connect->oauth2Provider(providerId: (string)($data['provider'] ?? '')),
					credential: $data,
					address: new TokenSetAddress(credentialId: $connection->credentialId, scope: (string)($data['scope'] ?? 'personal'))
				)
			);
		} catch (Throwable $failure) {
			return 'revoke_failed';
		}
	}//end upstreamRevocationError()

	/**
	 * GET /oauth2/client-metadata.json — this instance's own AT Protocol client metadata.
	 *
	 * AT Protocol has no client registry: a client IS the JSON document it publishes,
	 * and its client identifier is that document's own URL. So the tenant's own
	 * Nextcloud is its own OAuth client and needs no relay at all.
	 *
	 * @return JSONResponse The client metadata document.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-bluesky-is-its-own-client-and-mastodon-registers-per-instance
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function clientMetadata(): JSONResponse {
		return new JSONResponse($this->clientMetadataDocument(metadataUrl: $this->endpoints->clientMetadataUrl()));
	}//end clientMetadata()

	/**
	 * The AT Protocol client metadata document, identified by its own URL.
	 *
	 * @param string $metadataUrl The document's URL, which is also its client id.
	 *
	 * @return array<string, mixed> The document.
	 */
	private function clientMetadataDocument(string $metadataUrl): array {
		return [
			'client_id' => $metadataUrl,
			'client_name' => 'Nextcloud OpenRegister',
			'client_uri' => $this->endpoints->instanceUrl(),
			'redirect_uris' => [$this->endpoints->callbackUrl()],
			'grant_types' => ['authorization_code', 'refresh_token'],
			'response_types' => ['code'],
			'scope' => 'atproto transition:generic',
			'token_endpoint_auth_method' => 'none',
			'application_type' => 'web',
			'dpop_bound_access_tokens' => true,
		];
	}//end clientMetadataDocument()

	/**
	 * Relay a code onward, without exchanging it.
	 *
	 * @param string                              $destination The receiving instance's callback, from the state.
	 * @param array{code: string, state: string} $query       The authorization code and the state, forwarded unchanged.
	 *
	 * @return RedirectResponse|JSONResponse The forward, or a refusal.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-relay-forwards-a-code-and-never-exchanges-it
	 */
	private function forward(string $destination, array $query): RedirectResponse | JSONResponse {
		if ($this->relay->permits(callbackUrl: $destination) === false) {
			return $this->refuse();
		}

		return new RedirectResponse(
			$destination . '?' . http_build_query($query)
		);
	}//end forward()

	/**
	 * Refuse a callback uniformly, registering the attempt.
	 *
	 * @return JSONResponse The static refusal.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-the-callback-exchanges-the-code-and-mints-a-token-set-credential
	 */
	private function refuse(): JSONResponse {
		try {
			$this->throttler->registerAttempt(
				action: self::THROTTLE_ACTION,
				ip: $this->request->getRemoteAddress()
			);
		} catch (Throwable $throttlerFailure) {
			$this->logger->warning('[CredentialOauth2Controller] registerAttempt failed: ' . $throttlerFailure->getMessage());
		}

		// Uniform, and deliberately silent about which check failed.
		return new JSONResponse(['message' => 'Bad Request'], Http::STATUS_BAD_REQUEST);
	}//end refuse()

	/**
	 * Assemble the claims a state carries that the request names: scopes, apps,
	 * name, client, re-authorised credential and the return and callback URLs.
	 * The caller puts the user, provider, scope, organisation and host first.
	 *
	 * @param OAuth2StartRequest   $start    The initiating user and the provider identifier.
	 * @param array<string, mixed> $provider The catalogue provider entry.
	 *
	 * @return array<string, mixed> The request-named claims.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
	 */
	private function buildClaims(OAuth2StartRequest $start, array $provider): array {
		$clientRef = trim((string)$this->request->getParam('credentialRef', ''));
		$clientId = trim((string)$this->request->getParam('clientId', ''));
		$reauthorise = $this->reauthorisedCredential(uid: $start->uid);

		return [
			'sc' => $this->requestedScopes(provider: $provider),
			'a' => $this->requestedAllowedApps(),
			'nm' => trim((string)$this->request->getParam('name', $start->providerId)),
			'cl' => $clientId,
			'cr' => $clientRef,
			'cid' => $reauthorise,
			'r' => $this->endpoints->safeReturnUrl(candidate: (string)$this->request->getParam('returnUrl', '')),
			'cb' => $this->endpoints->callbackUrl(),
		];
	}//end buildClaims()

	/**
	 * The credential a start re-authorises, or an empty string; refused when the caller cannot manage it.
	 *
	 * @param string $uid The initiating user.
	 *
	 * @return string The credential id, or ''.
	 *
	 * @throws CredentialAccessDeniedException When the named credential is not manageable by the caller.
	 */
	private function reauthorisedCredential(string $uid): string {
		$reauthorise = trim((string)$this->request->getParam('credentialId', ''));
		if ($reauthorise !== '' && $this->connections->findManageable(credentialId: $reauthorise, uid: $uid) === null) {
			throw new CredentialAccessDeniedException(message: 'the credential named for re-authorisation is not manageable by this caller');
		}

		return $reauthorise;
	}//end reauthorisedCredential()

	/**
	 * The scopes a start requests, else the provider's default scopes, as strings.
	 *
	 * @param array<string, mixed> $provider The catalogue provider entry.
	 *
	 * @return list<string> The scopes.
	 */
	private function requestedScopes(array $provider): array {
		$scopes = $this->request->getParam('scopes');
		if (is_array($scopes) === false || $scopes === []) {
			$scopes = ($provider['oauth2']['defaultScopes'] ?? []);
		}

		return array_values(array_map('strval', $scopes));
	}//end requestedScopes()

	/**
	 * The per-account host a start supplied, validated, or null when the provider has none.
	 *
	 * @param array<string, mixed> $provider The catalogue provider entry.
	 *
	 * @return string|null The normalised origin, or null.
	 *
	 * @throws InvalidArgumentException When the provider needs a host and none was supplied or it is unsafe.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-per-account-host-is-pinned-at-mint-and-immutable-afterwards
	 */
	private function requestedHost(array $provider): ?string {
		if (trim((string)($provider['baseUrlFrom'] ?? '')) === '') {
			return null;
		}

		return $this->instanceHost->origin(candidate: (string)$this->request->getParam('instanceBaseUrl', ''));
	}//end requestedHost()

	/**
	 * The app ids a start asked to grant the new connection to.
	 *
	 * @return array<int, string> The app ids.
	 *
	 * @spec exclude private request accessor with no behaviour of its own
	 */
	private function requestedAllowedApps(): array {
		$apps = $this->request->getParam('allowedApps', []);
		if (is_array($apps) === false) {
			return [];
		}

		$normalised = [];
		foreach ($apps as $app) {
			$candidate = trim((string)$app);
			if ($candidate !== '' && preg_match('/^[a-z0-9_-]+$/', $candidate) === 1) {
				$normalised[] = $candidate;
			}
		}

		return $normalised;
	}//end requestedAllowedApps()

}//end class
