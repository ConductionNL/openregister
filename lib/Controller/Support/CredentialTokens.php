<?php

/**
 * OpenRegister credential domain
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

use OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\Credential\CredentialAppTokenServiceInterface;

/**
 * The domain services of the credential API.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialTokens {
	/**
	 * Bundle the services.
	 *
	 * @param CredentialAppTokenServiceInterface $tokenService        Per-app signing-secret registry + token verify.
	 * @param TenancyInterface                   $organisationService Organisation membership + admin authority resolution (Core's tenancy port).
	 * @param SharePrincipalsInterface           $shareDeriver        Validates share lists and derives the principal lists RBAC matches (Core's port).
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function __construct(
		public readonly CredentialAppTokenServiceInterface $tokenService,
		public readonly TenancyInterface $organisationService,
		public readonly SharePrincipalsInterface $shareDeriver,
	) {
	}//end __construct()
}//end class
