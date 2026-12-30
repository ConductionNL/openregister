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
use OCA\OpenRegister\Middleware\Support\LeanServerRoot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Middleware\Support\LeanBoot::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\LeanPreflight::class)]
#[CoversClass(\OCA\OpenRegister\Middleware\Support\LeanServerRoot::class)]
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

	/**
	 * Every OC::$SERVERROOT, also written \OC:: or spaced, becomes the root; other OC references and strings stay.
	 *
	 * @return void
	 */
	public function testWithServerRootWritesTheRootOut(): void {
		$source = "<?php\n\$CONFIG = ['a' => OC::\$SERVERROOT . '/apps', 'b' => \\OC :: \$SERVERROOT, "
			. "'c' => 'OC::\$SERVERROOT', 'd' => OC::\$WEBROOT];\n";

		$rendered = LeanServerRoot::writeOut(source: $source, root: '/var/www/html');

		$this->assertSame(
			"<?php\n\$CONFIG = ['a' => '/var/www/html' . '/apps', 'b' => '/var/www/html', "
			. "'c' => 'OC::\$SERVERROOT', 'd' => OC::\$WEBROOT];\n",
			$rendered
		);
		$this->assertNull(LeanServerRoot::writeOut(source: "<?php\n\$CONFIG = ['x' => OC::\$WEBROOT];\n", root: '/r'));
	}//end testWithServerRootWritesTheRootOut()

	/**
	 * An OC that no `::` follows, here before a comma and at the very end, is left as it is.
	 *
	 * @return void
	 */
	public function testAnOcWithoutDoubleColonStays(): void {
		$rendered = LeanServerRoot::writeOut(source: "<?php\n\$CONFIG = ['x' => OC, 'y' => OC::\$SERVERROOT];\nOC", root: '/r');

		$this->assertSame("<?php\n\$CONFIG = ['x' => OC, 'y' => '/r'];\nOC", $rendered);
	}//end testAnOcWithoutDoubleColonStays()

	/**
	 * The official image's apps.config.php is read from a copy in the data directory, with the real root.
	 *
	 * @return void
	 */
	public function testRelocatedConfigReadsTheOfficialAppsConfig(): void {
		$root = sys_get_temp_dir() . '/or-lean-root-' . bin2hex(random_bytes(4));
		mkdir($root . '/config', 0700, true);
		mkdir($root . '/data', 0700, true);
		$file = $root . '/config/apps.config.php';
		file_put_contents(
			$file,
			"<?php\n\$CONFIG = array('apps_paths' => array(0 => array('path' => OC::\$SERVERROOT.'/custom_apps', "
			. "'url' => '/custom_apps', 'writable' => true)));\n"
		);

		try {
			$values = (new LeanServerRoot(root: $root))->read(file: $file, config: ['datadirectory' => $root . '/data']);
			$copies = (array)glob($root . '/data/openregister_lean/config-*.php');
		} finally {
			array_map('unlink', array_merge((array)glob($root . '/data/openregister_lean/*'), [$file]));
			@rmdir($root . '/data/openregister_lean');
			rmdir($root . '/data');
			rmdir($root . '/config');
			rmdir($root);
		}

		$this->assertSame(
			['apps_paths' => [['path' => realpath(sys_get_temp_dir()) . substr($root, strlen(sys_get_temp_dir())) . '/custom_apps', 'url' => '/custom_apps', 'writable' => true]]],
			$values
		);
		$this->assertCount(1, $copies);
	}//end testRelocatedConfigReadsTheOfficialAppsConfig()

	/**
	 * A file without OC::$SERVERROOT, or a data directory that cannot be written, gives no second reading.
	 *
	 * @return void
	 */
	public function testRelocatedConfigGivesUpWhenItCannotHelp(): void {
		$root = sys_get_temp_dir() . '/or-lean-root-' . bin2hex(random_bytes(4));
		mkdir($root . '/config', 0700, true);
		$plain  = $root . '/config/plain.config.php';
		$needed = $root . '/config/apps.config.php';
		file_put_contents($plain, "<?php\n\$CONFIG = ['x' => \\OCA\\NoSuchApp\\Root::\$PATH];\n");
		file_put_contents($needed, "<?php\n\$CONFIG = ['x' => OC::\$SERVERROOT];\n");

		try {
			$plainValues  = (new LeanServerRoot(root: $root))->read(file: $plain, config: ['datadirectory' => $root . '/data']);
			$neededValues = (new LeanServerRoot(root: $root))->read(file: $needed, config: ['datadirectory' => '/proc/no-such-dir/data']);
		} finally {
			array_map('unlink', [$plain, $needed]);
			rmdir($root . '/config');
			rmdir($root);
		}

		$this->assertNull($plainValues);
		$this->assertNull($neededValues);
	}//end testRelocatedConfigGivesUpWhenItCannotHelp()
}//end class
