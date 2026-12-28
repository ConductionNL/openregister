<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250622212509;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Groups, name/description and immutability columns, and the organisation and data-access tables.
 *
 * Objects gain groups/name/description and lose text_representation; schemas gain groups,
 * immutable and configuration; registers gain groups; organisations and data-access profiles
 * are created when missing.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250622212509::class)]
class Version1Date20250622212509Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Calls on each table, in order.
	 *
	 * @var array<string, array<int, array<mixed>>>
	 */
	private array $calls = [];

	public function testAnOldSchemaIsBroughtUpToDate(): void {
		$schema = $this->schemaWith(
			[
				'openregister_objects'   => ['text_representation'],
				'openregister_schemas'   => [],
				'openregister_registers' => [],
			]
		);

		$this->assertSame($schema, (new Version1Date20250622212509())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
		$this->assertSame(
			[
				['addColumn', 'groups', Types::JSON, ['notnull' => false]],
				['addColumn', 'name', Types::STRING, ['notnull' => false, 'length' => 255]],
				['addColumn', 'description', Types::TEXT, ['notnull' => false]],
				['dropColumn', 'text_representation'],
			],
			$this->calls['openregister_objects']
		);
		$this->assertSame(
			[
				['addColumn', 'groups', Types::JSON, ['notnull' => false]],
				['addColumn', 'immutable', Types::BOOLEAN, ['notnull' => true, 'default' => false]],
				['addColumn', 'configuration', Types::JSON, ['notnull' => false]],
			],
			$this->calls['openregister_schemas']
		);
		$this->assertSame([['addColumn', 'groups', Types::JSON, ['notnull' => false]]], $this->calls['openregister_registers']);
		$this->assertSame(
			[
				['addColumn', 'id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true]],
				['addColumn', 'uuid', Types::STRING, ['notnull' => true, 'length' => 255]],
				['addColumn', 'name', Types::STRING, ['notnull' => true, 'length' => 255]],
				['addColumn', 'description', Types::TEXT, ['notnull' => false]],
				['addColumn', 'created', Types::DATETIME, ['notnull' => false]],
				['addColumn', 'updated', Types::DATETIME, ['notnull' => false]],
				['setPrimaryKey', ['id']],
				['addUniqueIndex', ['uuid'], 'openregister_organisations_uuid_index'],
			],
			$this->calls['openregister_organisations']
		);
		$this->assertSame(
			[
				['addColumn', 'id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true]],
				['addColumn', 'uuid', Types::STRING, ['notnull' => true, 'length' => 255]],
				['addColumn', 'name', Types::STRING, ['notnull' => true, 'length' => 255]],
				['addColumn', 'description', Types::TEXT, ['notnull' => false]],
				['addColumn', 'permissions', Types::JSON, ['notnull' => false]],
				['addColumn', 'created', Types::DATETIME, ['notnull' => false]],
				['addColumn', 'updated', Types::DATETIME, ['notnull' => false]],
				['setPrimaryKey', ['id']],
				['addUniqueIndex', ['uuid'], 'openregister_dap_uuid_index'],
			],
			$this->calls['openregister_data_access_profiles']
		);
	}

	public function testAnUpToDateSchemaIsLeft(): void {
		$schema = $this->schemaWith(
			[
				'openregister_objects'              => ['groups', 'name', 'description'],
				'openregister_schemas'              => ['groups', 'immutable', 'configuration'],
				'openregister_registers'            => ['groups'],
				'openregister_organisations'        => [],
				'openregister_data_access_profiles' => [],
			]
		);
		$schema->expects($this->never())->method('createTable');

		(new Version1Date20250622212509())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
		$this->assertSame([], array_filter($this->calls));
	}

	public function testPostSchemaChangeSaysNothing(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method($this->anything());

		(new Version1Date20250622212509())->postSchemaChange($output, static fn () => null, []);
	}

	/**
	 * A schema with the given tables and columns; every call on a table is recorded.
	 *
	 * @param array<string, array<int, string>> $tables Columns per existing table.
	 *
	 * @return \PHPUnit\Framework\MockObject\MockObject The schema double.
	 */
	private function schemaWith(array $tables): \PHPUnit\Framework\MockObject\MockObject {
		$doubles = [];
		foreach ($tables as $name => $columns) {
			$doubles[$name] = $this->recordingTable($name, $columns);
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => isset($doubles[$name]));
		$schema->method('getTable')->willReturnCallback(static fn (string $name) => $doubles[$name]);
		$schema->method('createTable')->willReturnCallback(fn (string $name) => $this->recordingTable($name, []));
		return $schema;
	}

	/**
	 * A table double that records addColumn, dropColumn, setPrimaryKey and addUniqueIndex.
	 *
	 * @param string             $name    The table name.
	 * @param array<int, string> $columns The columns present.
	 *
	 * @return object The table double.
	 */
	private function recordingTable(string $name, array $columns): object {
		$this->calls[$name] = [];
		$table  = $this->createTableMock();
		$column = $this->createColumnMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $column): bool => in_array($column, $columns, true));
		$table->method('addColumn')->willReturnCallback(function (string $col, string $type, array $options) use ($name, $column) {
			$this->calls[$name][] = ['addColumn', $col, $type, $options];
			return $column;
		});
		$table->method('dropColumn')->willReturnCallback(function (string $col) use ($name, $table) {
			$this->calls[$name][] = ['dropColumn', $col];
			return $table;
		});
		$table->method('setPrimaryKey')->willReturnCallback(function (array $cols) use ($name, $table) {
			$this->calls[$name][] = ['setPrimaryKey', $cols];
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(function (array $cols, string $index) use ($name, $table) {
			$this->calls[$name][] = ['addUniqueIndex', $cols, $index];
			return $table;
		});
		return $table;
	}
}
