<?php

/**
 * Unit tests for HardeningHeldGrantServices and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\HardeningAdministrator;
use OCA\OpenRegister\Controller\Support\HardeningHeldGrantServices;
use OCA\OpenRegister\Controller\Support\HardeningHeldGrants;
use OCA\OpenRegister\Controller\Support\HeldGrantApplier;
use OCA\OpenRegister\Service\Hardening\ElevationServiceInterface;
use OCA\OpenRegister\Service\Hardening\GrantHold;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\HardeningAdministrator::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\HardeningHeldGrantServices::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\HardeningHeldGrants::class)]
class HardeningHeldGrantServicesTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$holds = $this->double(GrantHold::class);
		$applier = $this->double(HeldGrantApplier::class);
		$userSession = $this->double(IUserSession::class);
		$elevation = $this->double(ElevationServiceInterface::class);

		$services = new HardeningHeldGrantServices(
			grants: new HardeningHeldGrants(
				holds: $holds,
				applier: $applier
			),
			admin: new HardeningAdministrator(
				userSession: $userSession,
				elevation: $elevation
			)
		);

		$this->assertSame($holds, $services->holds);
		$this->assertSame($applier, $services->applier);
		$this->assertSame($userSession, $services->userSession);
		$this->assertSame($elevation, $services->elevation);
	}//end testEveryServiceIsReachableUnderItsName()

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
