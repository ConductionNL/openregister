<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260525110000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Version1Date20260525110000 creates openregister_talk_links with a fixed set of columns and indexes, and gives an
 * existing table exactly the Tier-2 columns it lacks, in a fixed order, and nothing else.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(Version1Date20260525110000::class)]
class Version1Date20260525110000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * The columns a new table gets, as [name, type, options], in order.
	 */
	private const CREATED_COLUMNS = [
		['id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		['object_uuid', Types::STRING, ['notnull' => true, 'length' => 36]],
		['register_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		['schema_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		['room_token', Types::STRING, ['notnull' => true, 'length' => 64]],
		['room_id', Types::BIGINT, ['notnull' => false, 'default' => null]],
		['room_name', Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		['room_type', Types::INTEGER, ['notnull' => false, 'default' => null]],
		['subtitle', Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		['participant_count', Types::INTEGER, ['notnull' => false, 'default' => null]],
		['last_message_data', Types::TEXT, ['notnull' => false, 'default' => null]],
		['last_activity', Types::DATETIME, ['notnull' => false, 'default' => null]],
		['linked_by', Types::STRING, ['notnull' => true, 'length' => 64]],
		['linked_at', Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The indexes a new table gets, as [method, columns, name], in order.
	 */
	private const CREATED_INDEXES = [
		['addUniqueIndex', ['object_uuid', 'room_token'], 'idx_talk_object_room'],
		['addIndex', ['object_uuid'], 'idx_talk_object'],
		['addIndex', ['room_token'], 'idx_talk_room_token'],
		['addIndex', ['schema_id'], 'idx_talk_schema'],
	];

	/**
	 * The Tier-2 columns the extend path may add, as [name, type, options], in order.
	 */
	private const ADDED_COLUMNS = [
		['schema_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		['subtitle', Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		['participant_count', Types::INTEGER, ['notnull' => false, 'default' => null]],
		['last_message_data', Types::TEXT, ['notnull' => false, 'default' => null]],
		['last_activity', Types::DATETIME, ['notnull' => false, 'default' => null]],
	];

	/**
	 * Calls made on the table double, in order.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $calls = [];

	/**
	 * Output lines, in call order.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	/**
	 * Run the step with or without an existing table holding the given columns.
	 *
	 * @param bool               $exists  Whether the table exists.
	 * @param array<int, string> $columns Columns an existing table has.
	 *
	 * @return ISchemaWrapper|null What the step returned.
	 */
	private function runStep(bool $exists, array $columns=[]): ?ISchemaWrapper {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(
			fn (string $name): bool => in_array($name, $columns, true)
		);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options=[]) {
				$this->calls[] = ['addColumn', $name, $type, $options];
				return $this->createColumnMock();
			}
		);
		foreach (['addIndex', 'addUniqueIndex'] as $method) {
			$table->method($method)->willReturnCallback(
				function (array $cols, ?string $name=null) use ($table, $method) {
					$this->calls[] = [$method, $cols, $name];
					return $table;
				}
			);
		}
		$table->method('setPrimaryKey')->willReturnCallback(
			function (array $cols) use ($table) {
				$this->calls[] = ['setPrimaryKey', $cols];
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_talk_links')->willReturn($exists);
		$schema->method('getTable')->with('openregister_talk_links')->willReturn($table);
		$schema->method('createTable')->with('openregister_talk_links')->willReturn($table);

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->messages[] = $message;
			}
		);

		return (new Version1Date20260525110000())->changeSchema($output, static fn () => $schema, []);
	}

	public function testANewTableGetsEveryColumnThenItsKeyAndIndexes(): void {
		$result = $this->runStep(false);

		$expected = array_map(static fn (array $c): array => array_merge(['addColumn'], $c), self::CREATED_COLUMNS);
		$expected[] = ['setPrimaryKey', ['id']];
		foreach (self::CREATED_INDEXES as $index) {
			$expected[] = $index;
		}

		$this->assertInstanceOf(ISchemaWrapper::class, $result);
		$this->assertSame($expected, $this->calls);
		$this->assertSame(['Created openregister_talk_links table (Tier-2 schema)'], $this->messages);
	}

	public function testAnUpToDateTableGetsNothing(): void {
		$result = $this->runStep(true, array_column(self::ADDED_COLUMNS, 0));

		$this->assertInstanceOf(ISchemaWrapper::class, $result);
		$this->assertSame([], $this->calls);
		$this->assertSame([], $this->messages);
	}

	public function testAnOldTableGetsEveryTierTwoColumnInOrder(): void {
		$result = $this->runStep(true, ['id']);

		$this->assertInstanceOf(ISchemaWrapper::class, $result);
		$added = array_values(array_filter($this->calls, static fn (array $c): bool => $c[0] === 'addColumn'));
		$this->assertSame(array_map(static fn (array $c): array => array_merge(['addColumn'], $c), self::ADDED_COLUMNS), $added);
		$this->assertSame(
			array_map(static fn (array $c): string => 'Added '.$c[0].' column to openregister_talk_links', self::ADDED_COLUMNS),
			$this->messages
		);
	}

	public function testOnlyTheMissingColumnsAreAddedWithTheirIndex(): void {
		$names   = array_column(self::ADDED_COLUMNS, 0);
		$present = array_slice($names, 1);
		$this->runStep(true, $present);

		$this->assertSame(
			[
				array_merge(['addColumn'], self::ADDED_COLUMNS[0]),
				['addIndex', [$names[0]], 'idx_talk_schema'],
			],
			$this->calls
		);
		$this->assertSame(['Added '.$names[0].' column to openregister_talk_links'], $this->messages);
	}
}//end class
