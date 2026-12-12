<?php

/**
 * LeanBootTest: how the minimal boot loads Nextcloud's OC class without running init() (ADR-015 Rule 2a).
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

use OCA\OpenRegister\Middleware\Support\LeanBoot;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Middleware\Support\LeanBoot
 * @uses \OCA\OpenRegister\Middleware\Support\LeanPreflight
 */
class LeanBootTest extends TestCase {

	private const BASE = "<?php\nclass OC {\n\tpublic static function init(): void {\n\t}\n}\n\nOC::init();\n";

	/**
	 * Stripping removes exactly the trailing init call.
	 *
	 * @return void
	 */
	public function testStripRemovesOnlyTheTrailingInit(): void {
		$stripped = LeanBoot::strip(source: self::BASE);
		$this->assertStringNotContainsString('OC::init();', $stripped);
		$this->assertStringContainsString('public static function init(): void', $stripped);
		$this->assertStringStartsWith("<?php\nclass OC {", $stripped);
	}//end testStripRemovesOnlyTheTrailingInit()

	/**
	 * The copy is written once into the data directory, with __DIR__ and relative includes pointing at the
	 * real lib/, and loaded without running the init call.
	 *
	 * @return void
	 */
	public function testLoadsTheCopyWithoutRunningInit(): void {
		$root  = sys_get_temp_dir() . '/or-lean-root-' . bin2hex(random_bytes(4));
		$class = 'LeanBootFake' . bin2hex(random_bytes(4));
		mkdir($root . '/lib', 0700, true);
		mkdir($root . '/data', 0700, true);
		file_put_contents($root . '/lib/side.php', "<?php\n\$GLOBALS['leanBootSide'] = __FILE__;\n");
		$source = "<?php\nrequire_once 'side.php';\nclass " . $class . " {\n\tpublic const DIR = __DIR__;\n}\n\nOC::init();\n";

		$this->assertTrue(LeanBoot::loadOcClass(root: $root, request: ['config' => ['datadirectory' => $root . '/data'], 'baseSource' => $source]));
		$this->assertTrue(class_exists($class, false));
		$this->assertSame($root . '/lib', constant($class . '::DIR'));
		$this->assertSame($root . '/lib/side.php', $GLOBALS['leanBootSide']);
		$this->assertCount(1, (array)glob($root . '/data/openregister_lean/base-*.php'));
	}//end testLoadsTheCopyWithoutRunningInit()

	/**
	 * Without a writable data directory nothing is loaded and the caller boots normally.
	 *
	 * @return void
	 */
	public function testRefusesAnUnwritableDataDirectory(): void {
		$this->assertFalse(
			LeanBoot::loadOcClass(root: '/nonexistent-root', request: ['config' => ['datadirectory' => '/nonexistent-root/data'], 'baseSource' => self::BASE])
		);
	}//end testRefusesAnUnwritableDataDirectory()
}//end class
