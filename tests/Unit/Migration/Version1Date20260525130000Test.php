<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260525130000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The extend path of Version1Date20260525130000: an existing openregister_poll_links table gets exactly the
 * columns and indexes it is missing, in a fixed order, and nothing else.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(Version1Date20260525130000::class)]
class Version1Date20260525130000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * The columns the extend path may add, in the order it adds them.
	 */
	private const COLUMNS = ['poll_title', 'poll_type', 'deadline', 'voter_count', 'option_count', 'closed'];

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
				return $table;
			}
		);
		$table->method('addUniqueIndex')->willReturnCallback(
			function (array $cols, ?string $name = null) use ($table) {
				$this->addedIndexes[] = (string) $name;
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
		$schema->method('hasTable')->with('openregister_poll_links')->willReturn(true);
		$schema->method('getTable')->with('openregister_poll_links')->willReturn($table);
		$schema->expects($this->never())->method('createTable');

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->messages[] = $message;
			}
		);

		return (new Version1Date20260525130000())->changeSchema($output, static fn () => $schema, []);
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
		$expected = array_map(static fn (string $c): string => 'Added '.$c.' column to openregister_poll_links', self::COLUMNS);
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
		$this->assertSame('Added schema_id column to openregister_poll_links', $this->messages[0]);
		$this->assertSame(['idx_poll_schema'], $this->addedIndexes);
	}

	public function testAMissingTableIsCreatedWithEveryColumnAndIndex(): void {
		$table = $this->recordingTable(columns: [], indexes: []);
		$table->expects($this->once())->method('setPrimaryKey')->with(['id']);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_poll_links')->willReturnOnConsecutiveCalls(false, true);
		$schema->expects($this->once())->method('createTable')->with('openregister_poll_links')->willReturn($table);
		$schema->method('getTable')->with('openregister_poll_links')->willReturn($table);

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->messages[] = $message;
			}
		);

		$result = (new Version1Date20260525130000())->changeSchema($output, static fn () => $schema, []);

		$this->assertSame($schema, $result);
		$this->assertSame(
			[
				'id'           => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				'object_uuid'  => [Types::STRING, ['notnull' => true, 'length' => 36]],
				'register_id'  => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'schema_id'    => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
				'poll_id'      => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'poll_title'   => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
				'poll_type'    => [Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null]],
				'deadline'     => [Types::DATETIME, ['notnull' => false, 'default' => null]],
				'voter_count'  => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
				'option_count' => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
				'closed'       => [Types::BOOLEAN, ['notnull' => true, 'default' => false]],
				'linked_by'    => [Types::STRING, ['notnull' => true, 'length' => 64]],
				'linked_at'    => [Types::DATETIME, ['notnull' => true]],
			],
			$this->addedColumns
		);
		$this->assertSame(['idx_poll_object_poll', 'idx_poll_object', 'idx_poll_poll', 'idx_poll_schema'], $this->addedIndexes);
		$this->assertSame(['Created openregister_poll_links table (Tier-2 schema)'], $this->messages);
	}
}//end class
