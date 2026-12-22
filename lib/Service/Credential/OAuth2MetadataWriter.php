<?php

/**
 * OAuth2MetadataWriter: finds a credential object and writes non-secret metadata onto it.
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

use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Looks up the stored credential object and merges metadata onto it.
 */
final class OAuth2MetadataWriter {
	/**
	 * Constructor.
	 *
	 * @param OAuth2CredentialObjects $objects The credential object store (RBAC and multitenancy off).
	 * @param LoggerInterface         $logger  Secret-free diagnostics.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OAuth2CredentialObjects $objects,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The uuid a stored credential is written under.
	 *
	 * @param string $credentialId The credential identifier.
	 *
	 * @return string The uuid.
	 *
	 * @throws RuntimeException When no credential with a uuid is stored under the identifier.
	 * @throws Throwable When the lookup itself fails.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-non-secret-connection-metadata-lives-on-the-credential-object
	 */
	public function uuidOf(string $credentialId): string {
		$stored = $this->objects->find(credentialId: $credentialId);

		if ($stored === null || (string) $stored->getUuid() === '') {
			throw new RuntimeException('The credential is not stored.');
		}

		return (string) $stored->getUuid();
	}//end uuidOf()

	/**
	 * Write non-secret metadata back onto the credential object.
	 *
	 * Runs with RBAC and multitenancy off: the caller may be a background sweep with no
	 * session, and the guard chain that admitted the credential already authorised it.
	 *
	 * @param string               $credentialId The credential UUID.
	 * @param array<string, mixed> $metadata     The properties to merge onto the object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-non-secret-connection-metadata-lives-on-the-credential-object
	 */
	public function write(string $credentialId, array $metadata): void {
		try {
			$existing = $this->objects->find(credentialId: $credentialId);
			if ($existing === null || (string) $existing->getUuid() === '') {
				throw new RuntimeException('The credential is not stored.');
			}

			$data = $existing->jsonSerialize();
			unset($data['@self']);
			$this->objects->save(credentialId: (string) $existing->getUuid(), object: array_merge($data, $metadata));
		} catch (Throwable $writeFailure) {
			// The token set is already safe in the custody leaf; a stale mirror on the
			// object is corrected by the next read, so a failed write must not fail the call.
			$this->logger->warning('[OAuth2CredentialMirror] could not update credential metadata for ' . $credentialId . ': ' . $writeFailure->getMessage());
		}
	}//end write()
}//end class
