<?php

/**
 * Unit tests for ScopesControllerParts and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\ScopesAccess;
use OCA\OpenRegister\Controller\Support\ScopesControllerParts;
use OCA\OpenRegister\Controller\Support\ScopesControllerServices;
use OCA\OpenRegister\Controller\Support\ScopesLookups;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ScopesAccess::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ScopesControllerParts::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ScopesLookups::class)]
class ScopesControllerPartsTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$session = $this->double(ControllerSession::class);
		$permissionHandler = $this->double(PermissionHandlerInterface::class);
		$lookups = $this->double(ScopesControllerServices::class);
		$userManager = $this->double(IUserManager::class);

		$services = new ScopesControllerParts(
			access: new ScopesAccess(
				session: $session,
				permissionHandler: $permissionHandler
			),
			lookups: new ScopesLookups(
				services: $lookups,
				userManager: $userManager
			)
		);

		$this->assertSame($session, $services->session);
		$this->assertSame($permissionHandler, $services->permissionHandler);
		$this->assertSame($lookups, $services->services);
		$this->assertSame($userManager, $services->userManager);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * The optional services default to null when their pairs leave them out.
	 *
	 * @return void
	 */
	public function testTheOptionalServicesDefaultToNull(): void {
		$session = $this->double(ControllerSession::class);
		$permissionHandler = $this->double(PermissionHandlerInterface::class);
		$lookups = $this->double(ScopesControllerServices::class);

		$services = new ScopesControllerParts(
			access: new ScopesAccess(
				session: $session,
				permissionHandler: $permissionHandler
			),
			lookups: new ScopesLookups(
				services: $lookups
			)
		);

		$this->assertNull($services->userManager);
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
