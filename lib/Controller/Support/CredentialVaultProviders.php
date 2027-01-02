<?php

/**
 * OpenRegister credential vault providers
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Credential\DeclaredProviderResolver;

/**
 * The providers of the credential vault API: the catalogue, the broker and the declared providers.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialVaultProviders {
	/**
	 * Bundle the services.
	 *
	 * @param CredentialVaultCatalogue      $catalogue The catalogue and the broker.
	 * @param DeclaredProviderResolver|null $declared  Admission of app-declared providers; null admits none.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function __construct(
		public readonly CredentialVaultCatalogue $catalogue,
		public readonly ?DeclaredProviderResolver $declared = null,
	) {
	}//end __construct()
}//end class
