<?php

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260525190000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The map links migration extends an existing table with only the Tier-2 columns it lacks.
 */
#[CoversClass(Version1Date20260525190000::class)]
class Version1Date20260525190000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Columns added, as name => type, in call order.
	 *
	 * @var array<string, string>
	 */
	private array $addedColumns = [];

	/**
	 * Index names added, in call order.
	 *
	 * @var array<int, string>
	 */
	private array $addedIndexes = [];

	/**
	 * Output lines, in call order.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	/**
	 * Run the step on an existing table that already holds the given columns.
	 *
	 * @param array<int, string> $columns Columns the table has.
	 *
	 * @return ISchemaWrapper|null What the step returned.
	 */
	private function runOnExistingTable(array $columns): ?ISchemaWrapper {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(
			fn (string $name): bool => in_array($name, $columns, true) || array_key_exists($name, $this->addedColumns)
		);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options = []) {
				$this->addedColumns[$name] = $type;
				return $this->createColumnMock();
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $cols, ?string $name = null) use ($table) {
				$this->addedIndexes[] = (string) $name;
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_map_links')->willReturn(true);
		$schema->method('getTable')->with('openregister_map_links')->willReturn($table);
		$schema->expects($this->never())->method('createTable');

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->messages[] = $message;
			}
		);

		return (new Version1Date20260525190000())->changeSchema($output, static fn () => $schema, []);
	}//end runOnExistingTable()

	/**
	 * A table that already has every Tier-2 column gets nothing added and nothing reported.
	 *
	 * @return void
	 */
	public function testAnUpToDateTableGetsNothing(): void {
		$this->runOnExistingTable(['schema_id', 'category', 'comment']);

		$this->assertSame([], $this->addedColumns);
		$this->assertSame([], $this->addedIndexes);
		$this->assertSame([], $this->messages);
	}//end testAnUpToDateTableGetsNothing()

	/**
	 * A Tier-1 table gets schema_id with its index first, then the other columns in order, each reported.
	 *
	 * @return void
	 */
	public function testATierOneTableGetsEveryColumnInOrderWithTheSchemaIndex(): void {
		$this->runOnExistingTable([]);

		$this->assertSame(
			['schema_id' => Types::BIGINT, 'category' => Types::STRING, 'comment' => Types::TEXT],
			$this->addedColumns
		);
		$this->assertSame(['idx_map_schema'], $this->addedIndexes);
		$this->assertSame(
			[
				'Added schema_id column to openregister_map_links',
				'Added category column to openregister_map_links',
				'Added comment column to openregister_map_links',
			],
			$this->messages
		);
	}//end testATierOneTableGetsEveryColumnInOrderWithTheSchemaIndex()

	/**
	 * Only the missing columns are added; a present schema_id adds no index.
	 *
	 * @return void
	 */
	public function testOnlyTheMissingColumnsAreAddedAndThePresentSchemaIdKeepsItsIndex(): void {
		$this->runOnExistingTable(['schema_id', 'category']);

		$this->assertSame(['comment' => Types::TEXT], $this->addedColumns);
		$this->assertSame([], $this->addedIndexes);
	}//end testOnlyTheMissingColumnsAreAddedAndThePresentSchemaIdKeepsItsIndex()

	/**
	 * The step returns the schema it was given.
	 *
	 * @return void
	 */
	public function testTheSameSchemaIsReturned(): void {
		$this->assertInstanceOf(ISchemaWrapper::class, $this->runOnExistingTable([]));
	}//end testTheSameSchemaIsReturned()

	/**
	 * A missing table is created with every column, its primary key and its indexes, and reported once.
	 *
	 * @return void
	 */
	public function testAMissingTableIsCreatedInFull(): void {
		$columns = [];
		$indexes = [];
		$primary = null;
		$created = false;
		$table   = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static function (string $name) use (&$columns): bool {
			return array_key_exists($name, $columns);
		});
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options = []) use (&$columns) {
				$columns[$name] = [$type, $options];
				return $this->createColumnMock();
			}
		);
		$table->method('setPrimaryKey')->willReturnCallback(
			static function (array $cols) use (&$primary, $table) {
				$primary = $cols;
				return $table;
			}
		);
		$table->method('addUniqueIndex')->willReturnCallback(
			static function (array $cols, ?string $name = null) use (&$indexes, $table) {
				$indexes[(string) $name] = ['unique', $cols];
				return $table;
			}
		);
		$table->method('addIndex')->willReturnCallback(
			static function (array $cols, ?string $name = null) use (&$indexes, $table) {
				$indexes[(string) $name] = ['index', $cols];
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_map_links')->willReturnCallback(static function () use (&$created): bool {
			return $created;
		});
		$schema->expects($this->once())->method('createTable')->with('openregister_map_links')->willReturnCallback(
			static function () use (&$created, $table) {
				$created = true;
				return $table;
			}
		);
		$schema->method('getTable')->with('openregister_map_links')->willReturn($table);

		$messages = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		$this->assertSame($schema, (new Version1Date20260525190000())->changeSchema($output, static fn () => $schema, []));
		$this->assertSame(
			[
				'id'          => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				'object_uuid' => [Types::STRING, ['notnull' => true, 'length' => 36]],
				'register_id' => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'schema_id'   => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
				'favorite_id' => [Types::INTEGER, ['notnull' => true]],
				'name'        => [Types::STRING, ['notnull' => true, 'length' => 255]],
				'category'    => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
				'lat'         => [Types::FLOAT, ['notnull' => true]],
				'lng'         => [Types::FLOAT, ['notnull' => true]],
				'comment'     => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'linked_by'   => [Types::STRING, ['notnull' => true, 'length' => 64]],
				'linked_at'   => [Types::DATETIME, ['notnull' => true]],
			],
			$columns
		);
		$this->assertSame(['id'], $primary);
		$this->assertSame(
			[
				'idx_map_object_fav' => ['unique', ['object_uuid', 'favorite_id']],
				'idx_map_object' => ['index', ['object_uuid']],
				'idx_map_register' => ['index', ['register_id']],
				'idx_map_schema' => ['index', ['schema_id']],
			],
			$indexes
		);
		$this->assertSame(['Created openregister_map_links table (Tier-2 schema)'], $messages);
	}//end testAMissingTableIsCreatedInFull()
}//end class
