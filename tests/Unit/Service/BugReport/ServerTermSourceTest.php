<?php

/**
 * Tests for ServerTermSource.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\BugReport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\BugReport;

use OCA\OpenRegister\Service\BugReport\ServerTermSource;
use OCP\IConfig;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */
#[CoversClass(ServerTermSource::class)]
final class ServerTermSourceTest extends TestCase {

	/**
	 * The source over a user manager that knows alice and a fixed data directory.
	 *
	 * @return ServerTermSource The source
	 */
	private function source(): ServerTermSource {
		$users = $this->createMock(type: IUserManager::class);
		$users->method('getDisplayName')->willReturnMap([['alice', 'Alice Admin'], ['ghost', null]]);
		$config = $this->createMock(type: IConfig::class);
		$config->method('getSystemValueString')->willReturn('/srv/data');

		return new ServerTermSource(userManager: $users, config: $config);
	}//end source()

	/**
	 * A known user gives the uid and the display name.
	 *
	 * @return void
	 */
	public function testAKnownUserGivesUidAndDisplayName(): void {
		$this->assertSame(['alice', 'Alice Admin'], $this->source()->userNames(uid: 'alice'));
	}//end testAKnownUserGivesUidAndDisplayName()

	/**
	 * A user without a display name gives the uid alone.
	 *
	 * @return void
	 */
	public function testAUserWithoutADisplayNameGivesTheUidOnly(): void {
		$this->assertSame(['ghost'], $this->source()->userNames(uid: 'ghost'));
	}//end testAUserWithoutADisplayNameGivesTheUidOnly()

	/**
	 * An empty uid and the system marker give no names.
	 *
	 * @return void
	 */
	public function testEmptyAndSystemUidsGiveNoNames(): void {
		$this->assertSame([], $this->source()->userNames(uid: ''));
		$this->assertSame([], $this->source()->userNames(uid: '--'));
	}//end testEmptyAndSystemUidsGiveNoNames()

	/**
	 * The data directory comes from the system config.
	 *
	 * @return void
	 */
	public function testTheDataDirectoryComesFromConfig(): void {
		$this->assertSame('/srv/data', $this->source()->dataDirectory());
	}//end testTheDataDirectoryComesFromConfig()
}//end class
