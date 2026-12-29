<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20240924200009;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The first schema: sources, schemas, registers and objects, each created when absent.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20240924200009::class)]
class Version1Date20240924200009Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Per `table.column`, the type and options it was added with.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private array $columns = [];

	public function testEveryAbsentTableIsCreatedInOrderWithItsShape(): void {
		$shapes = [];
		$this->assertSame(
			['openregister_sources', 'openregister_schemas', 'openregister_registers', 'openregister_objects'],
			$this->createdWith(existing: [], shapes: $shapes)
		);

		$this->assertSame(
			['id', 'uuid', 'title', 'description', 'version', 'database_url', 'type', 'updated', 'created',
				'register_sources_title_index', 'register_sources_type_index', 'register_sources_uuid_index'],
			$shapes['openregister_sources']
		);
		$this->assertSame(
			['id', 'uuid', 'version', 'title', 'description', 'summary', 'required', 'properties', 'updated', 'created',
				'register_schemas_title_index', 'register_schemas_uuid_index'],
			$shapes['openregister_schemas']
		);
		$this->assertSame(
			['id', 'uuid', 'version', 'title', 'description', 'schemas', 'source', 'table_prefix', 'updated', 'created',
				'registers_title_index', 'registers_source_index', 'registers_uuid_index'],
			$shapes['openregister_registers']
		);
		$this->assertSame(
			['id', 'uuid', 'version', 'register', 'schema', 'object', 'updated', 'created',
				'object_entity_uuid', 'object_entity_register', 'object_entity_schema'],
			$shapes['openregister_objects']
		);
	}

	public function testColumnsKeepTheirTypesAndOptions(): void {
		$shapes = [];
		$this->createdWith(existing: [], shapes: $shapes);

		$this->assertSame([Types::BIGINT, ['autoincrement' => true, 'notnull' => true]], $this->columns['openregister_sources.id']);
		$this->assertSame([Types::STRING, ['notnull' => true, 'length' => 255, 'default' => '0.0.1']], $this->columns['openregister_schemas.version']);
		$this->assertSame([Types::JSON, ['notnull' => false]], $this->columns['openregister_schemas.properties']);
		$this->assertSame([Types::STRING, ['notnull' => false, 'length' => 64, 'default' => 'internal']], $this->columns['openregister_registers.source']);
		$this->assertSame([Types::STRING, ['notnull' => true, 'length' => 64]], $this->columns['openregister_registers.table_prefix']);
	}

	public function testOnlyAbsentTablesAreCreated(): void {
		$shapes = [];
		$this->assertSame(
			['openregister_schemas', 'openregister_objects'],
			$this->createdWith(existing: ['openregister_sources', 'openregister_registers'], shapes: $shapes)
		);
	}

	public function testNothingIsCreatedWhenEveryTableExists(): void {
		$shapes = [];
		$all    = ['openregister_sources', 'openregister_schemas', 'openregister_registers', 'openregister_objects'];
		$this->assertSame([], $this->createdWith(existing: $all, shapes: $shapes));
	}

	/**
	 * Run the change on a schema holding these tables and list what it created.
	 *
	 * @param list<string>                $existing The tables that exist.
	 * @param array<string, list<string>> $shapes   Receives, per created table, its columns then its indexes.
	 *
	 * @return list<string> The tables created, in order.
	 */
	private function createdWith(array $existing, array &$shapes): array {
		$created = [];
		$schema  = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$schema->method('createTable')->willReturnCallback(function (string $name) use (&$created, &$shapes) {
			$created[]     = $name;
			$shapes[$name] = [];
			$table         = $this->createTableMock();
			$table->expects($this->once())->method('setPrimaryKey')->with(['id']);
			$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options) use (&$shapes, $name) {
				$shapes[$name][]                    = $column;
				$this->columns[$name . '.' . $column] = [$type, $options];
				return $this->createColumnMock();
			});
			$table->method('addIndex')->willReturnCallback(static function (array $columns, string $index) use (&$shapes, $name, $table) {
				$shapes[$name][] = $index;
				return $table;
			});
			return $table;
		});

		$this->assertSame($schema, (new Version1Date20240924200009())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
		return $created;
	}
}
