<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\TableBlueprint;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A blueprint creates its table with the columns in order, `id` as primary key, then its indexes in order,
 * and hands the table back.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\TableBlueprint::class)]
class TableBlueprintTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Every call made on the table, in order.
	 *
	 * @var list<array<int, mixed>>
	 */
	private array $calls = [];

	/**
	 * The table double the schema hands out.
	 *
	 * @var mixed
	 */
	private mixed $table = null;

	public function testTheTableGetsItsColumnsThenThePrimaryKeyThenItsIndexes(): void {
		$blueprint = new TableBlueprint(
			columns: [
				'id'   => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true]],
				'uuid' => [Types::STRING, ['notnull' => true, 'length' => 36]],
				'kind' => [Types::STRING, ['notnull' => false, 'default' => null]],
			],
			indexes: [
				'thing_uuid_idx' => [['uuid'], true],
				'thing_kind_idx' => [['kind', 'uuid'], false],
			]
		);

		$created = $blueprint->createIn(schema: $this->schemaCreating(name: 'things'), tableName: 'things');

		$this->assertSame($this->table, $created);

		$this->assertSame(
			[
				['createTable', 'things'],
				['addColumn', 'id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]],
				['addColumn', 'uuid', Types::STRING, ['notnull' => true, 'length' => 36]],
				['addColumn', 'kind', Types::STRING, ['notnull' => false, 'default' => null]],
				['setPrimaryKey', ['id']],
				['addUniqueIndex', ['uuid'], 'thing_uuid_idx'],
				['addIndex', ['kind', 'uuid'], 'thing_kind_idx'],
			],
			$this->calls
		);
	}

	public function testABlueprintWithoutIndexesAddsOnlyColumnsAndThePrimaryKey(): void {
		(new TableBlueprint(columns: ['id' => [Types::BIGINT, ['notnull' => true]]]))
			->createIn(schema: $this->schemaCreating(name: 'bare'), tableName: 'bare');

		$this->assertSame(
			[['createTable', 'bare'], ['addColumn', 'id', Types::BIGINT, ['notnull' => true]], ['setPrimaryKey', ['id']]],
			$this->calls
		);
	}

	/**
	 * A schema whose createTable returns a table double that records every call.
	 *
	 * @param string $name The table the schema expects to create.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schemaCreating(string $name): ISchemaWrapper {
		$table       = $this->createTableMock();
		$this->table = $table;
		$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options) {
			$this->calls[] = ['addColumn', $column, $type, $options];
			return $this->createColumnMock();
		});
		foreach (['setPrimaryKey', 'addUniqueIndex', 'addIndex'] as $method) {
			$table->method($method)->willReturnCallback(function (array $columns, mixed $index = null) use ($method, $table) {
				$call = [$method, $columns];
				if ($method !== 'setPrimaryKey') {
					$call[] = $index;
				}

				$this->calls[] = $call;
				return $table;
			});
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->expects($this->once())->method('createTable')->with($name)->willReturnCallback(function (string $tableName) use ($table) {
			$this->calls[] = ['createTable', $tableName];
			return $table;
		});

		return $schema;
	}
}
