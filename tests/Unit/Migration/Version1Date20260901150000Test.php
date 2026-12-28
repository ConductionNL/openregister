<?php

/**
 * Unit tests for Version1Date20260901150000: the case-plan item and item audit tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260901150000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Both case-plan tables are created with their keys and indexes when absent, with one summary line, and left alone when present.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260901150000
 */
class Version1Date20260901150000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLES = [
		'openregister_case_items',
		'openregister_case_item_audit',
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

		$result = (new Version1Date20260901150000())->changeSchema($output, static fn () => $schema, []);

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

	public function testAnEmptyDatabaseGetsBothTablesAndOneSummaryLine(): void {
		[$schema, $result, $lines] = $this->migrate(present: []);

		$this->assertSame($schema, $result);
		$this->assertSame(self::TABLES, array_keys($this->created));
		$this->assertSame(['Created the case-plan tables: openregister_case_items, openregister_case_item_audit.'], $lines);
	}

	public function testAnItemIsUniquePerObjectKeyAndRepetition(): void {
		$this->migrate(present: []);
		$items = $this->created['openregister_case_items'];

		$this->assertCount(39, $items['columns']);
		$this->assertSame(['id'], $items['primary']);
		$this->assertSame(
			['or_caseitem_uuid' => ['uuid'], 'or_caseitem_obj_key_rep' => ['object_uuid', 'item_key', 'realisation_count']],
			$items['unique']
		);
		$this->assertSame(
			[
				'or_caseitem_obj_term'    => ['object_uuid', 'is_terminal'],
				'or_caseitem_obj_parent'  => ['object_uuid', 'parent_item_id'],
				'or_caseitem_type_state'  => ['plan_item_type', 'state'],
				'or_caseitem_realisation' => ['realisation_uuid'],
			],
			$items['index']
		);
	}

	public function testTheAuditIsReadPerItem(): void {
		$this->migrate(present: []);
		$audit = $this->created['openregister_case_item_audit'];

		$this->assertCount(10, $audit['columns']);
		$this->assertContains('case_item_id', $audit['columns']);
		$this->assertSame(['id'], $audit['primary']);
		$this->assertSame([], $audit['unique']);
		$this->assertSame(['or_caseaudit_item' => ['case_item_id']], $audit['index']);
	}

	public function testOnlyTheMissingTableIsCreated(): void {
		[, , $lines] = $this->migrate(present: ['openregister_case_items']);

		$this->assertSame(['openregister_case_item_audit'], array_keys($this->created));
		$this->assertCount(1, $lines);
	}

	public function testAFullDatabaseIsLeftAloneWithoutALine(): void {
		[$schema, $result, $lines] = $this->migrate(present: self::TABLES);

		$this->assertSame($schema, $result);
		$this->assertSame([], $this->created);
		$this->assertSame([], $lines);
	}
}
