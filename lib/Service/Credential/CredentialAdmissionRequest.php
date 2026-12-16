<?php

/**
 * CredentialAdmissionRequest — which credential the broker is asked to admit, and for whom.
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
 * The credential and the identities a sessionless in-process caller asserts, read by the
 * access guards of {@see CredentialBrokerService} (Guard 1).
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialAdmissionRequest {
	/**
	 * Constructor.
	 *
	 * @param string      $credentialId         The `credential` object UUID.
	 * @param string|null $actingUserId         Asserted user for sessionless in-process callers only.
	 * @param string|null $actingOrganisationId Asserted organisation for sessionless in-process callers only.
	 */
	public function __construct(
		public readonly string $credentialId,
		public readonly ?string $actingUserId = null,
		public readonly ?string $actingOrganisationId = null,
	) {
	}//end __construct()
}//end class
