<?php

/**
 * OpenRegister HeldSecretReads
 *
 * Reads the secret and the fields held for a credential the broker has already admitted.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use Psr\Log\LoggerInterface;

/**
 * Where an admitted credential's secret is held, and how it is read.
 *
 * A personal credential is read from its owner's vault where the store keys by
 * user; an organisation credential, or a store that does not key by user, is read
 * by uuid and scope. A credential held in an outside vault is read through the
 * outside-custody reader, and a GitHub App key is turned into an installation
 * token. The broker runs its guards before it calls any of these, so an app they
 * refuse never makes the broker read a store or contact an outside vault. A
 * refusal logs the real reason server-side and throws the broker's static
 * {@see CredentialAccessDeniedException}.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) CredentialAdmission::scopeOf and OutsideCustody::isOutside,
 * the pure reads of a credential's scope and custody field the broker uses too.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final readonly class HeldSecretReads {
	/**
	 * Constructor.
	 *
	 * @param CredentialStore        $store  The secret store.
	 * @param CredentialTokenSources $tokens The outside-custody reader and the GitHub App token minter, each optional.
	 * @param LoggerInterface        $logger The broker's logger, for refusals.
	 */
	public function __construct(
		private CredentialStore $store,
		private CredentialTokenSources $tokens,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The stored secret of a credential: from its owner's vault for a personal credential where the store keys by user.
	 *
	 * @param string               $uuid The credential uuid.
	 * @param array<string, mixed> $data The admitted credential's data; scope and owner are read from it.
	 *
	 * @return string|null The secret, or null when nothing is stored.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function secretOf(string $uuid, array $data): ?string {
		$owner = $this->vaultOwner(data: $data);
		if ($owner !== null && $this->store instanceof OwnerVaultSecretReader) {
			return $this->store->getForOwner(uuid: $uuid, ownerUid: $owner);
		}

		return $this->store->get($uuid, CredentialAdmission::scopeOf(data: $data));
	}//end secretOf()

	/**
	 * The stored fields of a credential, read like {@see secretOf()}.
	 *
	 * @param string               $uuid The credential uuid.
	 * @param array<string, mixed> $data The admitted credential's data; scope and owner are read from it.
	 *
	 * @return array<string, array{value: string, secret: bool}>|null The fields, or null when nothing is stored or the store holds one value.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
	 */
	public function fieldsOf(string $uuid, array $data): ?array {
		$owner = $this->vaultOwner(data: $data);
		if ($owner !== null && $this->store instanceof OwnerVaultSecretReader) {
			return $this->store->getFieldsForOwner(uuid: $uuid, ownerUid: $owner);
		}

		if ($this->store instanceof CredentialFieldReader === false) {
			return null;
		}

		return $this->store->getFields($uuid, CredentialAdmission::scopeOf(data: $data));
	}//end fieldsOf()

	/**
	 * Whether the store holds named fields for this credential, rather than one value.
	 *
	 * @param array<string, mixed> $data The admitted credential's data.
	 *
	 * @return bool False for a single-value store and for a credential held in an outside vault.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
	 */
	public function holdsFields(array $data): bool {
		return $this->store instanceof CredentialFieldReader && OutsideCustody::isOutside(data: $data) === false;
	}//end holdsFields()

	/**
	 * The login field of a credential whose store holds named fields, as a client id.
	 *
	 * @param string               $uuid The credential uuid.
	 * @param array<string, mixed> $data The admitted credential's data.
	 *
	 * @return string The trimmed login, or '' when the store holds no fields or no login.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function loginOf(string $uuid, array $data): string {
		if ($this->store instanceof CredentialFieldReader === false) {
			return '';
		}

		$fields = ($this->fieldsOf(uuid: $uuid, data: $data) ?? []);

		return trim((string)($fields[CredentialFieldReader::FIELD_LOGIN]['value'] ?? ''));
	}//end loginOf()

	/**
	 * A single secret as the one `key` field of a field-by-field answer.
	 *
	 * @param string $secret The secret.
	 *
	 * @return array<string, array{value: string, secret: bool}> The one field.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
	 */
	public static function asKeyField(#[\SensitiveParameter] string $secret): array {
		return [CredentialFieldReader::FIELD_KEY => ['value' => $secret, 'secret' => true]];
	}//end asKeyField()

	/**
	 * The secret as held: from the outside vault for an outside credential, else from the store.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The credential uuid.
	 *
	 * @return string|null The secret, or null when the store holds nothing.
	 *
	 * @throws CredentialAccessDeniedException When the outside vault cannot be read.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function heldSecret(array $data, string $credentialId): ?string {
		if (OutsideCustody::isOutside(data: $data) === true) {
			return $this->outsideSecret(data: $data, credentialId: $credentialId);
		}

		return $this->secretOf(uuid: $credentialId, data: $data);
	}//end heldSecret()

	/**
	 * The secret as held, required; see {@see heldSecret()}.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The credential uuid.
	 *
	 * @return string The secret.
	 *
	 * @throws CredentialAccessDeniedException When nothing is stored, or the outside vault cannot be read.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function requiredSecret(array $data, string $credentialId): string {
		$secret = $this->heldSecret(data: $data, credentialId: $credentialId);
		if ($secret === null) {
			$this->deny(reason: 'no secret stored for inject-only credential', credentialId: $credentialId);
		}

		return $secret;
	}//end requiredSecret()

	/**
	 * The secret of a credential held in an outside vault.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The credential uuid.
	 *
	 * @return string The secret.
	 *
	 * @throws CredentialAccessDeniedException When no outside-vault reader is configured.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function outsideSecret(array $data, string $credentialId): string {
		$custody = $this->tokens->outsideCustody;
		if ($custody === null) {
			$this->deny(reason: 'outside vault reader is unavailable', credentialId: $credentialId);
		}

		return $custody->secretFor(data: $data, credentialId: $credentialId);
	}//end outsideSecret()

	/**
	 * The one-hour installation token a stored GitHub App key resolves to (openregister#2281).
	 *
	 * @param string $document     The stored GitHub App key document.
	 * @param string $credentialId The credential uuid.
	 *
	 * @return string The installation token.
	 *
	 * @throws CredentialAccessDeniedException When no GitHub App token minter is configured.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function installationToken(#[\SensitiveParameter] string $document, string $credentialId): string {
		$minter = $this->tokens->githubAppTokens;
		if ($minter === null) {
			$this->deny(reason: 'GitHub App token minting is unavailable', credentialId: $credentialId);
		}

		return $minter->tokenFor(document: $document, credentialId: $credentialId);
	}//end installationToken()

	/**
	 * The owner whose vault holds a personal credential, or null to read by uuid and scope.
	 *
	 * @param array<string, mixed> $data The admitted credential's data.
	 *
	 * @return string|null The owner's uid for a personal credential with an owner, else null.
	 */
	private function vaultOwner(array $data): ?string {
		$owner = (string)($data['owner'] ?? ($data['@self']['owner'] ?? ''));
		if ($owner === '' || CredentialAdmission::scopeOf(data: $data) === CredentialAdmission::SCOPE_ORGANISATION) {
			return null;
		}

		return $owner;
	}//end vaultOwner()

	/**
	 * Log the real reason server-side and refuse with the broker's static message.
	 *
	 * @param string $reason       The real, secret-free reason.
	 * @param string $credentialId The credential uuid, for correlation.
	 *
	 * @return never
	 *
	 * @throws CredentialAccessDeniedException Always.
	 */
	private function deny(string $reason, string $credentialId): never {
		$this->logger->warning(
			'[CredentialBrokerService] request denied: ' . $reason,
			['credential' => $credentialId]
		);
		throw new CredentialAccessDeniedException(message: 'Request not permitted');
	}//end deny()
}//end class
