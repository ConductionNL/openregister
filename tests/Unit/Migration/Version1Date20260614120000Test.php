<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260614120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The schema changelog, schema runs and schema run entries tables.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260614120000::class)]
class Version1Date20260614120000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Per table, in creation order: every column with its type and options, and every index (name => [columns, unique]).
	 */
	private const TABLES = [
		'openregister_schema_changelog' => [
			'columns' => [
				'id' => ['bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				'schema_id' => ['bigint', ['notnull' => true, 'unsigned' => true]],
				'version' => ['string', ['notnull' => false, 'length' => 32]],
				'classification' => ['string', ['notnull' => false, 'length' => 16]],
				'changes' => ['text', ['notnull' => false]],
				'actor' => ['string', ['notnull' => false, 'length' => 64]],
				'acknowledged_by' => ['string', ['notnull' => false, 'length' => 64]],
				'acknowledged_at' => ['datetime', ['notnull' => false]],
				'created' => ['datetime', ['notnull' => false]],
			],
			'indexes' => [
				'idx_or_schchg_schema' => [['schema_id'], false],
			],
		],
		'openregister_schema_runs' => [
			'columns' => [
				'id' => ['bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				'uuid' => ['string', ['notnull' => false, 'length' => 36]],
				'schema_id' => ['bigint', ['notnull' => true, 'unsigned' => true]],
				'register_id' => ['bigint', ['notnull' => false, 'unsigned' => true]],
				'type' => ['string', ['notnull' => true, 'length' => 16]],
				'state' => ['string', ['notnull' => true, 'length' => 16, 'default' => 'draft']],
				'proposed_definition' => ['text', ['notnull' => false]],
				'plan' => ['text', ['notnull' => false]],
				'options' => ['text', ['notnull' => false]],
				'processed' => ['integer', ['notnull' => true, 'default' => 0, 'unsigned' => true]],
				'total' => ['integer', ['notnull' => true, 'default' => 0, 'unsigned' => true]],
				'cursor' => ['bigint', ['notnull' => true, 'default' => 0, 'unsigned' => true]],
				'report' => ['text', ['notnull' => false]],
				'started_by' => ['string', ['notnull' => false, 'length' => 64]],
				'rolled_back_from' => ['bigint', ['notnull' => false, 'unsigned' => true]],
				'created' => ['datetime', ['notnull' => false]],
				'updated' => ['datetime', ['notnull' => false]],
			],
			'indexes' => [
				'idx_or_schrun_uuid' => [['uuid'], true],
				'idx_or_schrun_sch_state' => [['schema_id', 'state'], false],
			],
		],
		'openregister_schema_run_entries' => [
			'columns' => [
				'id' => ['bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				'run_id' => ['bigint', ['notnull' => true, 'unsigned' => true]],
				'object_uuid' => ['string', ['notnull' => false, 'length' => 36]],
				'outcome' => ['string', ['notnull' => false, 'length' => 16]],
				'message' => ['text', ['notnull' => false]],
				'pre_version' => ['string', ['notnull' => false, 'length' => 64]],
				'post_version' => ['string', ['notnull' => false, 'length' => 64]],
				'pre_data' => ['text', ['notnull' => false]],
			],
			'indexes' => [
				'idx_or_schrunent_run' => [['run_id'], false],
				'idx_or_schrunent_outcome' => [['run_id', 'outcome'], false],
			],
		],
	];

	public function testEveryTableIsCreatedWithItsColumnsThenTheKeyThenTheIndexesAndReported(): void {
		$created = [];
		$lines   = $this->runChange(existing: [], created: $created);

		$this->assertSame(array_keys(self::TABLES), array_keys($created));
		foreach (self::TABLES as $tableName => $table) {
			$this->assertSame($this->expectedCalls(table: $table), $created[$tableName], $tableName);
		}

		$this->assertSame(
			[
				'Created openregister_schema_changelog table',
				'Created openregister_schema_runs table',
				'Created openregister_schema_run_entries table',
			],
			$lines
		);
	}

	public function testOnlyMissingTablesAreCreated(): void {
		$created = [];
		$lines   = $this->runChange(existing: ['openregister_schema_changelog'], created: $created);

		$this->assertSame(['openregister_schema_runs', 'openregister_schema_run_entries'], array_keys($created));
		$this->assertNotContains('Created openregister_schema_changelog table', $lines);
	}

	/**
	 * The calls a table's shape should produce: its columns, the `id` primary key, then its indexes.
	 *
	 * @param array<string, array<string, mixed>> $table The table's columns and indexes.
	 *
	 * @return list<list<mixed>> The expected calls in order.
	 */
	private function expectedCalls(array $table): array {
		$expected = [];
		foreach ($table['columns'] as $column => [$type, $options]) {
			$expected[] = ['column', $column, $type, $options];
		}

		$expected[] = ['primary', ['id']];
		foreach ($table['indexes'] as $name => [$columns, $unique]) {
			$kind = 'index';
			if ($unique === true) {
				$kind = 'unique';
			}

			$expected[] = [$kind, $columns, $name];
		}

		return $expected;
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

		$this->assertSame($schema, (new Version1Date20260614120000())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
