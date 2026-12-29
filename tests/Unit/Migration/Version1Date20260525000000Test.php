<?php

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260525000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The deck links migration extends an existing table with only the Tier-2 columns it lacks.
 */
#[CoversClass(Version1Date20260525000000::class)]
class Version1Date20260525000000Test extends TestCase {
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
		$schema->method('hasTable')->with('openregister_deck_links')->willReturn(true);
		$schema->method('getTable')->with('openregister_deck_links')->willReturn($table);
		$schema->expects($this->never())->method('createTable');

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->messages[] = $message;
			}
		);

		return (new Version1Date20260525000000())->changeSchema($output, static fn () => $schema, []);
	}//end runOnExistingTable()

	/**
	 * A table that already has every Tier-2 column gets nothing added and nothing reported.
	 *
	 * @return void
	 */
	public function testAnUpToDateTableGetsNothing(): void {
		$this->runOnExistingTable(['schema_id', 'due_date', 'labels', 'assignees']);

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
			['schema_id' => Types::BIGINT, 'due_date' => Types::DATETIME, 'labels' => Types::TEXT, 'assignees' => Types::TEXT],
			$this->addedColumns
		);
		$this->assertSame(['idx_deck_schema'], $this->addedIndexes);
		$this->assertSame(
			[
				'Added schema_id column to openregister_deck_links',
				'Added due_date column to openregister_deck_links',
				'Added labels column to openregister_deck_links',
				'Added assignees column to openregister_deck_links',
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
		$this->runOnExistingTable(['schema_id', 'due_date']);

		$this->assertSame(['labels' => Types::TEXT, 'assignees' => Types::TEXT], $this->addedColumns);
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
		$schema->method('hasTable')->with('openregister_deck_links')->willReturnCallback(static function () use (&$created): bool {
			return $created;
		});
		$schema->expects($this->once())->method('createTable')->with('openregister_deck_links')->willReturnCallback(
			static function () use (&$created, $table) {
				$created = true;
				return $table;
			}
		);
		$schema->method('getTable')->with('openregister_deck_links')->willReturn($table);

		$messages = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		$this->assertSame($schema, (new Version1Date20260525000000())->changeSchema($output, static fn () => $schema, []));
		$this->assertSame(
			[
				'id'          => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				'object_uuid' => [Types::STRING, ['notnull' => true, 'length' => 36]],
				'register_id' => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'schema_id'   => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
				'board_id'    => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'stack_id'    => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'card_id'     => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'card_title'  => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
				'due_date'    => [Types::DATETIME, ['notnull' => false, 'default' => null]],
				'labels'      => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'assignees'   => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'linked_by'   => [Types::STRING, ['notnull' => true, 'length' => 64]],
				'linked_at'   => [Types::DATETIME, ['notnull' => true]],
			],
			$columns
		);
		$this->assertSame(['id'], $primary);
		$this->assertSame(
			[
				'idx_deck_object_card' => ['unique', ['object_uuid', 'card_id']],
				'idx_deck_object' => ['index', ['object_uuid']],
				'idx_deck_board' => ['index', ['board_id']],
				'idx_deck_schema' => ['index', ['schema_id']],
			],
			$indexes
		);
		$this->assertSame(['Created openregister_deck_links table (Tier-2 schema)'], $messages);
	}//end testAMissingTableIsCreatedInFull()
}//end class
