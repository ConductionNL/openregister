<?php

/**
 * Unit tests for Version1Date20260614120000: the schema changelog, schema run and run entry tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260614120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Each of the three tables is created with its keys and indexes when absent, and left alone when present.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260614120000
 */
class Version1Date20260614120000CoverageTest extends TestCase {
	use SchemaTableMockTrait;

	private const TABLES = [
		'openregister_schema_changelog',
		'openregister_schema_runs',
		'openregister_schema_run_entries',
	];

	/**
	 * Per created table: its columns, primary key, unique and plain indexes.
	 *
	 * @var array<string, array{columns: list<string>, primary: list<string>, unique: array<string, list<string>>, index: array<string, list<string>>}>
	 */
	private array $created = [];

	/**
	 * Run the step on a schema that holds the given tables.
	 *
	 * @param list<string> $present The tables already there.
	 *
	 * @return array{0: ISchemaWrapper, 1: ISchemaWrapper|null, 2: list<string>} The schema, what the step returned and the info lines.
	 */
	private function migrate(array $present): array {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $present, true));
		$schema->method('createTable')->willReturnCallback(fn (string $name) => $this->recordingTable(name: $name));

		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $line) use (&$lines): void {
			$lines[] = $line;
		});

		$result = (new Version1Date20260614120000())->changeSchema($output, static fn () => $schema, []);

		return [$schema, $result, $lines];
	}

	private function recordingTable(string $name): object {
		$this->created[$name] = ['columns' => [], 'primary' => [], 'unique' => [], 'index' => []];
		$table = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $column) use ($name) {
			$this->created[$name]['columns'][] = $column;
			return $this->createColumnMock();
		});
		$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use ($name, $table) {
			$this->created[$name]['primary'] = $columns;
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(function (array $columns, string $index) use ($name, $table) {
			$this->created[$name]['unique'][$index] = $columns;
			return $table;
		});
		$table->method('addIndex')->willReturnCallback(function (array $columns, string $index) use ($name, $table) {
			$this->created[$name]['index'][$index] = $columns;
			return $table;
		});

		return $table;
	}

	public function testAnEmptyDatabaseGetsAllThreeTables(): void {
		[$schema, $result, $lines] = $this->migrate(present: []);

		$this->assertSame($schema, $result);
		$this->assertSame(self::TABLES, array_keys($this->created));
		$this->assertCount(3, $lines);
		foreach ($this->created as $table) {
			$this->assertSame(['id'], $table['primary']);
		}
	}

	public function testEachTableCarriesItsReadIndexes(): void {
		$this->migrate(present: []);

		$this->assertSame(['idx_or_schchg_schema' => ['schema_id']], $this->created['openregister_schema_changelog']['index']);
		$this->assertSame([], $this->created['openregister_schema_changelog']['unique']);
		$this->assertSame(['idx_or_schrun_uuid' => ['uuid']], $this->created['openregister_schema_runs']['unique']);
		$this->assertSame(['idx_or_schrun_sch_state' => ['schema_id', 'state']], $this->created['openregister_schema_runs']['index']);
		$this->assertSame(
			['idx_or_schrunent_run' => ['run_id'], 'idx_or_schrunent_outcome' => ['run_id', 'outcome']],
			$this->created['openregister_schema_run_entries']['index']
		);
	}

	public function testARunRecordsItsRollbackAndAnEntryItsBeforeImage(): void {
		$this->migrate(present: []);

		$this->assertCount(9, $this->created['openregister_schema_changelog']['columns']);
		$this->assertContains('acknowledged_by', $this->created['openregister_schema_changelog']['columns']);
		$this->assertContains('rolled_back_from', $this->created['openregister_schema_runs']['columns']);
		$this->assertContains('pre_data', $this->created['openregister_schema_run_entries']['columns']);
		$this->assertContains('post_version', $this->created['openregister_schema_run_entries']['columns']);
	}

	public function testOnlyTheMissingTablesAreCreated(): void {
		[, , $lines] = $this->migrate(present: ['openregister_schema_changelog']);

		$this->assertSame(['openregister_schema_runs', 'openregister_schema_run_entries'], array_keys($this->created));
		$this->assertSame(['Created openregister_schema_runs table', 'Created openregister_schema_run_entries table'], $lines);
	}

	public function testAFullDatabaseIsLeftAlone(): void {
		[$schema, $result, $lines] = $this->migrate(present: self::TABLES);

		$this->assertSame($schema, $result);
		$this->assertSame([], $this->created);
		$this->assertSame([], $lines);
	}
}
