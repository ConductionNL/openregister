<?php

/**
 * Unit tests for OrganisationDomain and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\OrganisationDomain;
use OCA\OpenRegister\Controller\Support\OrganisationGrants;
use OCA\OpenRegister\Controller\Support\OrganisationLifecycle;
use OCA\OpenRegister\Controller\Support\OrganisationTenants;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\OrganisationUsageServiceInterface;
use OCA\OpenRegister\Service\Organisation\PromotionServiceInterface;
use OCA\OpenRegister\Service\Rbac\GrantChangeAuditorInterface;
use OCA\OpenRegister\Service\TenantLifecycleServiceInterface;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 *
 * @covers \OCA\OpenRegister\Controller\Support\OrganisationDomain
 * @covers \OCA\OpenRegister\Controller\Support\OrganisationGrants
 * @covers \OCA\OpenRegister\Controller\Support\OrganisationLifecycle
 * @covers \OCA\OpenRegister\Controller\Support\OrganisationTenants
 */
class OrganisationDomainTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$organisationService = $this->double(OrganisationServiceInterface::class);
		$tenantLifecycle = $this->double(TenantLifecycleServiceInterface::class);
		$usageService = $this->double(OrganisationUsageServiceInterface::class);
		$grantAuditor = $this->double(GrantChangeAuditorInterface::class);
		$promotion = $this->double(PromotionServiceInterface::class);

		$services = new OrganisationDomain(
			tenants: new OrganisationTenants(
				lifecycle: new OrganisationLifecycle(
					organisationService: $organisationService,
					tenantLifecycle: $tenantLifecycle
				),
				usageService: $usageService
			),
			grants: new OrganisationGrants(
				grantAuditor: $grantAuditor,
				promotion: $promotion
			)
		);

		$this->assertSame($organisationService, $services->organisationService);
		$this->assertSame($tenantLifecycle, $services->tenantLifecycle);
		$this->assertSame($usageService, $services->usageService);
		$this->assertSame($grantAuditor, $services->grantAuditor);
		$this->assertSame($promotion, $services->promotion);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * The optional services default to null when their pairs leave them out.
	 *
	 * @return void
	 */
	public function testTheOptionalServicesDefaultToNull(): void {
		$organisationService = $this->double(OrganisationServiceInterface::class);
		$tenantLifecycle = $this->double(TenantLifecycleServiceInterface::class);
		$usageService = $this->double(OrganisationUsageServiceInterface::class);

		$services = new OrganisationDomain(
			tenants: new OrganisationTenants(
				lifecycle: new OrganisationLifecycle(
					organisationService: $organisationService,
					tenantLifecycle: $tenantLifecycle
				),
				usageService: $usageService
			),
			grants: new OrganisationGrants()
		);

		$this->assertNull($services->grantAuditor);
		$this->assertNull($services->promotion);
	}//end testTheOptionalServicesDefaultToNull()

	/**
	 * A test double of a class or interface; a final class is instantiated without its constructor.
	 *
	 * @param class-string $class The class or interface.
	 *
	 * @return object
	 */
	private function double(string $class): object {
		$reflection = new \ReflectionClass($class);
		if ($reflection->isFinal() === true && $reflection->isInterface() === false) {
			return $reflection->newInstanceWithoutConstructor();
		}

		return $this->createMock($class);
	}//end double()
}//end class
