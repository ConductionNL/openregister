<?php

/**
 * BrokerCallDispatch — the part of a brokered call that runs after every guard passed.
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

/**
 * Sends one admitted, host-locked call: resolves the value to inject for the credential's
 * kind (stored secret, OAuth2 token set, client-credentials exchange, outside vault),
 * performs the call, retries once on a refused cached token and logs the use.
 * {@see CredentialBrokerService::request()} builds it only after guards 1 to 4 passed,
 * so a caller who is not admitted never reaches a vault or a token endpoint.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) OutsideCustody::isOutside, a pure read of the custody field.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class BrokerCallDispatch {

	/**
	 * The credential kind whose stored secret is sent as it is.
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
	 * The credential kind whose client secret is exchanged for an access token before a call.
	 *
	 * @var string
	 */
	private const KIND_CLIENT_CREDENTIALS = 'client-credentials';

	/**
	 * Constructor.
	 *
	 * @param CredentialSecretReader $secrets    Reads the stored secret and fields.
	 * @param CredentialPrincipals   $principals The session lookup for the use log.
	 * @param CredentialOutbound     $outbound   The HTTP client, OAuth2 token sources and logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialSecretReader $secrets,
		private readonly CredentialPrincipals $principals,
		private readonly CredentialOutbound $outbound,
	) {
	}//end __construct()

	/**
	 * Inject the credential's value and make the call, once every guard has passed.
	 *
	 * @param BrokerCallRun $run The admitted call, with its resolved, host-locked URL.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The upstream status, headers, and body.
	 *
	 * @throws CredentialUpstreamException When a refresh or the outbound call fails.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function dispatchCall(BrokerCallRun $run): array {
		// All guards passed — resolve the value to inject. For the pre-existing
		// `secret` kind that is the stored secret verbatim; for `oauth2-token-set`
		// it is the access token in force after any refresh the margin required.
		// The dispatch is deliberately BELOW every guard, so a caller who is not
		// admitted never causes a token endpoint to be contacted.
		$secret = $this->callSecret(run: $run);

		$started = hrtime(true);
		$result  = $this->sendWith(run: $run, secret: $secret);

		// A cached exchanged token the provider refuses (revoked early, keys rolled) is
		// replaced once by a fresh exchange; a fresh token's 401 goes back as it is.
		if ((int)$result['status'] === 401 && $run->tokenFromCache === true) {
			$run->freshToken = true;
			$secret = $this->callSecret(run: $run);
			$result = $this->sendWith(run: $run, secret: $secret);
		}

		$this->recordUse(run: $run, outcome: ['status' => (int)$result['status'], 'durationMs' => (int)((hrtime(true) - $started) / 1000000)]);

		return $result;
	}//end dispatchCall()

	/**
	 * Inject a value into the caller's headers and make the call.
	 *
	 * @param BrokerCallRun $run    The admitted call, with its resolved, host-locked URL.
	 * @param string        $secret The value to inject (never logged).
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The upstream answer.
	 *
	 * @throws CredentialUpstreamException When the outbound call fails at the transport level.
	 */
	private function sendWith(BrokerCallRun $run, #[\SensitiveParameter] string $secret): array {
		$http = new BrokerHttpCall(clientService: $this->outbound->clientService, logger: $this->outbound->logger);
		return $http->performCall(run: $run, secret: $secret);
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
	 * @param BrokerCallRun                       $run     The call.
	 * @param array{status: int, durationMs: int} $outcome The upstream status and how long the outbound call took.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-every-brokered-call-is-recorded
	 */
	private function recordUse(BrokerCallRun $run, array $outcome): void {
		$this->outbound->logger->info('[CredentialBrokerService] brokered call', $this->useEntry(run: $run, outcome: $outcome));
	}//end recordUse()

	/**
	 * The context of the log entry for one brokered call.
	 *
	 * @param BrokerCallRun                       $run     The call.
	 * @param array{status: int, durationMs: int} $outcome The upstream status and how long the outbound call took.
	 *
	 * @return array<string, int|string> The credential, app, acting user, provider, method, path, status and duration.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-every-brokered-call-is-recorded
	 */
	private function useEntry(BrokerCallRun $run, array $outcome): array {
		return [
			'credential' => $run->credentialId,
			'app' => $run->appId,
			'actingUser' => ($this->principals->userSession->getUser()?->getUID() ?? $run->actingUserId ?? 'system'),
			'provider' => (string)($run->provider['identifier'] ?? ''),
			'method' => $run->method,
			'path' => $run->matchPath,
			'status' => $outcome['status'],
			'durationMs' => $outcome['durationMs'],
		];
	}//end useEntry()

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
		if ($run->kind === self::KIND_CLIENT_CREDENTIALS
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
		$exchange  = $this->outbound->tokens->oauth2->clientCredentials;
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
		if ($this->outbound->tokens->oauth2->clientCredentials === null || is_array($block) === false) {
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
		$secret = $this->secrets->secretOf(credentialId: $run->credentialId, data: $run->data);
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
		if ($clientId === '') {
			$clientId = $this->secrets->storedLogin(credentialId: $run->credentialId, data: $run->data);
		}

		if ($clientId === '') {
			$this->deny(reason: 'client-credentials credential names no client id', credentialId: $run->credentialId);
		}

		return $clientId;
	}//end clientIdOf()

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

		if ($run->kind !== self::KIND_OAUTH2_SET) {
			return $this->storedInjectionSecret(run: $run);
		}

		return (new OAuth2TokenSetAccess(tokens: $this->outbound->tokens, logger: $this->outbound->logger))->accessToken(run: $run);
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
		if ($run->kind !== self::KIND_SECRET) {
			$this->deny(reason: 'only a secret-kind credential can be held in an outside vault', credentialId: $run->credentialId);
		}

		return $this->secrets->outsideSecret(data: $run->data, credentialId: $run->credentialId);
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
		$secret = $this->secrets->secretOf(credentialId: $run->credentialId, data: $run->data);
		if ($secret === null) {
			$this->deny(reason: 'no secret stored for credential', credentialId: $run->credentialId);
		}

		return (string)$secret;
	}//end storedInjectionSecret()

	/**
	 * Log the real reason server-side (secret-free) and fail closed with a static message.
	 *
	 * @param string $reason       The server-side reason.
	 * @param string $credentialId The credential the call was about.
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
