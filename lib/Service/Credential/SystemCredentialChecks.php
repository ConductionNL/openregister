<?php

/**
 * SystemCredentialChecks — the caller check and the credential records a system use goes through.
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

/**
 * Bundles the two collaborators of {@see SystemCredentialAccess} besides the broker.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
 */
final class SystemCredentialChecks {
	/**
	 * Constructor.
	 *
	 * @param SystemCallerCheck       $caller  Inside a system operation, without a session.
	 * @param SystemCredentialRecords $records The credential's identity and the audit line.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly SystemCallerCheck $caller,
		public readonly SystemCredentialRecords $records,
	) {
	}//end __construct()
}//end class
