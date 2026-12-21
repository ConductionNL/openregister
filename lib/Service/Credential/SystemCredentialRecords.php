<?php

/**
 * SystemCredentialRecords — reads a credential's owner for a system operation and writes its audit line.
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
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The credential's own identity (owner, organisation) and the audit trail of every system use.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
 */
class SystemCredentialRecords {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Reads the credential object.
	 * @param LoggerInterface           $logger  The audit line.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The credential's owner and organisation, read without tenant filtering (there is no session).
	 *
	 * @param string $credentialId The credential id.
	 *
	 * @return array{owner: string|null, organisation: string|null}|null The identities, or null when not found.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
	 */
	public function identityOf(string $credentialId): ?array {
		$credential = $this->find(credentialId: $credentialId);
		if ($credential === null) {
			return null;
		}

		$data     = $credential->jsonSerialize();
		$identity = [
			'owner'        => (string)($credential->getOwner() ?? ($data['owner'] ?? '')),
			'organisation' => (string)($data['organisation'] ?? ''),
		];

		return array_filter($identity, static fn (string $value): bool => $value !== '') + ['owner' => null, 'organisation' => null];
	}//end identityOf()

	/**
	 * Write the audit line: credential, purpose, calling app and result; never the secret.
	 *
	 * @param SystemCredentialUse                    $use     The credential and calling app.
	 * @param array{purpose: string, result: string} $outcome Why the credential was used and what came of it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
	 */
	public function audit(SystemCredentialUse $use, array $outcome): void {
		$this->logger->info(
			'[CredentialBroker] system-operation credential use',
			[
				'credential' => $use->credentialId,
				'purpose'    => $outcome['purpose'],
				'app'        => $use->appId,
				'result'     => $outcome['result'],
			]
		);
	}//end audit()

	/**
	 * Look the credential object up; a lookup that throws answers null.
	 *
	 * @param string $credentialId The credential id.
	 *
	 * @return ObjectEntity|null
	 */
	private function find(string $credentialId): ?ObjectEntity {
		try {
			return $this->objects->find(
				id: $credentialId,
				options: new ObjectFindOptions(
					register: CredentialBrokerStoreInterface::REGISTER,
					schema: CredentialBrokerStoreInterface::SCHEMA,
					audit: false
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable) {
			return null;
		}
	}//end find()
}//end class
