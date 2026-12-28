<?php

/**
 * OpenRegister organisation lifecycle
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

use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\TenantLifecycleServiceInterface;

/**
 * The organisation service and the tenant lifecycle it drives.
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md
 */
final class OrganisationLifecycle {
	/**
	 * Bundle the services.
	 *
	 * @param OrganisationServiceInterface    $organisationService Organisation service
	 * @param TenantLifecycleServiceInterface $tenantLifecycle     Lifecycle service
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function __construct(
		public readonly OrganisationServiceInterface $organisationService,
		public readonly TenantLifecycleServiceInterface $tenantLifecycle,
	) {
	}//end __construct()
}//end class
