<?php

/**
 * OpenRegister organisation grants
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

use OCA\OpenRegister\Service\Organisation\PromotionServiceInterface;
use OCA\OpenRegister\Service\Rbac\GrantChangeAuditorInterface;

/**
 * The optional grant-change auditor and promotion service of the organisation API.
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md
 */
final class OrganisationGrants {
	/**
	 * Bundle the services.
	 *
	 * @param GrantChangeAuditorInterface|null $grantAuditor Records a change of who holds the special right
	 * @param PromotionServiceInterface|null   $promotion    Promotes configuration to the next OTAP environment. Null only in legacy fixtures.
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function __construct(
		public readonly ?GrantChangeAuditorInterface $grantAuditor = null,
		public readonly ?PromotionServiceInterface $promotion = null,
	) {
	}//end __construct()
}//end class
