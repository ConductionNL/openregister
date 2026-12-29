<?php

/**
 * Reads and writes the non-secret metadata on a stored OAuth2 credential object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-non-secret-connection-metadata-lives-on-the-credential-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\WriteCause;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The credential object side of an OAuth2 refresh: find the stored credential and
 * merge non-secret metadata (status, last error, expiry mirror) onto it.
 *
 * Both run with RBAC and multitenancy off: the caller may be a background sweep with
 * no session, and the authorization decision was already taken by the guard chain
 * that admitted the credential.
 *
 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-non-secret-connection-metadata-lives-on-the-credential-object
 */
final class CredentialMetadataMirror {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Finds and saves the credential object.
	 * @param LoggerInterface           $logger        Secret-free diagnostics.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The uuid of the stored credential an identifier names, past RBAC and multitenancy.
	 *
	 * @param string $credentialId The credential identifier, id or uuid.
	 *
	 * @return string The stored credential's uuid.
	 *
	 * @throws RuntimeException When no credential with a uuid is stored under it.
	 * @throws Throwable When the lookup itself fails.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-oauth2-token-set-is-stored-as-one-opaque-secret-in-the-custody-leaf
	 */
	public function uuidOf(string $credentialId): string {
		return (string) $this->stored(credentialId: $credentialId)->getUuid();
	}//end uuidOf()

	/**
	 * Merge non-secret metadata onto the credential object; a failed write is logged, not thrown.
	 *
	 * The token set is already safe in the custody leaf, which is the store that
	 * matters; a stale mirror on the object is corrected by the next read. Failing
	 * the whole call here would turn a cosmetic problem into an outage.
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
			$this->saveMerged(existing: $this->stored(credentialId: $credentialId), metadata: $metadata);
		} catch (Throwable $writeFailure) {
			$this->logger->warning('[OAuth2RefreshService] could not update credential metadata for ' . $credentialId . ': ' . $writeFailure->getMessage());
		}
	}//end write()

	/**
	 * The stored credential an identifier names, past RBAC and multitenancy.
	 *
	 * @param string $credentialId The credential identifier.
	 *
	 * @return ObjectEntity The credential, which has a uuid to be written under.
	 *
	 * @throws RuntimeException When no credential with a uuid is stored under it.
	 */
	private function stored(string $credentialId): ObjectEntity {
		$stored = (new WriteCause())->asLookup(fn () => $this->objectService->find(
			id: $credentialId,
			options: new ObjectFindOptions(register: CredentialBrokerStoreInterface::REGISTER, schema: CredentialBrokerStoreInterface::SCHEMA, render: false),
			_rbac: false,
			_multitenancy: false
		));

		if ($stored === null || (string) $stored->getUuid() === '') {
			throw new RuntimeException('The credential is not stored.');
		}

		return $stored;
	}//end stored()

	/**
	 * Save the object with the metadata merged over its stored properties.
	 *
	 * @param ObjectEntity         $existing The stored credential.
	 * @param array<string, mixed> $metadata The properties to merge onto the object.
	 *
	 * @return void
	 */
	private function saveMerged(ObjectEntity $existing, array $metadata): void {
		$data = $existing->jsonSerialize();
		unset($data['@self']);

		$this->objectService->saveObject(
			object: array_merge($data, $metadata),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: CredentialBrokerStoreInterface::REGISTER, schema: CredentialBrokerStoreInterface::SCHEMA),
				uuid: $existing->getUuid()
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveMerged()
}//end class
