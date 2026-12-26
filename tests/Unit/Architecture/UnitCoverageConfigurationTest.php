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
}//end class
