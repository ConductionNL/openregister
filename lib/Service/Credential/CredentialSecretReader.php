<?php

/**
 * CredentialSecretReader — reads a credential's stored secret and fields from the right vault.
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
 * Reads a credential's secret or fields: the owner's personal vault, the shared store,
 * or an outside vault. Callers run it only after the broker's guards admitted the call.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) CredentialAdmission::scopeOf and OutsideCustody::isOutside,
 *   pure reads of the credential's metadata.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialSecretReader {

	/**
	 * Constructor.
	 *
	 * @param CredentialSources  $sources  The credential metadata, secret store and provider catalogue.
	 * @param CredentialOutbound $outbound The outbound collaborators (outside custody, logger).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialSources $sources,
		private readonly CredentialOutbound $outbound,
	) {
	}//end __construct()

	/**
	 * The stored secret of an admitted credential.
	 *
	 * A personal secret sits in its OWNER's vault. A call admitted through a share runs
	 * as the recipient, so a store keyed by user is asked for the owner's entry; a store
	 * keyed by credential alone answers the plain read. Only called after admission.
	 *
	 * @param string               $credentialId The credential uuid.
	 * @param array<string, mixed> $data         The admitted credential's data; its scope is read from it.
	 *
	 * @return string|null The secret, or null when nothing is stored.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function secretOf(string $credentialId, array $data): ?string {
		$scope = CredentialAdmission::scopeOf(data: $data);
		$store = $this->sources->credentialStore;
		$owner = $this->ownerOf(data: $data);
		if ($store instanceof OwnerVaultSecretReader && $this->ownerHoldsVault(scope: $scope, owner: $owner) === true) {
			return $store->getForOwner(uuid: $credentialId, ownerUid: $owner);
		}

		return $store->get($credentialId, $scope);
	}//end secretOf()

	/**
	 * The stored fields of an admitted credential, read like secretOf(): a personal
	 * credential's from its owner's vault where the store keys by user.
	 *
	 * @param string               $credentialId The credential uuid.
	 * @param array<string, mixed> $data         The admitted credential's data; its scope is read from it.
	 *
	 * @return array<string, array{value: string, secret: bool}>|null The fields, or null when nothing is stored.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function fieldsOf(string $credentialId, array $data): ?array {
		$scope = CredentialAdmission::scopeOf(data: $data);
		$store = $this->sources->credentialStore;
		$owner = $this->ownerOf(data: $data);
		if ($store instanceof OwnerVaultSecretReader && $this->ownerHoldsVault(scope: $scope, owner: $owner) === true) {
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
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function storedSecret(array $data, string $credentialId): ?string {
		if (OutsideCustody::isOutside(data: $data) === true) {
			return $this->outsideSecret(data: $data, credentialId: $credentialId);
		}

		$secret = $this->secretOf(credentialId: $credentialId, data: $data);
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
	public function outsideSecret(array $data, string $credentialId): string {
		$custody = $this->outbound->tokens->outsideCustody;
		if ($custody === null) {
			$this->deny(reason: 'outside vault reader is unavailable', credentialId: $credentialId);
		}

		return $custody->secretFor(data: $data, credentialId: $credentialId);
	}//end outsideSecret()

	/**
	 * The owner a credential's data names, or an empty string.
	 *
	 * @param array<string, mixed> $data The credential's data.
	 *
	 * @return string The owner uid.
	 */
	private function ownerOf(array $data): string {
		return (string)($data['owner'] ?? ($data['@self']['owner'] ?? ''));
	}//end ownerOf()

	/**
	 * Whether the credential's secrets sit in its owner's own vault.
	 *
	 * @param string $scope The credential scope.
	 * @param string $owner The owner uid.
	 *
	 * @return bool True for a non-organisation credential with a named owner.
	 */
	private function ownerHoldsVault(string $scope, string $owner): bool {
		return $scope !== CredentialAdmission::SCOPE_ORGANISATION && $owner !== '';
	}//end ownerHoldsVault()

	/**
	 * The login field the shared store keeps next to a credential's secret, or '' when the
	 * store keeps no named fields or the credential has no login.
	 *
	 * @param string               $credentialId The credential UUID.
	 * @param array<string, mixed> $data         The credential's serialized metadata.
	 *
	 * @return string The trimmed login, or ''.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function storedLogin(string $credentialId, array $data): string {
		if ($this->sources->credentialStore instanceof CredentialFieldReader === false) {
			return '';
		}

		$fields = ($this->fieldsOf(credentialId: $credentialId, data: $data) ?? []);
		return trim((string)($fields[CredentialFieldReader::FIELD_LOGIN]['value'] ?? ''));
	}//end storedLogin()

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
