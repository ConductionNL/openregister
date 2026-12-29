<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260713000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The scheduled reports table.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260713000000::class)]
class Version1Date20260713000000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Every column with its type and options, in the order they are added.
	 */
	private const COLUMNS = [
			'id' => ['bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
			'owner' => ['string', ['notnull' => true, 'length' => 64]],
			'name' => ['string', ['notnull' => true, 'length' => 255]],
			'register_id' => ['bigint', ['notnull' => true, 'unsigned' => true]],
			'schema_id' => ['bigint', ['notnull' => false, 'unsigned' => true]],
			'filters' => ['text', ['notnull' => false]],
			'format' => ['string', ['notnull' => true, 'length' => 16]],
			'schedule_type' => ['string', ['notnull' => true, 'length' => 16]],
			'schedule_hour' => ['smallint', ['notnull' => true, 'default' => 0]],
			'schedule_day_of_week' => ['smallint', ['notnull' => false]],
			'schedule_day_of_month' => ['smallint', ['notnull' => false]],
			'delivery_folder' => ['string', ['notnull' => true, 'length' => 512, 'default' => 'Reports/']],
			'enabled' => ['boolean', ['notnull' => true, 'default' => true]],
			'last_run_at' => ['datetime', ['notnull' => false]],
			'last_status' => ['string', ['notnull' => false, 'length' => 16]],
			'last_error' => ['text', ['notnull' => false]],
			'created_at' => ['datetime', ['notnull' => true]],
			'updated_at' => ['datetime', ['notnull' => true]],
	];

	/**
	 * Every index: name => [columns, unique].
	 */
	private const INDEXES = [
			'idx_or_sched_report_owner' => [['owner'], false],
			'idx_or_sched_report_enabled' => [['enabled'], false],
	];

	public function testTheTableIsCreatedWithEveryColumnThenTheKeyThenTheIndexes(): void {
		$created = [];
		$lines   = $this->runChange(existing: [], created: $created);

		$this->assertSame(['openregister_scheduled_reports'], array_keys($created));
		$calls    = $created['openregister_scheduled_reports'];
		$expected = [];
		foreach (self::COLUMNS as $column => [$type, $options]) {
			$expected[] = ['column', $column, $type, $options];
		}

		$expected[] = ['primary', ['id']];
		foreach (self::INDEXES as $name => [$columns, $unique]) {
			$kind = 'index';
			if ($unique === true) {
				$kind = 'unique';
			}

			$expected[] = [$kind, $columns, $name];
		}

		$this->assertSame($expected, $calls);
		$this->assertSame(['Created openregister_scheduled_reports table'], $lines);
	}

	public function testAnExistingTableIsLeftAlone(): void {
		$created = [];
		$lines   = $this->runChange(existing: ['openregister_scheduled_reports'], created: $created);

		$this->assertSame([], $created);
		$this->assertSame([], $lines);
	}

	/**
	 * Run the change on a schema holding these tables; a created table exists from then on.
	 *
	 * @param list<string>                     $existing The tables that exist beforehand.
	 * @param array<string, list<list<mixed>>> $created  Receives, per created table, every call on it in order.
	 *
	 * @return list<string> The info lines written.
	 */
	private function runChange(array $existing, array &$created): array {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static function (string $name) use (&$existing): bool {
			return in_array($name, $existing, true);
		});
		$schema->method('createTable')->willReturnCallback(function (string $name) use (&$existing, &$created) {
			$existing[]     = $name;
			$created[$name] = [];
			$table          = $this->createTableMock();
			$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options) use (&$created, $name) {
				$created[$name][] = ['column', $column, $type, $options];
				return $this->createColumnMock();
			});
			$table->method('setPrimaryKey')->willReturnCallback(static function (array $columns) use (&$created, $name, $table) {
				$created[$name][] = ['primary', $columns];
				return $table;
			});
			$table->method('addIndex')->willReturnCallback(static function (array $columns, string $index) use (&$created, $name, $table) {
				$created[$name][] = ['index', $columns, $index];
				return $table;
			});
			$table->method('addUniqueIndex')->willReturnCallback(static function (array $columns, string $index) use (&$created, $name, $table) {
				$created[$name][] = ['unique', $columns, $index];
				return $table;
			});
			return $table;
		});

		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});

		$this->assertSame($schema, (new Version1Date20260713000000())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
