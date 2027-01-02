<?php

/**
 * The unit suite measures coverage the same way in the container and in check:strict.
 *
 * Reads `phpunit-unit.xml` and `composer.json` and checks what the unit-test-coverage spec
 * says about report formats, the pipeline step that runs the tests, and which files count.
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

use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

class UnitCoverageConfigurationTest extends TestCase {

	/**
	 * The parsed `phpunit-unit.xml`.
	 *
	 * @return SimpleXMLElement The unit suite configuration.
	 */
	private static function configuration(): SimpleXMLElement {
		return new SimpleXMLElement((string)file_get_contents(dirname(__DIR__, 3).'/phpunit-unit.xml'));
	}//end configuration()

	/**
	 * The scripts of `composer.json`.
	 *
	 * @return array<string, string|list<string>> The script name and its command.
	 */
	private static function scripts(): array {
		$composer = json_decode((string)file_get_contents(dirname(__DIR__, 3).'/composer.json'), true);
		return $composer['scripts'];
	}//end scripts()

	/**
	 * The files and folders the unit suite leaves out of coverage.
	 *
	 * @return list<string> The excluded paths, relative to the app root.
	 */
	private static function excluded(): array {
		$excluded = [];
		foreach (self::configuration()->source->exclude->children() as $entry) {
			$excluded[] = trim((string)$entry);
		}

		sort($excluded);
		return $excluded;
	}//end excluded()

	/**
	 * Coverage is written as Clover XML, HTML and text on stdout.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-coverage-reports-are-generated-in-multiple-formats
	 *
	 * @return void
	 */
	public function testCoverageIsReportedInThreeFormats(): void {
		$report = self::configuration()->coverage->report;
		$this->assertSame('coverage/clover.xml', (string)$report->clover['outputFile']);
		$this->assertSame('coverage/html', (string)$report->html['outputDirectory']);
		$this->assertSame('php://stdout', (string)$report->text['outputFile']);

		$command = (string)self::scripts()['test:coverage'];
		$this->assertStringContainsString('--coverage-clover=coverage/clover.xml', $command);
		$this->assertStringContainsString('--coverage-html=coverage/html', $command);
	}//end testCoverageIsReportedInThreeFormats()

	/**
	 * The check:strict pipeline reaches a step that runs every unit test.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-all-unit-tests-pass-in-check-strict-pipeline
	 *
	 * @return void
	 */
	public function testCheckStrictEndsWithTheStepThatRunsTheTests(): void {
		$strict = (string)self::scripts()['check:strict'];
		$this->assertMatchesRegularExpression('/for CMD in [^;]*\btest:all;/', $strict);
		$this->assertSame('./vendor/bin/phpunit --colors=always', self::scripts()['test:all']);
		$this->assertSame('tests/Unit', trim((string)self::configuration()->testsuites->testsuite->directory));
	}//end testCheckStrictEndsWithTheStepThatRunsTheTests()

	/**
	 * Only the migrations, the application bootstrap and the contracts are left out of coverage.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-only-migration-directory-remains-excluded
	 *
	 * @return void
	 */
	public function testOnlyMigrationsBootstrapAndContractsAreExcluded(): void {
		$this->assertSame(['lib/AppInfo/Application.php', 'lib/Contract/', 'lib/Migration/'], self::excluded());
	}//end testOnlyMigrationsBootstrapAndContractsAreExcluded()

	/**
	 * The database handlers and the entity files are inside the measured source and not excluded.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-db-handler-tests-contribute-to-coverage
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-simple-entity-files-are-included-in-coverage
	 *
	 * @return void
	 */
	public function testDatabaseHandlersAndEntitiesAreMeasured(): void {
		$this->assertSame('lib/', trim((string)self::configuration()->source->include->directory));

		$root = dirname(__DIR__, 3).'/';
		$paths = ['lib/Db/MagicMapper/MagicRbacHandler.php', 'lib/Db/Register.php', 'lib/Db/Schema.php', 'lib/Db/ObjectEntity.php'];
		foreach ($paths as $path) {
			$this->assertFileExists($root.$path);
			foreach (self::excluded() as $excluded) {
				$this->assertStringStartsNotWith($excluded, $path, $path.' is excluded from coverage by '.$excluded);
			}
		}
	}//end testDatabaseHandlersAndEntitiesAreMeasured()
	/**
	 * The configuration file this PHPUnit run was started with, else the default `phpunit.xml`.
	 *
	 * A child run must boot the way its parent does: the parent's bootstrap is the one that works
	 * where the suite runs, which is not always the one `phpunit-unit.xml` names.
	 *
	 * @return string The path of the configuration file.
	 */
	private static function runningConfigurationFile(): string {
		$root = dirname(__DIR__, 3);
		$arguments = ($_SERVER['argv'] ?? []);
		foreach ($arguments as $position => $argument) {
			if (($argument === '-c' || $argument === '--configuration') && isset($arguments[($position + 1)]) === true) {
				return (string)realpath($arguments[($position + 1)]);
			}

			if (str_starts_with((string)$argument, '--configuration=') === true) {
				return (string)realpath(substr((string)$argument, strlen('--configuration=')));
			}
		}

		return $root.'/phpunit.xml';
	}//end runningConfigurationFile()

	/**
	 * Runs PHPUnit in a child process with the same PHP binary.
	 *
	 * The child boots without Nextcloud: where the suite runs from a copy of the app (the Newman job)
	 * a booted server also autoloads the installed app's tests, so a test class is declared twice.
	 *
	 * @param list<string> $arguments The PHP options followed by the PHPUnit arguments.
	 *
	 * @return array{0: int, 1: string} The exit code and the combined output.
	 */
	private static function runPhpunit(array $arguments): array {
		$root = dirname(__DIR__, 3);
		$command = array_merge([PHP_BINARY], $arguments);
		$environment = array_merge(getenv(), ['OPENREGISTER_TEST_SKIP_NC' => '1']);
		$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $root, $environment);
		$output = (string)stream_get_contents($pipes[1]);
		fclose($pipes[1]);
		return [proc_close($process), $output];
	}//end runPhpunit()

	/**
	 * A copy of `phpunit-unit.xml` over one test folder that measures one source file, without the HTML and text reports.
	 *
	 * The bootstrap and the PHP settings stay as the real configuration has them, so the child run
	 * starts the way `composer test:coverage` does; the suite is narrowed so it runs in seconds.
	 *
	 * @param string $testDirectory The test folder to run, relative to the app root.
	 * @param string $sourceFile    The file to measure, relative to the app root.
	 *
	 * @return string The path of the written configuration.
	 */
	private static function configurationMeasuring(string $testDirectory, string $sourceFile): string {
		$root = dirname(__DIR__, 3);
		$config = new SimpleXMLElement((string)file_get_contents(self::runningConfigurationFile()));
		$config['bootstrap'] = $root.'/'.$config['bootstrap'];
		$config['cacheDirectory'] = sys_get_temp_dir().'/or-coverage-cache-'.getmypid();
		// A sharded run lists its tests as files; drop them so the folder below is the only thing the suite holds.
		unset($config->testsuites->testsuite->file, $config->testsuites->testsuite->directory);
		$config->testsuites->testsuite->addChild('directory', $root.'/'.$testDirectory);
		unset($config->source->exclude, $config->coverage);
		unset($config->source->include->directory);
		$config->source->include->addChild('file', $root.'/'.$sourceFile);

		// Beside the source configuration, so its relative paths (a test file named by the CI run) still resolve.
		$path = dirname(self::runningConfigurationFile()).'/.or-phpunit-coverage-'.getmypid().'.xml';
		file_put_contents($path, $config->asXML());
		return $path;
	}//end configurationMeasuring()

	/**
	 * PCOV writes a Clover report with line-level data for the measured lib file.
	 *
	 * Runs the entity tests of `Register` under PCOV, as the spec's command does, and reads the
	 * report: the file is listed and at least one of its statements has a hit count.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-coverage-measurement-with-pcov
	 *
	 * @return void
	 */
	public function testPcovWritesLineLevelCloverCoverage(): void {
		if (extension_loaded('pcov') === false) {
			$this->markTestSkipped('PCOV is not installed for '.PHP_BINARY.'.');
		}

		$root = dirname(__DIR__, 3);
		$clover = sys_get_temp_dir().'/or-clover-'.getmypid().'.xml';
		$config = self::configurationMeasuring('tests/Unit/Db', 'lib/Db/Register.php');
		[$exitCode, $output] = self::runPhpunit([
			'-d', 'pcov.enabled=1',
			'-d', 'pcov.directory='.$root.'/lib',
			$root.'/vendor/bin/phpunit', '-c', $config, '--no-progress',
			'--filter', '/\\\\Db\\\\RegisterTest::/',
			'--coverage-clover='.$clover,
		]);
		unlink($config);
		$this->assertSame(0, $exitCode, $output);
		$this->assertFileExists($clover);

		$report = new SimpleXMLElement((string)file_get_contents($clover));
		unlink($clover);
		$files = $report->xpath('//file[@name="'.$root.'/lib/Db/Register.php"]');
		$this->assertCount(1, $files, 'lib/Db/Register.php is missing from the Clover report.');

		$hits = $files[0]->xpath('line[@type="stmt"][@count>0]');
		$this->assertNotEmpty($hits, 'The Clover report has no covered statement line for lib/Db/Register.php.');
	}//end testPcovWritesLineLevelCloverCoverage()

	/**
	 * A filter on the test class name runs only that class's tests.
	 *
	 * Runs the database tests with `--filter` on `RegisterTest` and reads the JUnit log: every test
	 * that ran belongs to that class, and the other classes of the folder did not run.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-specific-tests-can-be-filtered
	 *
	 * @return void
	 */
	public function testFilterRunsOnlyTheNamedTestClass(): void {
		$root = dirname(__DIR__, 3);
		$junit = sys_get_temp_dir().'/or-junit-'.getmypid().'.xml';
		$config = self::configurationMeasuring('tests/Unit/Db', 'lib/Db/Register.php');
		[$exitCode, $output] = self::runPhpunit([
			$root.'/vendor/bin/phpunit', '-c', $config, '--no-coverage', '--no-progress',
			'--filter', '/\\\\Db\\\\RegisterTest::/', '--log-junit', $junit,
		]);
		unlink($config);
		$this->assertSame(0, $exitCode, $output);

		$log = new SimpleXMLElement((string)file_get_contents($junit));
		unlink($junit);
		$classes = [];
		foreach ($log->xpath('//testcase') as $testcase) {
			$classes[] = (string)$testcase['class'];
		}

		$this->assertNotEmpty($classes, 'The filter ran no test: '.$output);
		$this->assertSame(['OCA\\OpenRegister\\Tests\\Unit\\Db\\RegisterTest'], array_values(array_unique($classes)));
	}//end testFilterRunsOnlyTheNamedTestClass()
}//end class