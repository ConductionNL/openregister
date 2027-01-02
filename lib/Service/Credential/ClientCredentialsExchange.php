<?php

/**
 * ClientCredentialsExchange — trades a client id and secret for a short-lived access token.
 *
 * The broker's `injectAuth()` puts ONE value into ONE header. An OAuth2
 * `client_credentials` provider (BRP / Haal Centraal behind a gateway, most
 * machine-to-machine APIs) needs a round trip first: POST the client id and
 * secret to the token endpoint, take the `access_token` it answers with, and use
 * that on the real call (openregister#2720). This class is that round trip, and
 * nothing else: the broker still runs every guard before it is reached, still
 * injects the token through the provider's own `authScheme`, and still makes the
 * call itself.
 *
 * The token is kept in the server's local memory cache until shortly before it
 * expires, so a burst of calls costs one exchange. The cache key carries a hash of
 * the client secret, so rotating the secret starts a new token at once. A token
 * endpoint that answers without `expires_in` is not cached at all. No log line or
 * exception quotes the secret, the token or the endpoint's answer body.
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

use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\ICache;
use OCP\ICacheFactory;
use Throwable;

/**
 * Performs the client_credentials grant for a catalogue provider and caches the token.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-client-credentials-provider-exchanges-its-secret-for-a-token-before-the-call
 */
class ClientCredentialsExchange {
	/**
	 * The only grant this exchange performs.
	 *
	 * @var string
	 */
	public const GRANT = 'client_credentials';

	/**
	 * Seconds before the token's expiry at which a cached token is no longer used.
	 *
	 * @var integer
	 */
	public const EXPIRY_MARGIN = 60;

	/**
	 * Memory-cache prefix.
	 *
	 * @var string
	 */
	private const CACHE_PREFIX = 'openregister-client-credentials';

	/**
	 * The local memory cache, or null when the server has none.
	 *
	 * @var ICache|null
	 */
	private readonly ?ICache $cache;

	/**
	 * Constructor.
	 *
	 * @param IClientService $clientService NC HTTP client factory for the token request.
	 * @param ICacheFactory  $cacheFactory  Supplies the local memory cache the token is kept in.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IClientService $clientService,
		ICacheFactory $cacheFactory,
	) {
		$cache = null;
		if ($cacheFactory->isLocalCacheAvailable() === true) {
			$cache = $cacheFactory->createLocal(self::CACHE_PREFIX);
		}

		$this->cache = $cache;
	}//end __construct()

	/**
	 * The access token for a credential: the cached one while it is valid, else a fresh exchange.
	 *
	 * @param array<string, mixed> $exchange     The provider's `tokenExchange` block.
	 * @param string               $credentialId The credential UUID (cache key, messages).
	 * @param string               $clientId     The credential's client id.
	 * @param string               $clientSecret The credential's client secret (never logged).
	 *
	 * @return array{token: string, cached: bool} The access token, and whether it came from the cache.
	 *
	 * @throws CredentialAccessDeniedException When the block is unusable.
	 * @throws CredentialUpstreamException When the token endpoint fails or answers without a token.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-client-credentials-provider-exchanges-its-secret-for-a-token-before-the-call
	 */
	public function accessToken(array $exchange, string $credentialId, string $clientId, #[\SensitiveParameter] string $clientSecret): array {
		$endpoint = $this->tokenEndpoint(exchange: $exchange, credentialId: $credentialId);
		$key      = $this->cacheKey(credentialId: $credentialId, grant: ['endpoint' => $endpoint, 'client' => [$clientId, $clientSecret]]);

		$cached = $this->cache?->get($key);
		if (is_string($cached) === true && $cached !== '') {
			return ['token' => $cached, 'cached' => true];
		}

		$request = $this->grantRequest(exchange: $exchange, client: [$clientId, $clientSecret]);
		$token   = $this->exchanged(target: ['endpoint' => $endpoint, 'key' => $key], request: $request);

		return ['token' => $token, 'cached' => false];
	}//end accessToken()

	/**
	 * A freshly exchanged access token that replaces any cached one, for after the provider refused it.
	 *
	 * @param array<string, mixed> $exchange     The provider's `tokenExchange` block.
	 * @param string               $credentialId The credential UUID (cache key, messages).
	 * @param string               $clientId     The credential's client id.
	 * @param string               $clientSecret The credential's client secret (never logged).
	 *
	 * @return array{token: string, cached: bool} The access token; `cached` is always false.
	 *
	 * @throws CredentialAccessDeniedException When the block is unusable.
	 * @throws CredentialUpstreamException When the token endpoint fails or answers without a token.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-client-credentials-provider-exchanges-its-secret-for-a-token-before-the-call
	 */
	public function freshAccessToken(array $exchange, string $credentialId, string $clientId, #[\SensitiveParameter] string $clientSecret): array {
		$endpoint = $this->tokenEndpoint(exchange: $exchange, credentialId: $credentialId);
		$key      = $this->cacheKey(credentialId: $credentialId, grant: ['endpoint' => $endpoint, 'client' => [$clientId, $clientSecret]]);

		$request = $this->grantRequest(exchange: $exchange, client: [$clientId, $clientSecret]);
		$token   = $this->exchanged(target: ['endpoint' => $endpoint, 'key' => $key], request: $request);

		return ['token' => $token, 'cached' => false];
	}//end freshAccessToken()

	/**
	 * The grant request: the form fields and, for client_secret_basic, the Basic credentials.
	 *
	 * @param array<string, mixed>        $exchange The provider's `tokenExchange` block.
	 * @param array{0: string, 1: string} $client   The client id and the client secret.
	 *
	 * @return array{form: array<string, string>, basic: array{0: string, 1: string}|null} The request parts.
	 */
	private function grantRequest(array $exchange, #[\SensitiveParameter] array $client): array {
		[$clientId, $clientSecret] = $client;

		$basic = null;
		if ($this->usesBasicAuth(exchange: $exchange) === true) {
			$basic = [$clientId, $clientSecret];
		}

		return [
			'form'  => $this->form(exchange: $exchange, client: $client),
			'basic' => $basic,
		];
	}//end grantRequest()

	/**
	 * Post the grant, keep the token until just before it expires, and return it.
	 *
	 * @param array{endpoint: string, key: string}                                       $target  The token endpoint and the cache key.
	 * @param array{form: array<string, string>, basic: array{0: string, 1: string}|null} $request The grant request ({@see grantRequest()}).
	 *
	 * @return string The access token.
	 *
	 * @throws CredentialUpstreamException When the token endpoint fails or answers without a token.
	 */
	private function exchanged(array $target, #[\SensitiveParameter] array $request): string {
		$answer = $this->post(endpoint: $target['endpoint'], request: $request);

		$token = trim((string)($answer['access_token'] ?? ''));
		if ($token === '') {
			throw new CredentialUpstreamException(message: 'token endpoint answered without an access_token');
		}

		$ttl = ((int)($answer['expires_in'] ?? 0) - self::EXPIRY_MARGIN);
		if ($ttl > 0) {
			$this->cache?->set($target['key'], $token, $ttl);
		}

		return $token;
	}//end exchanged()

	/**
	 * The token endpoint: an absolute https URL from the reviewed catalogue, never from a request.
	 *
	 * @param array<string, mixed> $exchange     The provider's `tokenExchange` block.
	 * @param string               $credentialId The credential UUID (for the message).
	 *
	 * @return string The endpoint.
	 *
	 * @throws CredentialAccessDeniedException When the grant is not client_credentials or the endpoint is not https.
	 */
	private function tokenEndpoint(array $exchange, string $credentialId): string {
		$grant = (string)($exchange['grantType'] ?? self::GRANT);
		if ($grant !== self::GRANT) {
			throw new CredentialAccessDeniedException(message: 'unsupported token exchange grant "' . $grant . '" for credential ' . $credentialId);
		}

		$endpoint = trim((string)($exchange['tokenEndpoint'] ?? ''));
		$host     = parse_url($endpoint, PHP_URL_HOST);
		if (str_starts_with(strtolower($endpoint), 'https://') === false || is_string($host) === false || $host === '') {
			throw new CredentialAccessDeniedException(message: 'no https token endpoint in the catalogue for credential ' . $credentialId);
		}

		return $endpoint;
	}//end tokenEndpoint()

	/**
	 * Whether the client authenticates with HTTP Basic (the default, RFC 6749 section 2.3.1).
	 *
	 * @param array<string, mixed> $exchange The provider's `tokenExchange` block.
	 *
	 * @return bool True for client_secret_basic, false for client_secret_post.
	 */
	private function usesBasicAuth(array $exchange): bool {
		return (string)($exchange['clientAuth'] ?? 'client_secret_basic') !== 'client_secret_post';
	}//end usesBasicAuth()

	/**
	 * The form posted to the token endpoint.
	 *
	 * @param array<string, mixed>        $exchange The provider's `tokenExchange` block.
	 * @param array{0: string, 1: string} $client   The client id and the client secret.
	 *
	 * @return array<string, string> The form fields.
	 */
	private function form(array $exchange, #[\SensitiveParameter] array $client): array {
		$form = ['grant_type' => self::GRANT];
		if ($this->usesBasicAuth(exchange: $exchange) === false) {
			$form['client_id']     = $client[0];
			$form['client_secret'] = $client[1];
		}

		foreach (['scope', 'audience', 'resource'] as $field) {
			$value = trim((string)($exchange[$field] ?? ''));
			if ($value !== '') {
				$form[$field] = $value;
			}
		}

		return $form;
	}//end form()

	/**
	 * POST the form and decode the answer; every failure is a secret-free upstream exception.
	 *
	 * @param string                                                                     $endpoint The token endpoint.
	 * @param array{form: array<string, string>, basic: array{0: string, 1: string}|null} $request  The grant request ({@see grantRequest()}).
	 *
	 * @return array<string, mixed> The decoded answer.
	 *
	 * @throws CredentialUpstreamException When the endpoint is unreachable, refuses, or answers something unusable.
	 */
	private function post(string $endpoint, #[\SensitiveParameter] array $request): array {
		$response = $this->send(endpoint: $endpoint, request: $request);
		$decoded  = json_decode((string)$response->getBody(), true);
		$refusal  = $this->refusal(status: $response->getStatusCode(), decoded: $decoded);
		if ($refusal !== null) {
			throw new CredentialUpstreamException(message: $refusal);
		}

		if (is_array($decoded) === false) {
			throw new CredentialUpstreamException(message: 'token endpoint returned a body that is not JSON');
		}

		return $decoded;
	}//end post()

	/**
	 * Send the form to the token endpoint; an unreachable endpoint is a secret-free upstream exception.
	 *
	 * @param string                                                                     $endpoint The token endpoint.
	 * @param array{form: array<string, string>, basic: array{0: string, 1: string}|null} $request  The grant request ({@see grantRequest()}).
	 *
	 * @return IResponse The endpoint's response.
	 *
	 * @throws CredentialUpstreamException When the endpoint is unreachable.
	 */
	private function send(string $endpoint, #[\SensitiveParameter] array $request): IResponse {
		try {
			return $this->clientService->newClient()->post($endpoint, $this->sendOptions(request: $request));
		} catch (Throwable $failure) {
			throw new CredentialUpstreamException(message: 'token endpoint unreachable: ' . $failure::class);
		}
	}//end send()

	/**
	 * The HTTP client options for a grant request: the form body, JSON accepted, a
	 * 20 second timeout, no exception on an error status, and Basic auth when the
	 * request carries it.
	 *
	 * @param array{form: array<string, string>, basic: array{0: string, 1: string}|null} $request The grant request ({@see grantRequest()}).
	 *
	 * @return array<string, mixed> The client options.
	 */
	private function sendOptions(#[\SensitiveParameter] array $request): array {
		$options = [
			'body' => $request['form'],
			'headers' => ['Accept' => 'application/json'],
			'timeout' => 20,
			'http_errors' => false,
		];
		if ($request['basic'] !== null) {
			$options['auth'] = $request['basic'];
		}

		return $options;
	}//end sendOptions()

	/**
	 * Why the endpoint refused the exchange, or null when it did not.
	 *
	 * @param int   $status  The HTTP status.
	 * @param mixed $decoded The decoded body.
	 *
	 * @return string|null The secret-free reason, or null for an accepted exchange.
	 */
	private function refusal(int $status, mixed $decoded): ?string {
		$error = self::errorCode(decoded: $decoded);
		if ($error === '' && intdiv($status, 100) === 2) {
			return null;
		}

		return 'token endpoint refused the exchange (HTTP ' . $status . self::errorSuffix(error: $error) . ')';
	}//end refusal()

	/**
	 * The `error` code of a decoded token response, reduced to lower-case letters and underscores.
	 *
	 * Only the OAuth error code is kept, never a description: the reason must stay free of secrets.
	 *
	 * @param mixed $decoded The decoded body.
	 *
	 * @return string The code, or an empty string when the body carries none.
	 */
	private static function errorCode(mixed $decoded): string {
		if (is_array($decoded) === false) {
			return '';
		}

		return (preg_replace('/[^a-z_]/', '', strtolower((string)($decoded['error'] ?? ''))) ?? '');
	}//end errorCode()

	/**
	 * The error code as it follows the status in a refusal, or nothing when there is none.
	 *
	 * @param string $error The error code.
	 *
	 * @return string The suffix.
	 */
	private static function errorSuffix(string $error): string {
		if ($error === '') {
			return '';
		}

		return ', ' . $error;
	}//end errorSuffix()

	/**
	 * The cache key: one per credential, client, secret and endpoint, never the secret itself.
	 *
	 * The client secret is hashed, so a rotation starts a new token.
	 *
	 * @param string                                                     $credentialId The credential UUID.
	 * @param array{endpoint: string, client: array{0: string, 1: string}} $grant        The token endpoint, and the client id and secret.
	 *
	 * @return string The key.
	 */
	private function cacheKey(string $credentialId, #[\SensitiveParameter] array $grant): string {
		[$clientId, $clientSecret] = $grant['client'];
		$endpoint = $grant['endpoint'];

		return hash('sha256', $credentialId . "\n" . $clientId . "\n" . hash('sha256', $clientSecret) . "\n" . $endpoint);
	}//end cacheKey()
}//end class
