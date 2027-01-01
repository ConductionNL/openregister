<?php

/**
 * LeanBaseCopyTest: how the lean entry loads Nextcloud's OC class without running init() (ADR-015 Rule 2a).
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

use OCA\OpenRegister\Middleware\Support\LeanBaseCopy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Middleware\Support\LeanBaseCopy::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\LeanPreflight::class)]
class LeanBaseCopyTest extends TestCase {

	private const BASE = "<?php\nclass OC {\n\tpublic static function init(): void {\n\t}\n}\n\nOC::init();\n";

	/**
	 * Stripping removes exactly the trailing init call.
	 *
	 * @return void
	 */
	public function testStripRemovesOnlyTheTrailingInit(): void {
		$stripped = LeanBaseCopy::strip(source: self::BASE);
		$this->assertStringNotContainsString(needle: 'OC::init();', haystack: $stripped);
		$this->assertStringContainsString(needle: 'public static function init(): void', haystack: $stripped);
		$this->assertStringStartsWith(prefix: "<?php\nclass OC {", string: $stripped);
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

		$this->assertTrue(condition: LeanBaseCopy::loadOcClass(root: $root, request: ['config' => ['datadirectory' => $root . '/data'], 'baseSource' => $source]));
		$this->assertTrue(condition: class_exists($class, false));
		$this->assertSame(expected: $root . '/lib', actual: constant($class . '::DIR'));
		$this->assertSame(expected: $root . '/lib/side.php', actual: $GLOBALS['leanBootSide']);
		$this->assertCount(expectedCount: 1, haystack: (array)glob($root . '/data/openregister_lean/base-*.php'));
	}//end testLoadsTheCopyWithoutRunningInit()

	/**
	 * Without a writable data directory nothing is loaded and the caller boots normally.
	 *
	 * @return void
	 */
	public function testRefusesAnUnwritableDataDirectory(): void {
		$this->assertFalse(
			condition: LeanBaseCopy::loadOcClass(root: '/nonexistent-root', request: ['config' => ['datadirectory' => '/nonexistent-root/data'], 'baseSource' => self::BASE])
		);
	}//end testRefusesAnUnwritableDataDirectory()

	/**
	 * The copy lands in a directory created on demand, and nothing is left beside it.
	 *
	 * @return void
	 */
	public function testWriteCopyCreatesTheDirectoryAndLeavesNoTemporaryFile(): void {
		$root = sys_get_temp_dir() . '/or-lean-copy-' . bin2hex(random_bytes(4));
		mkdir($root, 0700, true);
		$file = $root . '/openregister_lean/copy.php';

		try {
			$written = LeanBaseCopy::writeCopy(file: $file, content: "<?php\nreturn 1;\n");
			$content = (string)file_get_contents($file);
			$entries = (array)scandir($root . '/openregister_lean');
		} finally {
			array_map('unlink', (array)glob($root . '/openregister_lean/*'));
			rmdir($root . '/openregister_lean');
			rmdir($root);
		}

		$this->assertTrue(condition: $written);
		$this->assertSame(expected: "<?php\nreturn 1;\n", actual: $content);
		$this->assertSame(expected: ['.', '..', 'copy.php'], actual: array_values($entries));
	}//end testWriteCopyCreatesTheDirectoryAndLeavesNoTemporaryFile()

	/**
	 * A directory whose parent cannot be written is not created and nothing is written.
	 *
	 * @return void
	 */
	public function testWriteCopyRefusesADirectoryItCannotCreate(): void {
		$this->assertFalse(condition: LeanBaseCopy::writeCopy(file: '/proc/no-such-dir/openregister_lean/copy.php', content: 'x'));
		$this->assertDirectoryDoesNotExist(directory: '/proc/no-such-dir/openregister_lean');
	}//end testWriteCopyRefusesADirectoryItCannotCreate()
}//end class
