<?php

/**
 * The unit test conventions are checked by a test, not only written down.
 *
 * Scans every `*Test.php` under `tests/Unit` for four conventions of the unit-test-coverage
 * spec. A convention that older files still break has a baseline in
 * `fixtures/unit-test-conventions-baseline.json`: a new violation fails, and so does a baseline
 * entry that no longer breaks the rule, so the list only shrinks.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class UnitTestConventionsTest extends TestCase {

	/**
	 * Path segments whose files are fixtures or support code, not tests of a lib class.
	 *
	 * @var list<string>
	 */
	private const SUPPORT_SEGMENTS = ['Architecture', 'fixtures', 'Fixtures', 'Support', 'Harness', 'Golden'];

	/**
	 * Named PHPUnit arguments are what the spec forbids on these calls.
	 */
	private const NAMED_PHPUNIT_CALL =
		'/(?:->|::)(?:expects|method|willReturn\w*|willThrowException|with|assert\w+|expectException\w*)\(\s*[a-z]\w*\s*:(?!:)/';

	/**
	 * The test files and their source, read once per run.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $files = null;

	/**
	 * Every `*Test.php` under tests/Unit, keyed by its path relative to tests/Unit.
	 *
	 * @return array<string, string> The path and the file source.
	 */
	private static function testFiles(): array {
		if (self::$files !== null) {
			return self::$files;
		}

		$root = dirname(__DIR__);
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
		$files = [];
		foreach ($iterator as $file) {
			$path = $file->getPathname();
			if (str_ends_with($path, 'Test.php') === false) {
				continue;
			}

			$files[substr($path, (strlen($root) + 1))] = (string)file_get_contents($path);
		}

		ksort($files);
		self::$files = $files;
		return $files;
	}//end testFiles()

	/**
	 * Whether a path sits in a fixtures or support folder.
	 *
	 * @param string $relative The path relative to tests/Unit.
	 *
	 * @return bool True for fixtures and support code.
	 */
	private static function isSupport(string $relative): bool {
		return count(array_intersect(explode('/', $relative), self::SUPPORT_SEGMENTS)) > 0;
	}//end isSupport()

	/**
	 * The accepted violations of one rule.
	 *
	 * @param string $rule The rule key in the baseline file.
	 *
	 * @return list<string> The baseline entries.
	 */
	private static function baseline(string $rule): array {
		$data = json_decode((string)file_get_contents(__DIR__.'/fixtures/unit-test-conventions-baseline.json'), true);
		return $data[$rule] ?? [];
	}//end baseline()

	/**
	 * Fail on a violation that is new, or a baseline entry that is fixed and still listed.
	 *
	 * @param string       $rule       The rule key in the baseline file.
	 * @param list<string> $violations The violations found now.
	 *
	 * @return void
	 */
	private function assertOnlyBaselined(string $rule, array $violations): void {
		sort($violations);
		$accepted = self::baseline($rule);
		$this->assertSame([], array_values(array_diff($violations, $accepted)), 'New violation of the "'.$rule.'" convention.');
		$this->assertSame([], array_values(array_diff($accepted, $violations)), 'Fixed, so remove it from the baseline of "'.$rule.'".');
	}//end assertOnlyBaselined()

	/**
	 * No unit test boots the Nextcloud server.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-no-nextcloud-server-dependency-in-unit-tests
	 *
	 * @return void
	 */
	public function testNoUnitTestBootsTheNextcloudServer(): void {
		$violations = [];
		foreach (self::testFiles() as $path => $source) {
			if (self::isSupport($path) === true) {
				continue;
			}

			if (preg_match('/(?:require|include)(?:_once)?[^;]*lib\/base\.php|\\\\OC::\$server/', $source) === 1) {
				$violations[] = $path;
			}
		}

		$this->assertOnlyBaselined('server-dependency', $violations);
	}//end testNoUnitTestBootsTheNextcloudServer()

	/**
	 * PHPUnit assertion and mock calls take positional arguments.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-phpunit-api-calls-use-positional-parameters-only
	 *
	 * @return void
	 */
	public function testPhpunitCallsUsePositionalArguments(): void {
		$violations = [];
		foreach (self::testFiles() as $path => $source) {
			if (self::isSupport($path) === false && preg_match(self::NAMED_PHPUNIT_CALL, $source) === 1) {
				$violations[] = $path;
			}
		}

		$this->assertOnlyBaselined('named-phpunit-arguments', $violations);
	}//end testPhpunitCallsUsePositionalArguments()

	/**
	 * Test methods say what they check, in `test` plus a descriptive camel-case name.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-test-naming-is-descriptive-and-follows-convention
	 *
	 * @return void
	 */
	public function testTestMethodNamesDescribeTheCase(): void {
		$violations = [];
		foreach (self::testFiles() as $path => $source) {
			if (self::isSupport($path) === true || preg_match_all('/function\s+(test\w*)\s*\(/', $source, $found) === 0) {
				continue;
			}

			foreach ($found[1] as $name) {
				if (preg_match('/^test[A-Z][A-Za-z0-9_]{9,}$/', $name) !== 1) {
					$violations[] = $path.'::'.$name;
				}
			}
		}

		$this->assertOnlyBaselined('short-test-names', $violations);
	}//end testTestMethodNamesDescribeTheCase()

	/**
	 * A test sits in the folder that mirrors the source it tests.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-test-file-mirrors-source-file-path
	 *
	 * @return void
	 */
	public function testTestFolderMirrorsTheSourceFolder(): void {
		$lib = dirname(__DIR__, 3).'/lib/';
		$violations = [];
		foreach (array_keys(self::testFiles()) as $path) {
			$folder = dirname($path);
			if ($folder !== '.' && self::isSupport($path) === false && is_dir($lib.$folder) === false) {
				$violations[$folder] = $folder;
			}
		}

		$this->assertOnlyBaselined('folder-without-source', array_values($violations));
	}//end testTestFolderMirrorsTheSourceFolder()
}//end class
