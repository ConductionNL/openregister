<?php

/**
 * A credential that passed the broker's guards, with its data, id and provider kind.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://OpenRegister.app
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * What InjectableSecretRead reads from: the admitted credential's data, its UUID and its provider kind.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
 */
final class AdmittedCredential {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The `credential` object UUID.
	 * @param CredentialKind       $kind         The kind of the credential's provider.
	 */
	public function __construct(
		public readonly array $data,
		public readonly string $credentialId,
		public readonly CredentialKind $kind,
	) {
	}//end __construct()
}//end class
