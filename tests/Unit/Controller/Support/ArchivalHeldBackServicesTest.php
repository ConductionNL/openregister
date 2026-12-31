<?php

/**
 * Unit tests for ArchivalHeldBackServices and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ArchivalHeldBackCaller;
use OCA\OpenRegister\Controller\Support\ArchivalHeldBackRecords;
use OCA\OpenRegister\Controller\Support\ArchivalHeldBackServices;
use OCA\OpenRegister\Service\Archival\DestructionDryRun;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ArchivalHeldBackCaller::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ArchivalHeldBackRecords::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ArchivalHeldBackServices::class)]
class ArchivalHeldBackServicesTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$userSession = $this->double(IUserSession::class);
		$groupManager = $this->double(IGroupManager::class);
		$dryRun = $this->double(DestructionDryRun::class);
		$l10n = $this->double(IL10N::class);

		$services = new ArchivalHeldBackServices(
			caller: new ArchivalHeldBackCaller(
				userSession: $userSession,
				groupManager: $groupManager
			),
			records: new ArchivalHeldBackRecords(
				dryRun: $dryRun,
				l10n: $l10n
			)
		);

		$this->assertSame($userSession, $services->userSession);
		$this->assertSame($groupManager, $services->groupManager);
		$this->assertSame($dryRun, $services->dryRun);
		$this->assertSame($l10n, $services->l10n);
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
