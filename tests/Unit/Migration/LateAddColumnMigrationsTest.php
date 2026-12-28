<?php

/**
 * Twelve migrations of November and December 2026 that add columns (and a few indexes) to
 * tables an earlier step created: processing log, email links, configurations, anonymisation
 * log, import previews, sources and sync records, flow timer events, entity relations,
 * timeline entries and calendar links.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261105160000;
use OCA\OpenRegister\Migration\Version1Date20261106100000;
use OCA\OpenRegister\Migration\Version1Date20261106140000;
use OCA\OpenRegister\Migration\Version1Date20261114113000;
use OCA\OpenRegister\Migration\Version1Date20261114120000;
use OCA\OpenRegister\Migration\Version1Date20261114140000;
use OCA\OpenRegister\Migration\Version1Date20261114180000;
use OCA\OpenRegister\Migration\Version1Date20261114230000;
use OCA\OpenRegister\Migration\Version1Date20261130100000;
use OCA\OpenRegister\Migration\Version1Date20261203070000;
use OCA\OpenRegister\Migration\Version1Date20261205160000;
use OCA\OpenRegister\Migration\Version1Date20261207080000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each step adds exactly its columns and indexes to a table that lacks them, adds nothing on a
 * second run, and skips a table that does not exist instead of failing on it.
 *
 * The steps are run with a plain schema closure, which TargetedMigrationStep hands straight to
 * the step's own change. The schema is a small stateful fake: what the step adds is there for
 * its later checks, and a column or index added twice, or a missing table read, is recorded so
 * a test fails on it.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20261105160000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261106100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261106140000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261114113000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261114120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261114140000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261114180000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261114230000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261130100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261203070000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261205160000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261207080000
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class LateAddColumnMigrationsTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Tables of the fake schema: name => [columns, indexes].
	 *
	 * @var array<string, array{columns: list<string>, indexes: list<string>}>
	 */
	private array $tables = [];

	/**
	 * Mistakes the step made: a column or index added twice, a missing table read, a table created.
	 *
	 * @var list<string>
	 */
	private array $mistakes = [];

	/**
	 * Per step: the class and the tables it changes, each with the columns it adds (in order)
	 * and the indexes it adds.
	 *
	 * @return array<string, array{0: class-string<SimpleMigrationStep>, 1: array<string, array{0: list<string>, 1: list<string>}>}>
	 */
	public static function steps(): array {
		return [
			'Version1Date20261105160000' => [
				Version1Date20261105160000::class,
				[
					'openregister_processing_log' => [
						['object_uuids', 'subject_ids', 'query_params'],
						[],
					],
				],
			],
			'Version1Date20261106100000' => [
				Version1Date20261106100000::class,
				[
					'openregister_email_links' => [
						['rfc_message_id'],
						['or_email_links_rfc_id'],
					],
				],
			],
			'Version1Date20261106140000' => [
				Version1Date20261106140000::class,
				[
					'openregister_configurations' => [
						['flows'],
						[],
					],
				],
			],
			'Version1Date20261114113000' => [
				Version1Date20261114113000::class,
				[
					'openregister_anonymisation_log' => [
						['detector'],
						[],
					],
				],
			],
			'Version1Date20261114120000' => [
				Version1Date20261114120000::class,
				[
					'openregister_import_previews' => [
						['cause_run', 'rows_pruned_at'],
						['idx_or_imprev_cause'],
					],
					'openregister_import_preview_rows' => [
						['source', 'outcome'],
						[],
					],
				],
			],
			'Version1Date20261114140000' => [
				Version1Date20261114140000::class,
				[
					'openregister_sources' => [
						['application', 'config', 'run_as', 'schedule', 'flow_id', 'identity_property', 'protected_fields', 'provenance', 'conflict_rules', 'max_items_per_run'],
						['sources_flow_id_idx'],
					],
					'openregister_sync_records' => [
						['conflict_reason', 'tombstoned', 'tombstoned_at', 'last_applied_at', 'resolutions'],
						['sync_rec_tombstoned_idx'],
					],
				],
			],
			'Version1Date20261114180000' => [
				Version1Date20261114180000::class,
				[
					'openregister_flow_timer_events' => [
						['time_zone'],
						[],
					],
				],
			],
			'Version1Date20261114230000' => [
				Version1Date20261114230000::class,
				[
					'openregister_entity_relations' => [
						['person_match', 'uncertain'],
						[],
					],
				],
			],
			'Version1Date20261130100000' => [
				Version1Date20261130100000::class,
				[
					'openregister_entity_relations' => [
						['policy_match'],
						[],
					],
				],
			],
			'Version1Date20261203070000' => [
				Version1Date20261203070000::class,
				[
					'openregister_timeline_entries' => [
						['audience_groups'],
						[],
					],
				],
			],
			'Version1Date20261205160000' => [
				Version1Date20261205160000::class,
				[
					'openregister_anonymisation_log' => [
						['profile'],
						[],
					],
				],
			],
			'Version1Date20261207080000' => [
				Version1Date20261207080000::class,
				[
					'openregister_calendar_links' => [
						['public_summary', 'public_location'],
						[],
					],
				],
			],
		];
	}//end steps()

	/**
	 * A table that lacks the step's columns gets exactly those columns, in order, and its indexes.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param array<string, array{0: list<string>, 1: list<string>}> $tables The tables it changes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testATableWithoutTheColumnsGetsThem(string $class, array $tables): void {
		foreach (array_keys($tables) as $name) {
			$this->tables[$name] = ['columns' => ['id'], 'indexes' => []];
		}

		$this->runStep($class);

		foreach ($tables as $name => [$columns, $indexes]) {
			$this->assertSame(array_merge(['id'], $columns), $this->tables[$name]['columns'], $name);
			$this->assertEqualsCanonicalizing($indexes, $this->tables[$name]['indexes'], $name);
		}

		$this->assertSame([], $this->mistakes);
	}//end testATableWithoutTheColumnsGetsThem()

	/**
	 * Run a second time, the step adds nothing.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param array<string, array{0: list<string>, 1: list<string>}> $tables The tables it changes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testASecondRunAddsNothing(string $class, array $tables): void {
		foreach (array_keys($tables) as $name) {
			$this->tables[$name] = ['columns' => ['id'], 'indexes' => []];
		}

		$this->runStep($class);
		$after = $this->tables;
		$this->runStep($class);

		$this->assertSame($after, $this->tables);
		$this->assertSame([], $this->mistakes);
	}//end testASecondRunAddsNothing()

	/**
	 * Without its tables the step reads, creates and adds nothing.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testAMissingTableIsSkipped(string $class): void {
		$this->runStep($class);

		$this->assertSame([], $this->tables);
		$this->assertSame([], $this->mistakes);
	}//end testAMissingTableIsSkipped()

	/**
	 * Runs the step against the fake schema, with a plain closure.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 *
	 * @return void
	 */
	private function runStep(string $class): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(fn (string $name): bool => isset($this->tables[$name]));
		$schema->method('createTable')->willReturnCallback(
			function (string $name) {
				$this->mistakes[] = 'created ' . $name;
				$this->tables[$name] = ['columns' => [], 'indexes' => []];
				return $this->fakeTable($name);
			}
		);
		$schema->method('getTable')->willReturnCallback(
			function (string $name) {
				if (isset($this->tables[$name]) === false) {
					$this->mistakes[] = 'read missing ' . $name;
					$this->tables[$name] = ['columns' => [], 'indexes' => []];
				}

				return $this->fakeTable($name);
			}
		);

		/** @var SimpleMigrationStep $step */
		$step = new $class();
		$step->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
	}//end runStep()

	/**
	 * A table mock that reads and writes the fake schema's state for one table.
	 *
	 * @param string $name The table.
	 *
	 * @return \PHPUnit\Framework\MockObject\MockObject
	 */
	private function fakeTable(string $name) {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(fn (string $column): bool => in_array($column, $this->tables[$name]['columns'], true));
		$table->method('hasIndex')->willReturnCallback(fn (string $index): bool => in_array($index, $this->tables[$name]['indexes'], true));
		$table->method('addColumn')->willReturnCallback(
			function (string $column) use ($name) {
				if (in_array($column, $this->tables[$name]['columns'], true) === true) {
					$this->mistakes[] = 'column twice ' . $name . '.' . $column;
				}

				$this->tables[$name]['columns'][] = $column;
				return $this->createColumnMock();
			}
		);
		$addIndex = function (?string $index) use ($name, $table) {
			if (in_array((string)$index, $this->tables[$name]['indexes'], true) === true) {
				$this->mistakes[] = 'index twice ' . $name . '.' . $index;
			}

			$this->tables[$name]['indexes'][] = (string)$index;
			return $table;
		};
		$table->method('addIndex')->willReturnCallback(fn (array $columns, ?string $index = null) => $addIndex($index));
		$table->method('addUniqueIndex')->willReturnCallback(fn (array $columns, ?string $index = null) => $addIndex($index));

		return $table;
	}//end fakeTable()
}//end class
