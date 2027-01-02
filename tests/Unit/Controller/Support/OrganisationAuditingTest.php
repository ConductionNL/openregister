<?php

/**
 * Unit tests for OrganisationAuditing and OrganisationDomain: the bundles the organisation API reads from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\OrganisationAuditing;
use OCA\OpenRegister\Controller\Support\OrganisationDomain;
use OCA\OpenRegister\Service\Organisation\OrganisationEditAuditorInterface;
use OCA\OpenRegister\Service\Organisation\PromotionServiceInterface;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\OrganisationUsageServiceInterface;
use OCA\OpenRegister\Service\Rbac\GrantChangeAuditorInterface;
use OCA\OpenRegister\Service\TenantLifecycleServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The auditing bundle carries both auditors; the domain bundle carries the domain services.
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md
 */
#[CoversClass(OrganisationAuditing::class)]
#[CoversClass(OrganisationDomain::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class OrganisationAuditingTest extends TestCase {

	/**
	 * Both auditors are the ones given, and both are absent by default.
	 *
	 * @return void
	 */
	public function testTheAuditingBundleCarriesBothAuditors(): void {
		$lifecycle = $this->createMock(OrganisationEditAuditorInterface::class);
		$grants    = $this->createMock(GrantChangeAuditorInterface::class);

		$auditing = new OrganisationAuditing(lifecycleAuditor: $lifecycle, grantAuditor: $grants);
		$empty    = new OrganisationAuditing();

		$this->assertSame($lifecycle, $auditing->lifecycleAuditor);
		$this->assertSame($grants, $auditing->grantAuditor);
		$this->assertNull($empty->lifecycleAuditor);
		$this->assertNull($empty->grantAuditor);
	}//end testTheAuditingBundleCarriesBothAuditors()

	/**
	 * The domain bundle keeps its services, with promotion optional.
	 *
	 * @return void
	 */
	public function testTheDomainBundleKeepsItsServices(): void {
		$organisations = $this->createMock(OrganisationServiceInterface::class);
		$lifecycle     = $this->createMock(TenantLifecycleServiceInterface::class);
		$usage         = $this->createMock(OrganisationUsageServiceInterface::class);
		$promotion     = $this->createMock(PromotionServiceInterface::class);

		$domain = new OrganisationDomain(organisationService: $organisations, tenantLifecycle: $lifecycle, usageService: $usage, promotion: $promotion);

		$this->assertSame($organisations, $domain->organisationService);
		$this->assertSame($lifecycle, $domain->tenantLifecycle);
		$this->assertSame($usage, $domain->usageService);
		$this->assertSame($promotion, $domain->promotion);
		$this->assertNull((new OrganisationDomain(organisationService: $organisations, tenantLifecycle: $lifecycle, usageService: $usage))->promotion);
	}//end testTheDomainBundleKeepsItsServices()
}//end class
