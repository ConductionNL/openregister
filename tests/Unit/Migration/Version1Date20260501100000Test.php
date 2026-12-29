<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260501100000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The notification history table.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260501100000::class)]
class Version1Date20260501100000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Every column with its type and options, in the order they are added.
	 */
	private const COLUMNS = [
			'id' => ['bigint', ['autoincrement' => true, 'notnull' => true]],
			'rule_id' => ['string', ['notnull' => true, 'length' => 255]],
			'schema_id' => ['string', ['notnull' => false, 'length' => 64]],
			'register_id' => ['string', ['notnull' => false, 'length' => 64]],
			'object_uuid' => ['string', ['notnull' => false, 'length' => 64]],
			'channel' => ['string', ['notnull' => true, 'length' => 32]],
			'recipient' => ['string', ['notnull' => true, 'length' => 255]],
			'subject' => ['text', ['notnull' => false]],
			'status' => ['string', ['notnull' => true, 'length' => 32, 'default' => 'dispatched']],
			'error_message' => ['text', ['notnull' => false]],
			'locale' => ['string', ['notnull' => false, 'length' => 16]],
			'dispatched_at' => ['datetime', ['notnull' => true]],
	];

	/**
	 * Every index: name => [columns, unique].
	 */
	private const INDEXES = [
			'or_notif_hist_obj_idx' => [['object_uuid', 'dispatched_at'], false],
			'or_notif_hist_rule_idx' => [['rule_id', 'dispatched_at'], false],
			'or_notif_hist_recip_idx' => [['recipient', 'dispatched_at'], false],
	];

	public function testTheTableIsCreatedWithEveryColumnThenTheKeyThenTheIndexes(): void {
		$created = [];
		$lines   = $this->runChange(existing: [], created: $created);

		$this->assertSame(['openregister_notification_history'], array_keys($created));
		$calls    = $created['openregister_notification_history'];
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
		$this->assertSame([], $lines);
	}

	public function testAnExistingTableIsLeftAlone(): void {
		$created = [];
		$lines   = $this->runChange(existing: ['openregister_notification_history'], created: $created);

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

		$this->assertSame($schema, (new Version1Date20260501100000())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
