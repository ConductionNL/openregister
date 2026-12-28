<?php

/**
 * OpenRegister organisation tenants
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

use OCA\OpenRegister\Service\OrganisationUsageServiceInterface;

/**
 * The organisations, their tenant lifecycle and their usage.
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md
 */
final class OrganisationTenants {
	/**
	 * Bundle the services.
	 *
	 * @param OrganisationLifecycle             $lifecycle    The organisation service and the tenant lifecycle.
	 * @param OrganisationUsageServiceInterface $usageService Measures an organisation's usage
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function __construct(
		public readonly OrganisationLifecycle $lifecycle,
		public readonly OrganisationUsageServiceInterface $usageService,
	) {
	}//end __construct()
}//end class
