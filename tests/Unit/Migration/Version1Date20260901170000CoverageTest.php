<?php

/**
 * Unit tests for Version1Date20260901170000: the flow timer, fire and event tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260901170000 as Step;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Each table is created with its key and indexes when absent, and left alone when present.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260901170000
 */
class Version1Date20260901170000CoverageTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Per created table: its columns with their options, primary key, unique and plain indexes.
	 *
	 * @var array<string, array<string, array<mixed>>> columns (name => options), primary, unique and index (name => columns)
	 */
	private array $created = [];

	/**
	 * Run the step on a schema that holds the given tables.
	 *
	 * @param list<string> $present The tables already there.
	 *
	 * @return array{0: ISchemaWrapper, 1: ISchemaWrapper|null} The schema and what the step returned.
	 */
	private function migrate(array $present): array {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $present, true));
		$schema->method('createTable')->willReturnCallback(fn (string $name) => $this->recordingTable(name: $name));

		return [$schema, (new Step())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, [])];
	}

	private function recordingTable(string $name): object {
		$this->created[$name] = ['columns' => [], 'primary' => [], 'unique' => [], 'index' => []];
		$table = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options = []) use ($name) {
			$this->created[$name]['columns'][$column] = ['type' => $type] + $options;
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
		[$schema, $result] = $this->migrate(present: []);

		$this->assertSame($schema, $result);
		$this->assertSame([Step::TABLE_TIMERS, Step::TABLE_FIRES, Step::TABLE_EVENTS], array_keys($this->created));
		foreach ($this->created as $table) {
			$this->assertSame(['id'], $table['primary']);
		}
	}

	public function testTheTimersTableCarriesTheSweepIndexesAndNoOverdueColumn(): void {
		$this->migrate(present: []);
		$timers = $this->created[Step::TABLE_TIMERS];

		$this->assertCount(40, $timers['columns']);
		$this->assertArrayNotHasKey('overdue', $timers['columns']);
		$this->assertSame(['or_flowtimer_uuid_idx' => ['uuid']], $timers['unique']);
		$this->assertSame(
			[
				'or_flowtimer_due_idx'  => ['state', 'fire_at'],
				'or_flowtimer_rung_idx' => ['state', 'next_rung_at'],
				'or_flowtimer_subj_idx' => ['subject_type', 'subject_uuid', 'state'],
				'or_flowtimer_run_idx'  => ['run_uuid'],
			],
			$timers['index']
		);
	}

	public function testTheBudgetAndLedgerColumnsHaveTheirDefaults(): void {
		$this->migrate(present: []);
		$columns = $this->created[Step::TABLE_TIMERS]['columns'];

		$this->assertSame(12, $columns['budget_value']['precision']);
		$this->assertSame(4, $columns['budget_value']['scale']);
		$this->assertSame(0, $columns['consumed_value']['default']);
		$this->assertSame(0, $columns['suspended_total_seconds']['default']);
		$this->assertSame(0, $columns['extension_count']['default']);
		$this->assertSame(1, $columns['extension_max']['default']);
		$this->assertFalse($columns['breached']['default']);
		$this->assertTrue($columns['anchor_at']['notnull']);
	}

	public function testAFireIsUniquePerTimerAndRung(): void {
		$this->migrate(present: []);

		$this->assertSame(['or_flowtimfire_uq' => ['timer_uuid', 'rung_key']], $this->created[Step::TABLE_FIRES]['unique']);
		$this->assertSame([], $this->created[Step::TABLE_FIRES]['index']);
		$this->assertCount(9, $this->created[Step::TABLE_FIRES]['columns']);
	}

	public function testEventsAreReadPerTimerInOrder(): void {
		$this->migrate(present: []);

		$this->assertSame(['or_flowtimev_timer_idx' => ['timer_uuid', 'created']], $this->created[Step::TABLE_EVENTS]['index']);
		$this->assertSame([], $this->created[Step::TABLE_EVENTS]['unique']);
		$this->assertCount(10, $this->created[Step::TABLE_EVENTS]['columns']);
	}

	public function testOnlyTheMissingTablesAreCreated(): void {
		$this->migrate(present: [Step::TABLE_TIMERS, Step::TABLE_EVENTS]);

		$this->assertSame([Step::TABLE_FIRES], array_keys($this->created));
	}

	public function testAFullDatabaseIsLeftAlone(): void {
		[$schema, $result] = $this->migrate(present: [Step::TABLE_TIMERS, Step::TABLE_FIRES, Step::TABLE_EVENTS]);

		$this->assertSame($schema, $result);
		$this->assertSame([], $this->created);
	}
}
