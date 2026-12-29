<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260525100000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The extend path of Version1Date20260525100000: an existing openregister_email_links table gets exactly the
 * columns and indexes it is missing, in a fixed order, and nothing else.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(Version1Date20260525100000::class)]
class Version1Date20260525100000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * The columns the extend path may add, in the order it adds them.
	 */
	private const COLUMNS = ['register_id', 'mail_date', 'metadata'];

	/**
	 * The indexes the extend path checks by name.
	 */
	private const INDEXES = ['idx_email_schema', 'idx_email_object_message'];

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
	 * Columns of each index added, as name => columns.
	 *
	 * @var array<string, list<string>>
	 */
	private array $indexColumns = [];

	/**
	 * Output lines, in call order.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	/**
	 * A table mock that holds the given columns and indexes and records what is added to it.
	 *
	 * @param array<int, string> $columns Columns the table has.
	 * @param array<int, string> $indexes Indexes the table has.
	 *
	 * @return \PHPUnit\Framework\MockObject\MockObject The table mock.
	 */
	private function recordingTable(array $columns, array $indexes): \PHPUnit\Framework\MockObject\MockObject {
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
				$this->indexColumns[(string) $name] = $cols;
				return $table;
			}
		);
		$table->method('addUniqueIndex')->willReturnCallback(
			function (array $cols, ?string $name = null) use ($table) {
				$this->addedIndexes[] = (string) $name;
				$this->indexColumns[(string) $name] = $cols;
				return $table;
			}
		);

		return $table;
	}//end recordingTable()

	/**
	 * Run the step on an existing table that already holds the given columns and indexes.
	 *
	 * @param array<int, string> $columns Columns the table has.
	 * @param array<int, string> $indexes Indexes the table has.
	 *
	 * @return ISchemaWrapper|null What the step returned.
	 */
	private function runOnExistingTable(array $columns, array $indexes): ?ISchemaWrapper {
		$table = $this->recordingTable(columns: $columns, indexes: $indexes);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_email_links')->willReturn(true);
		$schema->method('getTable')->with('openregister_email_links')->willReturn($table);
		$schema->expects($this->never())->method('createTable');

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->messages[] = $message;
			}
		);

		return (new Version1Date20260525100000())->changeSchema($output, static fn () => $schema, []);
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
		$expected = array_map(static fn (string $c): string => 'Added '.$c.' column to openregister_email_links', self::COLUMNS);
		$this->assertSame($expected, $this->messages);
	}

	public function testOnlyTheMissingColumnsAreAdded(): void {
		$present = array_values(array_filter(self::COLUMNS, static fn (string $c, int $i): bool => $i % 2 === 0, ARRAY_FILTER_USE_BOTH));
		$this->runOnExistingTable(array_merge(['schema_id'], $present), self::INDEXES);

		$this->assertSame(array_values(array_diff(self::COLUMNS, $present)), array_keys($this->addedColumns));
		$this->assertArrayNotHasKey('schema_id', $this->addedColumns);
	}

	public function testAMissingSchemaIdIsAddedAlone(): void {
		$this->runOnExistingTable(self::COLUMNS, self::INDEXES);

		$this->assertSame(['schema_id'], array_keys($this->addedColumns));
		$this->assertSame([Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]], $this->addedColumns['schema_id']);
		$this->assertSame('Added schema_id column to openregister_email_links', $this->messages[0]);
		$this->assertSame([], $this->addedIndexes);
	}


	public function testMissingIndexesAreAddedAroundTheColumns(): void {
		$this->runOnExistingTable(['schema_id', 'register_id'], []);

		$this->assertSame(['idx_email_schema', 'idx_email_object_message'], $this->addedIndexes);
		$this->assertSame(
			[
				'Added idx_email_schema index to openregister_email_links',
				'Added mail_date column to openregister_email_links',
				'Added metadata column to openregister_email_links',
				'Added idx_email_object_message unique index to openregister_email_links',
			],
			$this->messages
		);
	}

	public function testOnlyAMissingUniqueIndexIsAdded(): void {
		$this->runOnExistingTable(array_merge(['schema_id'], self::COLUMNS), ['idx_email_schema']);

		$this->assertSame([], $this->addedColumns);
		$this->assertSame(['idx_email_object_message'], $this->addedIndexes);
	}

	/**
	 * A missing table is created with every column, the primary key and every index on its columns.
	 *
	 * @return void
	 */
	public function testAMissingTableIsCreatedWithEveryColumnAndIndex(): void {
		$table = $this->recordingTable(columns: [], indexes: []);
		$table->expects($this->once())->method('setPrimaryKey')->with(['id']);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_email_links')->willReturnOnConsecutiveCalls(false, true);
		$schema->expects($this->once())->method('createTable')->with('openregister_email_links')->willReturn($table);
		$schema->method('getTable')->with('openregister_email_links')->willReturn($table);

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->messages[] = $message;
			}
		);

		$result = (new Version1Date20260525100000())->changeSchema($output, static fn () => $schema, []);

		$this->assertSame($schema, $result);
		$this->assertSame(
			[
				'id'               => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				'object_uuid'      => [Types::STRING, ['notnull' => true, 'length' => 36]],
				'register_id'      => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'schema_id'        => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
				'mail_account_id'  => [Types::INTEGER, ['notnull' => true]],
				'mail_message_id'  => [Types::INTEGER, ['notnull' => true]],
				'mail_message_uid' => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
				'subject'          => [Types::STRING, ['notnull' => false, 'length' => 512, 'default' => null]],
				'sender'           => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
				'mail_date'        => [Types::DATETIME, ['notnull' => false, 'default' => null]],
				'metadata'         => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'linked_by'        => [Types::STRING, ['notnull' => true, 'length' => 64]],
				'linked_at'        => [Types::DATETIME, ['notnull' => true]],
			],
			$this->addedColumns
		);
		$this->assertSame(
			['idx_email_object_message', 'idx_email_object', 'idx_email_account_message', 'idx_email_sender', 'idx_email_schema'],
			$this->addedIndexes
		);
		$this->assertSame(
			[
				'idx_email_object_message'  => ['object_uuid', 'mail_account_id', 'mail_message_id', 'mail_message_uid'],
				'idx_email_object'          => ['object_uuid'],
				'idx_email_account_message' => ['mail_account_id', 'mail_message_id'],
				'idx_email_sender'          => ['sender'],
				'idx_email_schema'          => ['schema_id'],
			],
			$this->indexColumns
		);
		$this->assertSame(['Created openregister_email_links table (Tier-2 schema)'], $this->messages);
	}
}//end class
