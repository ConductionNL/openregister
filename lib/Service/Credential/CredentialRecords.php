<?php

/**
 * The credential broker's record operations: which provider a credential is for, and forgetting one.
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
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use RuntimeException;
use Throwable;

/**
 * Reads a credential's provider and removes a credential's object and stored secret.
 *
 * Moved out of CredentialBrokerService unchanged, for {@see CredentialBrokerService::providerOf()}
 * and {@see CredentialBrokerService::forget()}.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialRecords {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Loads and deletes the credential object.
	 * @param CredentialStore           $store         Holds the credential's secret.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly CredentialStore $store,
	) {
	}//end __construct()

	/**
	 * The provider id a credential is for, or null when the credential or its provider is unknown.
	 *
	 * @param string $credentialId The credential object UUID.
	 *
	 * @return string|null The provider id.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function providerOf(string $credentialId): ?string {
		try {
			$entity = (new OAuth2CredentialObjects(objectService: $this->objectService))->find(credentialId: $credentialId);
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
	 * Remove a credential's object and its stored secret; both are tried, and a failure of either is reported.
	 *
	 * @param string $credentialId The credential object UUID.
	 * @param string $scope        The scope the secret is stored under.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the object or the secret could not be removed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function forget(string $credentialId, string $scope): void {
		$failed = $this->failedRemovals(credentialId: $credentialId, scope: $scope);
		if ($failed !== []) {
			throw new RuntimeException(message: 'Could not remove the '.implode(' and the ', $failed).' of credential '.$credentialId);
		}
	}//end forget()

	/**
	 * Try to remove both the credential object and its stored secret, and name what could not be removed.
	 *
	 * @param string $credentialId The credential object UUID.
	 * @param string $scope        The scope the secret is stored under.
	 *
	 * @return array<int, string> 'credential object' and/or 'stored secret'; empty when both went.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function failedRemovals(string $credentialId, string $scope): array {
		$failed = [];
		try {
			(new OAuth2CredentialObjects(objectService: $this->objectService))->delete(credentialId: $credentialId);
		} catch (Throwable $e) {
			$failed[] = 'credential object';
		}

		try {
			$this->store->delete($credentialId, $scope);
		} catch (Throwable $e) {
			$failed[] = 'stored secret';
		}

		return $failed;
	}//end failedRemovals()
}//end class
