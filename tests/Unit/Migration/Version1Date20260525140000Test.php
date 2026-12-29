<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260525140000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The extend path of Version1Date20260525140000: an existing openregister_bookmark_links table gets exactly the
 * columns and indexes it is missing, in a fixed order, and nothing else.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(Version1Date20260525140000::class)]
class Version1Date20260525140000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * The columns the extend path may add, in the order it adds them.
	 */
	private const COLUMNS = ['title', 'url', 'description', 'tags', 'added_at'];

	/**
	 * The indexes the extend path checks by name.
	 */
	private const INDEXES = [];

	/**
	 * Columns added, as name => [type, options], in call order.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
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
	 * Run the step on an existing table that already holds the given columns and indexes.
	 *
	 * @param array<int, string> $columns Columns the table has.
	 * @param array<int, string> $indexes Indexes the table has.
	 *
	 * @return ISchemaWrapper|null What the step returned.
	 */
	private function runOnExistingTable(array $columns, array $indexes): ?ISchemaWrapper {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(
			fn (string $name): bool => in_array($name, $columns, true) || array_key_exists($name, $this->addedColumns)
		);
		$table->method('hasIndex')->willReturnCallback(
			fn (string $name): bool => in_array($name, $indexes, true) || in_array($name, $this->addedIndexes, true)
		);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options = []) {
				$this->addedColumns[$name] = [$type, $options];
				return $this->createColumnMock();
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $cols, ?string $name = null) use ($table) {
				$this->addedIndexes[] = (string) $name;
				return $table;
			}
		);
		$table->method('addUniqueIndex')->willReturnCallback(
			function (array $cols, ?string $name = null) use ($table) {
				$this->addedIndexes[] = (string) $name;
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_bookmark_links')->willReturn(true);
		$schema->method('getTable')->with('openregister_bookmark_links')->willReturn($table);
		$schema->expects($this->never())->method('createTable');

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->messages[] = $message;
			}
		);

		return (new Version1Date20260525140000())->changeSchema($output, static fn () => $schema, []);
	}

	public function testAnUpToDateTableGetsNothing(): void {
		$result = $this->runOnExistingTable(array_merge(['schema_id'], self::COLUMNS), self::INDEXES);

		$this->assertInstanceOf(ISchemaWrapper::class, $result);
		$this->assertSame([], $this->addedColumns);
		$this->assertSame([], $this->addedIndexes);
		$this->assertSame([], $this->messages);
	}

	public function testATableWithOnlySchemaIdGetsEveryOtherColumnInOrder(): void {
		$this->runOnExistingTable(['schema_id'], self::INDEXES);

		$this->assertSame(self::COLUMNS, array_keys($this->addedColumns));
		$expected = array_map(static fn (string $c): string => 'Added '.$c.' column to openregister_bookmark_links', self::COLUMNS);
		$this->assertSame($expected, $this->messages);
	}

	public function testOnlyTheMissingColumnsAreAdded(): void {
		$present = array_values(array_filter(self::COLUMNS, static fn (string $c, int $i): bool => $i % 2 === 0, ARRAY_FILTER_USE_BOTH));
		$this->runOnExistingTable(array_merge(['schema_id'], $present), self::INDEXES);

		$this->assertSame(array_values(array_diff(self::COLUMNS, $present)), array_keys($this->addedColumns));
		$this->assertArrayNotHasKey('schema_id', $this->addedColumns);
	}

	public function testAMissingSchemaIdComesFirstWithItsIndex(): void {
		$this->runOnExistingTable(self::COLUMNS, self::INDEXES);

		$this->assertSame(['schema_id'], array_keys($this->addedColumns));
		$this->assertSame([Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]], $this->addedColumns['schema_id']);
		$this->assertSame('Added schema_id column to openregister_bookmark_links', $this->messages[0]);
		$this->assertSame(['idx_bm_schema'], $this->addedIndexes);
	}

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
		$schema->method('hasTable')->with('openregister_bookmark_links')->willReturnCallback(static function () use (&$created): bool {
			return $created;
		});
		$schema->expects($this->once())->method('createTable')->with('openregister_bookmark_links')->willReturnCallback(
			static function () use (&$created, $table) {
				$created = true;
				return $table;
			}
		);
		$schema->method('getTable')->with('openregister_bookmark_links')->willReturn($table);

		$messages = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		$this->assertSame($schema, (new Version1Date20260525140000())->changeSchema($output, static fn () => $schema, []));
		$this->assertSame(
			[
				'id'          => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				'object_uuid' => [Types::STRING, ['notnull' => true, 'length' => 36]],
				'register_id' => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'schema_id'   => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
				'bookmark_id' => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'title'       => [Types::STRING, ['notnull' => false, 'length' => 512, 'default' => null]],
				'url'         => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'description' => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'tags'        => [Types::JSON, ['notnull' => false, 'default' => null]],
				'added_at'    => [Types::DATETIME, ['notnull' => false, 'default' => null]],
				'linked_by'   => [Types::STRING, ['notnull' => true, 'length' => 64]],
				'linked_at'   => [Types::DATETIME, ['notnull' => true]],
			],
			$columns
		);
		$this->assertSame(['id'], $primary);
		$this->assertSame(
			[
				'idx_bm_object_bm' => ['unique', ['object_uuid', 'bookmark_id']],
				'idx_bm_object' => ['index', ['object_uuid']],
				'idx_bm_register' => ['index', ['register_id']],
				'idx_bm_schema' => ['index', ['schema_id']],
				'idx_bm_bookmark' => ['index', ['bookmark_id']],
			],
			$indexes
		);
		$this->assertSame(['Created openregister_bookmark_links table (Tier-2 schema)'], $messages);
	}//end testAMissingTableIsCreatedInFull()
}//end class
