<?php

/**
 * LeanEntryTest: the lean entry finds the Nextcloud root and its config directory (ADR-015).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Middleware\Support\LeanEntry;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Middleware\Support\LeanEntry
 */
class LeanEntryTest extends TestCase {

	/**
	 * A temporary tree: <tmp>/nc/lib/base.php and <tmp>/nc/apps/openregister.
	 *
	 * @var string
	 */
	private string $tmp = '';

	/**
	 * The environment as it was before the test.
	 *
	 * @var array<string, string|false>
	 */
	private array $env = [];

	/**
	 * Build the tree and save the environment.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->tmp = sys_get_temp_dir() . '/lean-entry-' . bin2hex(random_bytes(4));
		mkdir($this->tmp . '/nc/lib', 0777, true);
		mkdir($this->tmp . '/nc/apps/openregister', 0777, true);
		touch($this->tmp . '/nc/lib/base.php');
		foreach (['NEXTCLOUD_ROOT', 'NEXTCLOUD_CONFIG_DIR'] as $name) {
			$this->env[$name] = getenv($name);
			putenv($name);
		}
	}//end setUp()

	/**
	 * Remove the tree and restore the environment.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->env as $name => $value) {
			putenv($value === false ? $name : $name . '=' . $value);
		}

		unlink($this->tmp . '/nc/lib/base.php');
		rmdir($this->tmp . '/nc/apps/openregister');
		rmdir($this->tmp . '/nc/apps');
		rmdir($this->tmp . '/nc/lib');
		rmdir($this->tmp . '/nc');
		rmdir($this->tmp);
	}//end tearDown()

	/**
	 * Without NEXTCLOUD_ROOT the nearest parent that holds lib/base.php is the root.
	 *
	 * @return void
	 */
	public function testRootIsFoundAmongTheParents(): void {
		self::assertSame($this->tmp . '/nc', LeanEntry::nextcloudRoot(appDir: $this->tmp . '/nc/apps/openregister'));
	}//end testRootIsFoundAmongTheParents()

	/**
	 * NEXTCLOUD_ROOT wins when it holds Nextcloud, without its trailing slash.
	 *
	 * @return void
	 */
	public function testEnvironmentRootWins(): void {
		putenv('NEXTCLOUD_ROOT=' . $this->tmp . '/nc/');

		self::assertSame($this->tmp . '/nc', LeanEntry::nextcloudRoot(appDir: '/nowhere/apps/openregister'));
	}//end testEnvironmentRootWins()

	/**
	 * A NEXTCLOUD_ROOT without Nextcloud is ignored, and no root at all is null.
	 *
	 * @return void
	 */
	public function testNoRootIsNull(): void {
		putenv('NEXTCLOUD_ROOT=' . $this->tmp . '/nc/apps');

		self::assertSame($this->tmp . '/nc', LeanEntry::nextcloudRoot(appDir: $this->tmp . '/nc/apps/openregister'));
		self::assertNull(LeanEntry::nextcloudRoot(appDir: $this->tmp . '/a/b/c/d/e'));
	}//end testNoRootIsNull()

	/**
	 * The config directory is the root's config/ unless NEXTCLOUD_CONFIG_DIR names one.
	 *
	 * @return void
	 */
	public function testConfigDir(): void {
		self::assertSame('/nc/config/', LeanEntry::configDir(root: '/nc'));

		putenv('NEXTCLOUD_CONFIG_DIR=/etc/nextcloud/');
		self::assertSame('/etc/nextcloud/', LeanEntry::configDir(root: '/nc'));

		putenv('NEXTCLOUD_CONFIG_DIR=');
		self::assertSame('/nc/config/', LeanEntry::configDir(root: '/nc'));
	}//end testConfigDir()

	/**
	 * A failed boot is raised as a warning with display_errors off, so it is logged and never echoed into
	 * the response, and display_errors is restored afterwards.
	 *
	 * @return void
	 */
	public function testBootFailureIsLoggedNotDisplayed(): void {
		$before = ini_get('display_errors');
		ini_set('display_errors', '1');
		$seen = [];
		set_error_handler(
			static function (int $level, string $message) use (&$seen): bool {
				$seen[] = [$level, $message, ini_get('display_errors')];
				return true;
			}
		);
		try {
			LeanEntry::logBootFailure(exception: new \RuntimeException('database unreachable'));
		} finally {
			restore_error_handler();
			$after = ini_get('display_errors');
			ini_set('display_errors', (string) $before);
		}

		self::assertSame([[E_USER_WARNING, 'OpenRegister lean boot failed: database unreachable', '0']], $seen);
		self::assertSame('1', $after);
	}//end testBootFailureIsLoggedNotDisplayed()
}//end class
