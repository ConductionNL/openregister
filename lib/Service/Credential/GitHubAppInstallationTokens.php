<?php

/**
 * Mints GitHub App installation tokens from a custodied App private key.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-github-app-credential-resolves-to-a-short-lived-installation-token
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClientService;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Turns the stored document of a `github-app` credential into a one-hour installation token.
 *
 * The stored secret is a JSON document: `appId`, `installationId`, `privateKey` (PEM),
 * `repositories` (repository names) and `permissions` (name => read|write). On every
 * resolve the broker signs a ten-minute RS256 JWT with the private key, exchanges it at
 * `POST /app/installations/{id}/access_tokens` and hands back only the installation token.
 * The private key never leaves OpenRegister (openregister#2281).
 *
 * The narrowing is sent on EVERY mint and is required: GitHub answers a mint without
 * `repositories` or `permissions` with the installation's full grant, so a document
 * that leaves either out is refused instead. `workflows` is refused outright, since a
 * credential that can edit .github/workflows gets code execution on the forge's runners.
 *
 * A token is cached (local cache, keyed by credential and document hash) until five
 * minutes before GitHub says it expires.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-github-app-credential-resolves-to-a-short-lived-installation-token
 */
final class GitHubAppInstallationTokens {

	/**
	 * The catalogue kind this class serves.
	 */
	public const KIND = 'github-app-installation';

	/**
	 * GitHub's REST API host; the mint call is host-locked to it.
	 */
	private const API = 'https://api.github.com';

	/**
	 * Lifetime of the App JWT, in seconds (GitHub allows at most ten minutes).
	 */
	private const JWT_TTL = 540;

	/**
	 * Back-dating of the JWT's `iat`, in seconds, for clock drift (GitHub's own advice).
	 */
	private const JWT_SKEW = 60;

	/**
	 * A cached token is reused only while it has more than this many seconds left.
	 */
	private const REUSE_MARGIN = 300;

	/**
	 * Permissions a minted token may never carry.
	 */
	private const FORBIDDEN_PERMISSIONS = ['workflows'];

	/**
	 * The local cache, created on first use.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Constructor.
	 *
	 * @param IClientService  $clientService HTTP client factory for the mint call.
	 * @param ICacheFactory   $cacheFactory  Cache factory for minted tokens.
	 * @param ITimeFactory    $timeFactory   Clock for the JWT claims and token expiry.
	 * @param LoggerInterface $logger        Logger; never receives a key or a token.
	 */
	public function __construct(
		private readonly IClientService $clientService,
		private readonly ICacheFactory $cacheFactory,
		private readonly ITimeFactory $timeFactory,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Mint (or reuse) an installation token for a stored `github-app` document.
	 *
	 * @param string $document     The stored secret: the JSON document described on the class.
	 * @param string $credentialId The credential uuid (cache key and log context).
	 *
	 * @return string The installation token, valid for at most one hour.
	 *
	 * @throws CredentialAccessDeniedException When the document is not a usable, narrowed App credential.
	 * @throws CredentialUpstreamException When GitHub does not issue a token.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-github-app-credential-resolves-to-a-short-lived-installation-token
	 */
	public function tokenFor(string $document, string $credentialId): string {
		$config   = $this->parse(document: $document, credentialId: $credentialId);
		$cacheKey = 'gh-app-' . hash('sha256', $credentialId . "\0" . $document);
		$now      = $this->timeFactory->getTime();
		$cached   = $this->cachedToken(cacheKey: $cacheKey, now: $now);
		if ($cached !== null) {
			return $cached;
		}

		[$token, $expires] = $this->mint(config: $config, credentialId: $credentialId, now: $now);
		$ttl = $expires - self::REUSE_MARGIN - $now;
		if ($ttl > 0) {
			$this->cache()->set($cacheKey, ['token' => $token, 'expires' => $expires], $ttl);
		}

		return $token;
	}//end tokenFor()

	/**
	 * A cached token that still has more than the reuse margin left, or null.
	 *
	 * @param string $cacheKey The cache key of the credential and document.
	 * @param int    $now      The current time.
	 *
	 * @return string|null The token.
	 */
	private function cachedToken(string $cacheKey, int $now): ?string {
		$cached = $this->cache()->get($cacheKey);
		if (is_array($cached) === false || is_string($cached['token'] ?? null) === false) {
			return null;
		}

		if ((int)($cached['expires'] ?? 0) - self::REUSE_MARGIN > $now) {
			return $cached['token'];
		}

		return null;
	}//end cachedToken()

	/**
	 * Validate the stored document; refuse anything that would mint an un-narrowed token.
	 *
	 * @param string $document     The stored JSON document.
	 * @param string $credentialId The credential uuid (log context).
	 *
	 * @return array{appId: string, installationId: string, privateKey: string, repositories: list<string>, permissions: array<string, string>}
	 *
	 * @throws CredentialAccessDeniedException When a field is missing or not allowed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-github-app-credential-resolves-to-a-short-lived-installation-token
	 */
	public function parse(string $document, string $credentialId): array {
		$data = json_decode($document, true);
		if (is_array($data) === false) {
			$this->refuse(reason: 'the stored document is not JSON', credentialId: $credentialId);
		}

		return $this->identityOf(data: $data, credentialId: $credentialId) + [
			'repositories' => $this->repositoriesOf(value: $data['repositories'] ?? null, credentialId: $credentialId),
			'permissions'  => $this->permissionsOf(value: $data['permissions'] ?? null, credentialId: $credentialId),
		];
	}//end parse()

	/**
	 * The App, installation and key a token is minted with.
	 *
	 * @param array<mixed> $data         The decoded document.
	 * @param string       $credentialId The credential uuid (log context).
	 *
	 * @return array{appId: string, installationId: string, privateKey: string}
	 *
	 * @throws CredentialAccessDeniedException When a field is missing or malformed.
	 */
	private function identityOf(array $data, string $credentialId): array {
		$appId          = trim((string)($data['appId'] ?? ''));
		$installationId = trim((string)($data['installationId'] ?? ''));
		$privateKey     = (string)($data['privateKey'] ?? '');
		$this->refuseBadAppId(appId: $appId, credentialId: $credentialId);
		$this->refuseBadInstallationId(installationId: $installationId, credentialId: $credentialId);

		if (str_contains($privateKey, 'PRIVATE KEY') === false) {
			$this->refuse(reason: 'privateKey is not a PEM private key', credentialId: $credentialId);
		}

		return ['appId' => $appId, 'installationId' => $installationId, 'privateKey' => $privateKey];
	}//end identityOf()

	/**
	 * Refuse a credential whose app id is missing or malformed.
	 *
	 * @param string $appId        The GitHub App id.
	 * @param string $credentialId The credential, for the refusal.
	 *
	 * @return void
	 */
	private function refuseBadAppId(string $appId, string $credentialId): void {
		if ($appId === '' || preg_match('/^[A-Za-z0-9.]+$/', $appId) !== 1) {
			$this->refuse(reason: 'appId is missing', credentialId: $credentialId);
		}
	}//end refuseBadAppId()

	/**
	 * Refuse a credential whose installation id is not numeric.
	 *
	 * @param string $installationId The installation id.
	 * @param string $credentialId   The credential, for the refusal.
	 *
	 * @return void
	 */
	private function refuseBadInstallationId(string $installationId, string $credentialId): void {
		if (preg_match('/^[0-9]+$/', $installationId) !== 1) {
			$this->refuse(reason: 'installationId must be numeric', credentialId: $credentialId);
		}
	}//end refuseBadInstallationId()

	/**
	 * The repository names a token is narrowed to: at least one, names only.
	 *
	 * @param mixed  $value        The document's `repositories` value.
	 * @param string $credentialId The credential uuid (log context).
	 *
	 * @return list<string>
	 */
	private function repositoriesOf(mixed $value, string $credentialId): array {
		if (is_array($value) === false || $value === []) {
			$this->refuse(reason: 'repositories must name at least one repository', credentialId: $credentialId);
		}

		$names = [];
		foreach ($value as $name) {
			$names[] = $this->repositoryName(name: $name, credentialId: $credentialId);
		}

		return array_values(array_unique($names));
	}//end repositoriesOf()

	/**
	 * One repository name of the narrowing: a bare name, never owner/repo.
	 *
	 * @param mixed  $name         The entry.
	 * @param string $credentialId The credential uuid (log context).
	 *
	 * @return string The name.
	 *
	 * @throws CredentialAccessDeniedException When the entry is not a repository name.
	 */
	private function repositoryName(mixed $name, string $credentialId): string {
		if (is_string($name) === false || preg_match('/^[A-Za-z0-9._-]+$/', $name) !== 1) {
			$this->refuse(reason: 'repositories holds an entry that is not a repository name', credentialId: $credentialId);
		}

		return $name;
	}//end repositoryName()

	/**
	 * The permissions a token is narrowed to: at least one, read or write, never `workflows`.
	 *
	 * @param mixed  $value        The document's `permissions` value.
	 * @param string $credentialId The credential uuid (log context).
	 *
	 * @return array<string, string>
	 */
	private function permissionsOf(mixed $value, string $credentialId): array {
		if (is_array($value) === false || $value === [] || array_is_list($value) === true) {
			$this->refuse(reason: 'permissions must name at least one permission', credentialId: $credentialId);
		}

		$permissions = [];
		foreach ($value as $name => $level) {
			$this->assertPermission(name: (string)$name, level: $level, credentialId: $credentialId);
			$permissions[(string)$name] = $level;
		}

		return $permissions;
	}//end permissionsOf()

	/**
	 * Refuse a permission entry that is forbidden or not `name => read|write`.
	 *
	 * @param string $name         The permission name.
	 * @param mixed  $level        Its level.
	 * @param string $credentialId The credential uuid (log context).
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When the entry is not allowed.
	 */
	private function assertPermission(string $name, mixed $level, string $credentialId): void {
		if (in_array($name, self::FORBIDDEN_PERMISSIONS, true) === true) {
			$this->refuse(reason: 'the ' . $name . ' permission is never minted', credentialId: $credentialId);
		}

		if (preg_match('/^[a-z_]+$/', $name) !== 1 || in_array($level, ['read', 'write'], true) === false) {
			$this->refuse(reason: 'permissions holds an entry that is not name => read|write', credentialId: $credentialId);
		}
	}//end assertPermission()

	/**
	 * Sign the App JWT and exchange it for an installation token.
	 *
	 * @param array<string, mixed> $config       The parsed document (see parse()).
	 * @param string               $credentialId The credential uuid (log context).
	 * @param int                  $now          The current time.
	 *
	 * @return array{0: string, 1: int} The token and its expiry (unix time).
	 *
	 * @throws CredentialUpstreamException When GitHub does not issue a token.
	 */
	private function mint(array $config, string $credentialId, int $now): array {
		$jwt = $this->appJwt(config: $config, credentialId: $credentialId, now: $now);
		$url = self::API . '/app/installations/' . $config['installationId'] . '/access_tokens';

		try {
			$response = $this->clientService->newClient()->post($url, $this->mintOptions(config: $config, jwt: $jwt));
			$decoded  = json_decode((string)$response->getBody(), true);
		} catch (Throwable $throwable) {
			$this->upstreamRefused(throwable: $throwable, credentialId: $credentialId);
		}

		[$token, $expires] = $this->tokenFrom(decoded: $decoded, credentialId: $credentialId);
		if ($expires === false) {
			$expires = $now + 3600;
		}

		return [$token, $expires];
	}//end mint()

	/**
	 * The request options of the mint call: the JWT and the narrowing.
	 *
	 * @param array<string, mixed> $config The parsed document (see parse()).
	 * @param string               $jwt    The signed App JWT.
	 *
	 * @return array<string, mixed> The options.
	 */
	private function mintOptions(array $config, string $jwt): array {
		return [
			'headers' => [
				'Accept'               => 'application/vnd.github+json',
				'Authorization'        => 'Bearer ' . $jwt,
				'X-GitHub-Api-Version' => '2022-11-28',
			],
			'json'    => [
				'repositories' => $config['repositories'],
				'permissions'  => $config['permissions'],
			],
			'timeout' => 20,
		];
	}//end mintOptions()

	/**
	 * Log that the mint call failed (the exception class only) and raise an upstream error.
	 *
	 * @param Throwable $throwable    What the call threw.
	 * @param string    $credentialId The credential uuid (log context).
	 *
	 * @return never
	 *
	 * @throws CredentialUpstreamException Always.
	 */
	private function upstreamRefused(Throwable $throwable, string $credentialId): never {
		$this->logger->warning(
			'[GitHubAppInstallationTokens] mint refused by GitHub',
			['credential' => $credentialId, 'error' => get_class($throwable)]
		);
		throw new CredentialUpstreamException(message: 'GitHub did not issue an installation token.');
	}//end upstreamRefused()

	/**
	 * The token and its expiry from GitHub's answer.
	 *
	 * @param mixed  $decoded      GitHub's decoded answer.
	 * @param string $credentialId The credential uuid (log context).
	 *
	 * @return array{0: string, 1: int|false} The token and its expiry (unix time), false when none is given.
	 *
	 * @throws CredentialUpstreamException When the answer carries no token.
	 */
	private function tokenFrom(mixed $decoded, string $credentialId): array {
		if (is_array($decoded) === false) {
			$decoded = [];
		}

		$token = $decoded['token'] ?? null;
		if (is_string($token) === false || $token === '') {
			$this->logger->warning('[GitHubAppInstallationTokens] mint answered without a token', ['credential' => $credentialId]);
			throw new CredentialUpstreamException(message: 'GitHub did not issue an installation token.');
		}

		return [$token, strtotime((string)($decoded['expires_at'] ?? ''))];
	}//end tokenFrom()

	/**
	 * Build and sign the App's RS256 JWT (`iss` = app id, nine-minute lifetime).
	 *
	 * @param array{appId: string, privateKey: string} $config       The parsed document.
	 * @param string                                   $credentialId The credential uuid (log context).
	 * @param int                                      $now          The current time.
	 *
	 * @return string The compact JWT.
	 *
	 * @throws CredentialAccessDeniedException When the private key cannot sign.
	 */
	private function appJwt(array $config, string $credentialId, int $now): string {
		$input = $this->signingInput(appId: (string)$config['appId'], now: $now);
		$key   = openssl_pkey_get_private($config['privateKey']);
		if ($key === false) {
			$this->refuse(reason: 'privateKey cannot be read', credentialId: $credentialId);
		}

		$signature = '';
		if (openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256) === false) {
			$this->refuse(reason: 'privateKey cannot sign', credentialId: $credentialId);
		}

		return $input . '.' . $this->base64Url(value: $signature);
	}//end appJwt()

	/**
	 * The JWT's encoded header and claims (`iss` = app id, nine-minute lifetime), the part that is signed.
	 *
	 * @param string $appId The App id.
	 * @param int    $now   The current time.
	 *
	 * @return string The header and payload, dot-joined.
	 */
	private function signingInput(string $appId, int $now): string {
		$header = ['alg' => 'RS256', 'typ' => 'JWT'];
		$claims = [
			'iat' => $now - self::JWT_SKEW,
			'exp' => $now + self::JWT_TTL,
			'iss' => $appId,
		];

		return $this->base64Url(value: (string)json_encode($header)) . '.' . $this->base64Url(value: (string)json_encode($claims));
	}//end signingInput()

	/**
	 * Base64url without padding.
	 *
	 * @param string $value The bytes to encode.
	 *
	 * @return string
	 */
	private function base64Url(string $value): string {
		return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
	}//end base64Url()

	/**
	 * The local cache for minted tokens.
	 *
	 * @return ICache
	 */
	private function cache(): ICache {
		if ($this->cache === null) {
			$this->cache = $this->cacheFactory->createLocal('openregister-github-app');
		}

		return $this->cache;
	}//end cache()

	/**
	 * Log why a document is refused (never its content) and deny.
	 *
	 * @param string $reason       What is wrong with the document.
	 * @param string $credentialId The credential uuid.
	 *
	 * @return never
	 *
	 * @throws CredentialAccessDeniedException Always.
	 */
	private function refuse(string $reason, string $credentialId): never {
		$this->logger->warning('[GitHubAppInstallationTokens] refused: ' . $reason, ['credential' => $credentialId]);
		throw new CredentialAccessDeniedException(message: 'Request not permitted');
	}//end refuse()
}//end class
