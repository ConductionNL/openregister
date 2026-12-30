<?php

/**
 * Finds the credential objects the broker guards, inside or outside the caller's tenant.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\WriteCause;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Looks up one credential object by uuid, and resolves a credential name to its uuid.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialLookup {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Reads the credential objects.
	 * @param LoggerInterface           $logger        Logs a lookup that threw, and the admission's denials.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The name resolver over the same object store.
	 *
	 * @param bool $multitenancy Whether its searches stay in the session's organisation.
	 *
	 * @return CredentialNames The resolver.
	 *
	 * @spec openspec/changes/credential-broker-ref-by-name/specs/credential-broker/spec.md#requirement-a-credential-reference-may-be-the-credentials-name
	 */
	public function names(bool $multitenancy): CredentialNames {
		return new CredentialNames(objectService: $this->objectService, multitenancy: $multitenancy);
	}//end names()

	/**
	 * Look up a credential object; a lookup that throws is logged with its reason and answers null.
	 *
	 * @param string $credentialId The `credential` object UUID.
	 * @param bool   $multitenancy True with a session: the lookup stays inside the caller's tenant.
	 *
	 * @return ObjectEntity|null The credential, or null when absent or the lookup threw.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function find(string $credentialId, bool $multitenancy): ?ObjectEntity {
		// A sessionless caller (a counterparty request, a background job) has no
		// active organisation, so a tenant-filtered lookup never finds an
		// organisation credential and every guard below is skipped with
		// "credential not found". Without a session the lookup is unscoped and
		// Guard 1 alone decides, on the explicit acting user and organisation;
		// with a session it stays scoped to that session's tenant.
		$options = new ObjectFindOptions(register: CredentialBrokerStoreInterface::REGISTER, schema: CredentialBrokerStoreInterface::SCHEMA);
		try {
			return (new WriteCause())->asLookup(
				fn () => $this->objectService->find(id: $credentialId, options: $options, _rbac: false, _multitenancy: $multitenancy)
			);
		} catch (Throwable $e) {
			// Log the REASON. A credential that is genuinely absent and a lookup
			// that THREW are entirely different problems, and collapsing both
			// into `$credential = null` makes them indistinguishable — the
			// operator is told "credential not found" about a credential that
			// demonstrably exists.
			//
			// Measured 2026-08-01: a brokered call that returns 200 outside a
			// flow run is denied inside one with `credential not found`, and the
			// reason it is really failing was sitting in this swallowed
			// exception. Diagnosing it without this meant guessing at guards
			// that were never reached.
			//
			// Not re-thrown: a missing credential must still deny rather than
			// 500, and the caller's contract is unchanged. Only the diagnosis
			// improves.
			$context = ['credential' => $credentialId, 'reason' => $e->getMessage(), 'class' => get_class($e)];
			$this->logger->warning('[CredentialBrokerService] the credential lookup threw; treating as not found', $context);

			return null;
		}//end try
	}//end find()
}//end class
