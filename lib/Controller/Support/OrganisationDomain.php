<?php

/**
 * OpenRegister organisation domain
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
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\OrganisationUsageServiceInterface;
use OCA\OpenRegister\Service\Rbac\GrantChangeAuditorInterface;
use OCA\OpenRegister\Service\TenantLifecycleServiceInterface;

/**
 * The domain services of the organisation API.
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md
 */
final class OrganisationDomain {

	/**
	 * Organisation service
	 *
	 * @var OrganisationServiceInterface
	 */
	public readonly OrganisationServiceInterface $organisationService;

	/**
	 * Lifecycle service
	 *
	 * @var TenantLifecycleServiceInterface
	 */
	public readonly TenantLifecycleServiceInterface $tenantLifecycle;

	/**
	 * Measures an organisation's usage
	 *
	 * @var OrganisationUsageServiceInterface
	 */
	public readonly OrganisationUsageServiceInterface $usageService;

	/**
	 * Records a change of who holds the special right
	 *
	 * @var GrantChangeAuditorInterface|null
	 */
	public readonly ?GrantChangeAuditorInterface $grantAuditor;

	/**
	 * Promotes configuration to the next OTAP environment. Null only in legacy fixtures.
	 *
	 * @var PromotionServiceInterface|null
	 */
	public readonly ?PromotionServiceInterface $promotion;

	/**
	 * Bundle the services.
	 *
	 * @param OrganisationTenants $tenants The organisation, lifecycle and usage services.
	 * @param OrganisationGrants  $grants  The grant auditor and the promotion service.
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function __construct(OrganisationTenants $tenants, OrganisationGrants $grants) {
		$this->organisationService = $tenants->lifecycle->organisationService;
		$this->tenantLifecycle     = $tenants->lifecycle->tenantLifecycle;
		$this->usageService        = $tenants->usageService;
		$this->grantAuditor        = $grants->grantAuditor;
		$this->promotion           = $grants->promotion;
	}//end __construct()
}//end class
