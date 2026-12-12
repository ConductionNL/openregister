<?php

/**
 * LeanBootstrapTest: when the minimal bootstrap is wanted, how base.php is copied and where (ADR-015 rule 7).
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

use OCA\OpenRegister\Middleware\Support\LeanBootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Middleware\Support\LeanBootstrap
 */
class LeanBootstrapTest extends TestCase {

	private const BASE = "<?php\nrequire_once 'public/Constants.php';\nclass OC {\n"
		."\tpublic static function root(): string {\n\t\treturn substr(__DIR__, 0, -4);\n\t}\n}\n\nOC::init();\n";

	/**
	 * The environment switch read by wanted(), restored after each test.
	 *
	 * @var string|false
	 */
	private string|false $switch = false;

	/**
	 * Remember the environment switch.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->switch = getenv('OPENREGISTER_LEAN_BOOTSTRAP');
		putenv('OPENREGISTER_LEAN_BOOTSTRAP');
		unset($_SERVER['OPENREGISTER_LEAN_BOOTSTRAP']);
	}//end setUp()

	/**
	 * Restore the environment switch.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$restore = 'OPENREGISTER_LEAN_BOOTSTRAP';
		if ($this->switch !== false) {
			$restore .= '='.$this->switch;
		}

		putenv($restore);
		unset($_SERVER['OPENREGISTER_LEAN_BOOTSTRAP']);
	}//end tearDown()

	/**
	 * Config values, environment switch and the expected decision.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: bool}>
	 */
	public static function switches(): array {
		$on = ['openregister.lean_bootstrap' => true, 'installed' => true];
		return [
			'config on'                 => [$on, '', true],
			'config off'                => [['installed' => true], '', false],
			'environment on wins'       => [['installed' => true], 'on', true],
			'environment off wins'      => [$on, 'off', false],
			'unknown environment value' => [$on, 'yes', true],
			'not installed'             => [['openregister.lean_bootstrap' => true], 'on', false],
			'maintenance'               => [$on + ['maintenance' => true], 'on', false],
		];
	}//end switches()

	/**
	 * The environment switch overrides config.php; an uninstalled or maintenance instance is never served.
	 *
	 * @param array<string, mixed> $system  The config.php values.
	 * @param string               $switch  The OPENREGISTER_LEAN_BOOTSTRAP value, '' for unset.
	 * @param bool                 $wanted  The expected decision.
	 *
	 * @return void
	 */
	#[DataProvider('switches')]
	public function testWantedFollowsEnvironmentThenConfig(array $system, string $switch, bool $wanted): void {
		if ($switch !== '') {
			$_SERVER['OPENREGISTER_LEAN_BOOTSTRAP'] = $switch;
		}

		$read = static fn (string $key, mixed $default): mixed => ($system[$key] ?? $default);
		$this->assertSame($wanted, LeanBootstrap::wanted(systemValue: $read));
	}//end testWantedFollowsEnvironmentThenConfig()

	/**
	 * The copy drops the closing init call and pins the paths base.php derives from its own location.
	 *
	 * @return void
	 */
	public function testSourceWithoutInitDropsTheInitCallAndPinsPaths(): void {
		$copy = LeanBootstrap::sourceWithoutInit(source: self::BASE, root: '/srv/nextcloud');

		$this->assertIsString($copy);
		$this->assertStringNotContainsString('OC::init();', $copy);
		$this->assertStringNotContainsString('__DIR__', $copy);
		$this->assertStringContainsString("substr('/srv/nextcloud/lib', 0, -4)", $copy);
		$this->assertStringContainsString("require_once '/srv/nextcloud/lib/public/Constants.php';", $copy);
		$this->assertStringContainsString('class OC {', $copy);
	}//end testSourceWithoutInitDropsTheInitCallAndPinsPaths()

	/**
	 * A base.php that does not end in the init call is refused, so a changed Nextcloud falls back.
	 *
	 * @return void
	 */
	public function testSourceWithoutInitRefusesAnotherEnding(): void {
		$this->assertNull(LeanBootstrap::sourceWithoutInit(source: "<?php\nclass OC {}\n", root: '/srv/nextcloud'));
		$this->assertNull(
			LeanBootstrap::sourceWithoutInit(source: self::BASE."OC::handleRequest();\n", root: '/srv/nextcloud')
		);
	}//end testSourceWithoutInitRefusesAnotherEnding()

	/**
	 * Code is only loaded from a directory the process user owns and nobody else can write.
	 *
	 * @return void
	 */
	public function testPrivateDirectoryNeedsOwnerAndNoGroupOrOtherWrite(): void {
		$dir = sys_get_temp_dir().'/lean-bootstrap-test-'.bin2hex(random_bytes(4));
		mkdir($dir, 0700);
		$uid = (int)fileowner($dir);

		try {
			$this->assertTrue(LeanBootstrap::isPrivateDirectory(dir: $dir, uid: $uid));
			$this->assertFalse(LeanBootstrap::isPrivateDirectory(dir: $dir, uid: ($uid + 1)));
			$this->assertFalse(LeanBootstrap::isPrivateDirectory(dir: $dir, uid: -1));

			chmod($dir, 0770);
			$this->assertFalse(LeanBootstrap::isPrivateDirectory(dir: $dir, uid: $uid));
			chmod($dir, 0707);
			$this->assertFalse(LeanBootstrap::isPrivateDirectory(dir: $dir, uid: $uid));
			$this->assertFalse(LeanBootstrap::isPrivateDirectory(dir: $dir.'/missing', uid: $uid));
		} finally {
			rmdir($dir);
		}
	}//end testPrivateDirectoryNeedsOwnerAndNoGroupOrOtherWrite()
}//end class
