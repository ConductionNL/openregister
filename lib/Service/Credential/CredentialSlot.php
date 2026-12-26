<?php

/**
 * CredentialSlot: where a credential's secret is stored.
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
 * @spec openspec/changes/archive/2026-12-24-credential-field-update/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * The vault key, scope and owner of one credential's secret.
 *
 * @spec openspec/changes/archive/2026-12-24-credential-field-update/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
 */
final class CredentialSlot {
	/**
	 * Constructor.
	 *
	 * @param string $uuid  The credential uuid (the vault key).
	 * @param string $scope `personal` or `organisation`.
	 * @param string $owner The credential's owner; a personal secret lives in this user's vault.
	 */
	public function __construct(
		public readonly string $uuid,
		public readonly string $scope,
		public readonly string $owner,
	) {
	}//end __construct()
}//end class
