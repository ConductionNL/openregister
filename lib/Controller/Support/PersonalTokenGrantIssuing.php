<?php

/**
 * OpenRegister PersonalTokenGrantsController: issuing a grant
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
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use OCA\OpenRegister\Service\Rbac\TokenGrantValidator;

/**
 * Refuses a grant that cannot be issued, against the verbs this instance knows.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class PersonalTokenGrantIssuing {
	/**
	 * Bundle the services.
	 *
	 * @param TokenGrantValidator          $validator Refuses a grant that cannot be issued.
	 * @param PermissionCatalogueInterface $catalogue The verbs this instance knows.
	 */
	public function __construct(
		public readonly TokenGrantValidator $validator,
		public readonly PermissionCatalogueInterface $catalogue,
	) {
	}//end __construct()
}//end class
