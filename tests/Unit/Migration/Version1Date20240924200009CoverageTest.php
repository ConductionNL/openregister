<?php

/**
 * Unit tests for Version1Date20240924200009: the sources, schemas, registers and objects tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20240924200009;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Each of the four core tables is created with its lookup indexes when absent, and left alone when present.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20240924200009
 */
class Version1Date20240924200009CoverageTest extends TestCase {
	use SchemaTableMockTrait;

	private const TABLES = [
		'openregister_sources',
		'openregister_schemas',
		'openregister_registers',
		'openregister_objects',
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

		$result = (new Version1Date20240924200009())->changeSchema($output, static fn () => $schema, []);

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

	public function testAnEmptyDatabaseGetsTheFourCoreTables(): void {
		[$schema, $result, $lines] = $this->migrate(present: []);

		$this->assertSame($schema, $result);
		$this->assertSame(self::TABLES, array_keys($this->created));
		$this->assertSame([], $lines);
		foreach ($this->created as $table) {
			$this->assertSame(['id'], $table['primary']);
			$this->assertSame([], $table['unique']);
			$this->assertContains('uuid', $table['columns']);
		}
	}

	public function testEachTableHasItsColumnsAndLookupIndexes(): void {
		$this->migrate(present: []);

		$this->assertSame(
			['id', 'uuid', 'title', 'description', 'version', 'database_url', 'type', 'updated', 'created'],
			$this->created['openregister_sources']['columns']
		);
		$this->assertSame(
			['register_sources_title_index' => ['title'], 'register_sources_type_index' => ['type'], 'register_sources_uuid_index' => ['uuid']],
			$this->created['openregister_sources']['index']
		);
		$this->assertSame(
			['register_schemas_title_index' => ['title'], 'register_schemas_uuid_index' => ['uuid']],
			$this->created['openregister_schemas']['index']
		);
		$this->assertContains('table_prefix', $this->created['openregister_registers']['columns']);
		$this->assertSame(
			['registers_title_index' => ['title'], 'registers_source_index' => ['source'], 'registers_uuid_index' => ['uuid']],
			$this->created['openregister_registers']['index']
		);
		$this->assertSame(
			['id', 'uuid', 'version', 'register', 'schema', 'object', 'updated', 'created'],
			$this->created['openregister_objects']['columns']
		);
		$this->assertSame(
			['object_entity_uuid' => ['uuid'], 'object_entity_register' => ['register'], 'object_entity_schema' => ['schema']],
			$this->created['openregister_objects']['index']
		);
	}

	public function testOnlyTheMissingTablesAreCreated(): void {
		$this->migrate(present: ['openregister_sources', 'openregister_registers']);

		$this->assertSame(['openregister_schemas', 'openregister_objects'], array_keys($this->created));
	}

	public function testAFullDatabaseIsLeftAlone(): void {
		[$schema, $result] = $this->migrate(present: self::TABLES);

		$this->assertSame($schema, $result);
		$this->assertSame([], $this->created);
	}
}
