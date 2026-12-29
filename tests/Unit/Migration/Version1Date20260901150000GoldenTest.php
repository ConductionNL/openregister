<?php

/**
 * Every call the case-plan tables migration makes on an empty schema, in order, against a recorded golden file.
 *
 * The golden file was written from the migration as it was before its table definitions moved into
 * case-plan-tables.json, so each column's type and options, the primary key, every index (unique or not,
 * its name and columns), the log lines and the order of all of them stay exactly as they were.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-state-is-stored-as-rows-never-as-an-encoded-blob
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260901150000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The two case-plan tables are created exactly as recorded, an existing table is left alone, and the
 * one log line is written only when a table was created.
 */
class Version1Date20260901150000GoldenTest extends TestCase {
	use SchemaTableMockTrait;

	private const GOLDEN = __DIR__ . '/fixtures/Version1Date20260901150000.golden.json';

	/**
	 * Every call, as [table, method, arguments...], in the order the migration made it.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $calls = [];

	/**
	 * An empty schema gets the two tables, call for call as recorded.
	 *
	 * @return void
	 */
	public function testAnEmptySchemaGetsExactlyTheRecordedTables(): void {
		$this->migrate(existing: []);

		$golden = json_decode(json: (string) file_get_contents(filename: self::GOLDEN), associative: true);
		$this->assertSame(expected: $golden, actual: $this->calls);
	}

	/**
	 * The golden file covers both tables.
	 *
	 * @return void
	 */
	public function testTheGoldenFileCoversBothTables(): void {
		$golden  = json_decode(json: (string) file_get_contents(filename: self::GOLDEN), associative: true);
		$created = $this->createdTables(calls: $golden);

		$this->assertSame(
			expected: [
				'openregister_case_items',
				'openregister_case_item_audit',
			],
			actual: $created
		);
		$this->assertGreaterThan(expected: 40, actual: count(value: $golden));
	}

	/**
	 * A table that exists is skipped and the others are still created.
	 *
	 * @return void
	 */
	public function testAnExistingTableIsSkipped(): void {
		$this->migrate(existing: ['openregister_case_items']);

		$created = $this->createdTables();
		$this->assertNotContains(needle: 'openregister_case_items', haystack: $created);
		$this->assertContains(needle: 'openregister_case_item_audit', haystack: $created);
		$this->assertCount(expectedCount: 1, haystack: $created);
		$this->assertSame(
			expected: ['output', 'info', 'Created the case-plan tables: openregister_case_items, openregister_case_item_audit.'],
			actual: end($this->calls)
		);;
	}

	/**
	 * With both tables present nothing is created and nothing is logged.
	 *
	 * @return void
	 */
	public function testWithBothTablesNothingIsCreatedOrLogged(): void {
		$this->migrate(existing: ['openregister_case_items', 'openregister_case_item_audit']);

		$this->assertSame(expected: [], actual: $this->calls);
	}

	/**
	 * The tables a call list creates, in order.
	 *
	 * @param array<int, array<int, mixed>>|null $calls The calls; the recorded ones when null.
	 *
	 * @return list<string> The created table names.
	 */
	private function createdTables(?array $calls=null): array {
		$creates = array_filter(array: ($calls ?? $this->calls), callback: static fn (array $call): bool => $call[1] === 'createTable');

		return array_column(array: $creates, column_key: 0);
	}

	/**
	 * Run the schema change over a schema that has the given tables.
	 *
	 * @param list<string> $existing The tables the schema already has.
	 *
	 * @return void
	 */
	private function migrate(array $existing): void {
		$schema = $this->createMock(originalClassName: ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $name): bool => in_array(needle: $name, haystack: $existing, strict: true)
		);
		$schema->method('createTable')->willReturnCallback(fn (string $name) => $this->recordingTable(name: $name));

		$output = $this->createMock(originalClassName: IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->calls[] = ['output', 'info', $message];
		});

		$migration = new Version1Date20260901150000();
		$this->assertSame(expected: $schema, actual: $migration->changeSchema(output: $output, schemaClosure: static fn () => $schema, options: []));
	}

	/**
	 * A table double that records every call made on it.
	 *
	 * @param string $name The table name.
	 *
	 * @return mixed The double.
	 */
	private function recordingTable(string $name): mixed {
		$this->calls[] = [$name, 'createTable'];
		$table         = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options) use ($name) {
			$this->calls[] = [$name, 'addColumn', $column, $type, $options];
			return $this->createColumnMock();
		});
		$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use ($name, $table) {
			$this->calls[] = [$name, 'setPrimaryKey', $columns];
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(function (array $columns, string $index) use ($name, $table) {
			$this->calls[] = [$name, 'addUniqueIndex', $columns, $index];
			return $table;
		});
		$table->method('addIndex')->willReturnCallback(function (array $columns, string $index) use ($name, $table) {
			$this->calls[] = [$name, 'addIndex', $columns, $index];
			return $table;
		});

		return $table;
	}
}
