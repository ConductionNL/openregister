<?php

/**
 * Reads and checks the stored document of a GitHub App credential.
 *
 * Split out of {@see GitHubAppInstallationTokens}, which mints and caches the
 * token: this class owns what a usable document is (a numeric installation id,
 * an App id, a PEM private key, at least one repository name and a narrowed
 * permission set that never includes `workflows`), and refuses anything else
 * without logging the document's content.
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

use Psr\Log\LoggerInterface;

/**
 * Parses a stored `github-app` credential document into its checked parts.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-github-app-credential-resolves-to-a-short-lived-installation-token
 */
class GitHubAppCredentialDocument {

	/**
	 * Permissions a minted token may never carry.
	 */
	private const FORBIDDEN_PERMISSIONS = ['workflows'];

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger; never receives a key or a token.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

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
			$this->assertPermission(entry: [(string)$name => $level], credentialId: $credentialId);
			$permissions[(string)$name] = $level;
		}

		return $permissions;
	}//end permissionsOf()

	/**
	 * Refuse a permission entry that is forbidden or not `name => read|write`.
	 *
	 * @param array<string, mixed> $entry        One permission: its name as key, its level as value.
	 * @param string               $credentialId The credential uuid (log context).
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When the entry is not allowed.
	 */
	private function assertPermission(array $entry, string $credentialId): void {
		$name  = (string)array_key_first($entry);
		$level = $entry[$name];
		if (in_array($name, self::FORBIDDEN_PERMISSIONS, true) === true) {
			$this->refuse(reason: 'the ' . $name . ' permission is never minted', credentialId: $credentialId);
		}

		if (preg_match('/^[a-z_]+$/', $name) !== 1 || in_array($level, ['read', 'write'], true) === false) {
			$this->refuse(reason: 'permissions holds an entry that is not name => read|write', credentialId: $credentialId);
		}
	}//end assertPermission()

	/**
	 * Log why a document is refused (never its content) and deny.
	 *
	 * @param string $reason       What is wrong with the document.
	 * @param string $credentialId The credential uuid.
	 *
	 * @return never
	 *
	 * @throws CredentialAccessDeniedException Always.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-github-app-credential-resolves-to-a-short-lived-installation-token
	 */
	public function refuse(string $reason, string $credentialId): never {
		$this->logger->warning('[GitHubAppInstallationTokens] refused: ' . $reason, ['credential' => $credentialId]);
		throw new CredentialAccessDeniedException(message: 'Request not permitted');
	}//end refuse()
}//end class
