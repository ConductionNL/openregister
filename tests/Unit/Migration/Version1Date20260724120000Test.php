<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260724120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The flow runs table.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260724120000::class)]
class Version1Date20260724120000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Every column with its type and options, in the order they are added.
	 */
	private const COLUMNS = [
			'id' => ['bigint', ['autoincrement' => true, 'notnull' => true, 'length' => 20]],
			'uuid' => ['string', ['notnull' => true, 'length' => 36]],
			'flow_id' => ['string', ['notnull' => true, 'length' => 255]],
			'status' => ['string', ['notnull' => true, 'length' => 32]],
			'marking' => ['json', ['notnull' => false, 'default' => null]],
			'items' => ['json', ['notnull' => false, 'default' => null]],
			'context' => ['json', ['notnull' => false, 'default' => null]],
			'log' => ['json', ['notnull' => false, 'default' => null]],
			'subject_uuid' => ['string', ['notnull' => false, 'length' => 64, 'default' => null]],
			'subject_register' => ['string', ['notnull' => false, 'length' => 255, 'default' => null]],
			'subject_schema' => ['string', ['notnull' => false, 'length' => 255, 'default' => null]],
			'triggered_by' => ['string', ['notnull' => false, 'length' => 64, 'default' => null]],
			'trigger' => ['string', ['notnull' => false, 'length' => 255, 'default' => null]],
			'organisation' => ['string', ['notnull' => false, 'length' => 64, 'default' => null]],
			'error' => ['text', ['notnull' => false, 'default' => null]],
			'resume_at' => ['datetime', ['notnull' => false, 'default' => null]],
			'parent_run_uuid' => ['string', ['notnull' => false, 'length' => 36, 'default' => null]],
			'created' => ['datetime', ['notnull' => false, 'default' => null]],
			'updated' => ['datetime', ['notnull' => false, 'default' => null]],
	];

	/**
	 * Every index: name => [columns, unique].
	 */
	private const INDEXES = [
			'or_flowrun_uuid_idx' => [['uuid'], true],
			'or_flowrun_status_idx' => [['status', 'id'], false],
			'or_flowrun_due_idx' => [['status', 'resume_at'], false],
			'or_flowrun_flow_idx' => [['flow_id', 'id'], false],
			'or_flowrun_updated_idx' => [['updated'], false],
			'or_flowrun_parent_idx' => [['parent_run_uuid'], false],
	];

	public function testTheTableIsCreatedWithEveryColumnThenTheKeyThenTheIndexes(): void {
		$created = [];
		$lines   = $this->runChange(existing: [], created: $created);

		$this->assertSame(['openregister_flow_runs'], array_keys($created));
		$calls    = $created['openregister_flow_runs'];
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
		$this->assertSame(['Created openregister_flow_runs table'], $lines);
	}

	public function testAnExistingTableIsLeftAlone(): void {
		$created = [];
		$lines   = $this->runChange(existing: ['openregister_flow_runs'], created: $created);

		$this->assertSame([], $created);
		$this->assertSame(['openregister_flow_runs already exists, skipping...'], $lines);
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

		$this->assertSame($schema, (new Version1Date20260724120000())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
