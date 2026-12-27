<?php

/**
 * Tests for the active-tenant switch watch of the register resolver.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/register-resolver-service/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Resolver;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Resolver\ActiveTenantWatch;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The watch reports a change only when a tenant was seen before and differs now.
 */
final class ActiveTenantWatchTest extends TestCase {

	/**
	 * The first look records; the same tenant is no change; another one is.
	 *
	 * @return void
	 */
	public function testReportsOnlyARealSwitch(): void {
		$service = $this->createMock(OrganisationService::class);
		$service->method('getActiveOrganisation')->willReturnOnConsecutiveCalls(
			$this->org(uuid: 'a'),
			$this->org(uuid: 'a'),
			$this->org(uuid: 'b'),
			null,
		);
		$watch = new ActiveTenantWatch(organisationService: $service, logger: new NullLogger());

		$this->assertFalse($watch->changed());
		$this->assertFalse($watch->changed());
		$this->assertTrue($watch->changed());
		$this->assertTrue($watch->changed());
	}//end testReportsOnlyARealSwitch()

	/**
	 * A failing tenant lookup is logged and is no change.
	 *
	 * @return void
	 */
	public function testFailingLookupIsNoChange(): void {
		$service = $this->createMock(OrganisationService::class);
		$service->method('getActiveOrganisation')->willReturnOnConsecutiveCalls(
			$this->org(uuid: 'a'),
			$this->throwException(new RuntimeException('no session')),
			$this->org(uuid: 'a'),
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug');
		$watch = new ActiveTenantWatch(organisationService: $service, logger: $logger);

		$this->assertFalse($watch->changed());
		$this->assertFalse($watch->changed());
		$this->assertFalse($watch->changed());
	}//end testFailingLookupIsNoChange()

	/**
	 * An organisation with the given uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return Organisation The organisation.
	 */
	private function org(string $uuid): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		return $organisation;
	}//end org()
}//end class
