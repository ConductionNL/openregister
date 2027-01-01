<?php

/**
 * Unit tests for the DsarGuards value object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\Archival\ArchivalRetentionGuard;
use OCA\OpenRegister\Service\DsarGuards;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The guards a data subject access request consults. Every constructor argument is carried unchanged.
 */
#[CoversClass(DsarGuards::class)]
final class DsarGuardsValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$userSession = $this->createMock(IUserSession::class);
		$groupManager = $this->createMock(IGroupManager::class);
		$archivalGuard = $this->createMock(ArchivalRetentionGuard::class);

		$value = new DsarGuards(userSession: $userSession, groupManager: $groupManager, archivalGuard: $archivalGuard);

		$this->assertSame($userSession, $value->userSession);
		$this->assertSame($groupManager, $value->groupManager);
		$this->assertSame($archivalGuard, $value->archivalGuard);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
