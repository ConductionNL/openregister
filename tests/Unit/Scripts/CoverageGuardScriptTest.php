<?php

/**
 * The coverage guard (`composer coverage:check` / `coverage:update`) holds the
 * committed `.coverage-baseline` floor: a drop fails, a rise passes, and
 * `--update-baseline` writes the new figure.
 *
 * The script reads `.coverage-baseline` from the directory above its own, so
 * each test runs a copy of it in a scratch tree with its own baseline file and
 * clover reports; the repository's baseline is never touched.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Scripts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Scripts;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Runs scripts/coverage-guard.php against scratch clover reports.
 */
#[CoversNothing]
class CoverageGuardScriptTest extends TestCase {

	/**
	 * The scratch tree: <root>/scripts/coverage-guard.php and <root>/.coverage-baseline.
	 *
	 * @var string
	 */
	private string $root = '';

	/**
	 * Copy the guard into a scratch tree.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->root = sys_get_temp_dir() . '/or-coverage-guard-' . bin2hex(random_bytes(4));
		mkdir($this->root . '/scripts', 0777, true);
		copy(dirname(__DIR__, 3) . '/scripts/coverage-guard.php', $this->root . '/scripts/coverage-guard.php');
	}//end setUp()

	/**
	 * Remove the scratch tree.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach (['scripts/coverage-guard.php', '.coverage-baseline', 'clover.xml'] as $file) {
			if (file_exists($this->root . '/' . $file) === true) {
				unlink($this->root . '/' . $file);
			}
		}

		rmdir($this->root . '/scripts');
		rmdir($this->root);
	}//end tearDown()

	/**
	 * Write the baseline and a clover report, run the guard, and answer its exit code and output.
	 *
	 * @param string $baseline The committed floor.
	 * @param array{0: int, 1: int} $counts Statements and covered statements.
	 * @param string $flags Extra flags.
	 *
	 * @return array{0: int, 1: string} The exit code and the output.
	 */
	private function guard(string $baseline, array $counts, string $flags = ''): array {
		file_put_contents($this->root . '/.coverage-baseline', $baseline . "\n");
		file_put_contents(
			$this->root . '/clover.xml',
			sprintf('<?xml version="1.0"?><coverage><project><metrics statements="%d" coveredstatements="%d"/></project></coverage>', $counts[0], $counts[1])
		);

		$output = [];
		$code   = 0;
		$cmd    = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($this->root . '/scripts/coverage-guard.php') . ' ' . escapeshellarg($this->root . '/clover.xml') . ' ' . $flags . ' 2>&1';
		exec($cmd, $output, $code);

		return [$code, implode("\n", $output)];
	}//end guard()

	/**
	 * Line coverage below the committed baseline exits 1 and says it dropped.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-coverage-gate-blocks-regression
	 */
	public function testADropBelowTheBaselineFails(): void {
		[$code, $output] = $this->guard('50.00', [1000, 450]);

		$this->assertSame(1, $code, $output);
		$this->assertStringContainsString('FAIL: coverage dropped by 5% below the committed floor.', $output);
	}//end testADropBelowTheBaselineFails()

	/**
	 * Line coverage above the committed baseline exits 0 and names the gain.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-coverage-gate-allows-improvement
	 */
	public function testARiseAboveTheBaselinePasses(): void {
		[$code, $output] = $this->guard('50.00', [1000, 550]);

		$this->assertSame(0, $code, $output);
		$this->assertStringContainsString('OK: coverage is 5% above the committed floor.', $output);
		$this->assertSame("50.00\n", file_get_contents($this->root . '/.coverage-baseline'), 'a plain check leaves the floor alone');
	}//end testARiseAboveTheBaselinePasses()

	/**
	 * After an improvement, --update-baseline writes the new figure.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-coverage-baseline-update-after-improvement
	 */
	public function testUpdateBaselineRecordsTheImprovedFigure(): void {
		[$code, $output] = $this->guard('50.00', [1000, 600], '--update-baseline');

		$this->assertSame(0, $code, $output);
		$this->assertSame("60.00\n", file_get_contents($this->root . '/.coverage-baseline'));
	}//end testUpdateBaselineRecordsTheImprovedFigure()

	/**
	 * Both PHPUnit configurations keep migrations and the Application bootstrap out of the measured source.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-excluded-directories-do-not-count-against-coverage
	 */
	public function testMigrationsAndTheApplicationAreOutsideTheMeasuredSource(): void {
		foreach (['phpunit.xml', 'phpunit-unit.xml'] as $config) {
			// Read as a string: Nextcloud's external entity loader refuses simplexml_load_file().
			$xml = simplexml_load_string((string) file_get_contents(dirname(__DIR__, 3) . '/' . $config));
			$this->assertNotFalse($xml, $config);

			$directories = array_map('strval', $xml->xpath('/phpunit/source/exclude/directory'));
			$files       = array_map('strval', $xml->xpath('/phpunit/source/exclude/file'));
			$this->assertContains('lib/Migration/', array_map(static fn (string $dir): string => rtrim($dir, '/') . '/', $directories), $config);
			$this->assertContains('lib/AppInfo/Application.php', $files, $config);
		}
	}//end testMigrationsAndTheApplicationAreOutsideTheMeasuredSource()
}//end class
