<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260615000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The case tokens and analytics series tables.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260615000000::class)]
class Version1Date20260615000000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Per table, in creation order: every column with its type and options, and every index (name => [columns, unique]).
	 */
	private const TABLES = [
		'openregister_case_tokens' => [
			'columns' => [
				'id' => ['bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				'token' => ['string', ['notnull' => true, 'length' => 64]],
				'object_uuid' => ['string', ['notnull' => true, 'length' => 64]],
				'register_id' => ['bigint', ['notnull' => false, 'unsigned' => true]],
				'schema_id' => ['bigint', ['notnull' => false, 'unsigned' => true]],
				'label' => ['string', ['notnull' => false, 'length' => 255]],
				'created_by' => ['string', ['notnull' => false, 'length' => 64]],
				'created_at' => ['datetime', ['notnull' => false]],
				'expires_at' => ['datetime', ['notnull' => false]],
				'revoked_at' => ['datetime', ['notnull' => false]],
			],
			'indexes' => [
				'idx_or_casetok_token' => [['token'], true],
				'idx_or_casetok_object' => [['object_uuid'], false],
			],
		],
		'openregister_analytics_series' => [
			'columns' => [
				'id' => ['bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				'series_key' => ['string', ['notnull' => true, 'length' => 128]],
				'register_id' => ['bigint', ['notnull' => false, 'unsigned' => true]],
				'schema_id' => ['bigint', ['notnull' => false, 'unsigned' => true]],
				'title' => ['string', ['notnull' => false, 'length' => 255]],
				'chart_type' => ['string', ['notnull' => true, 'length' => 32, 'default' => 'line']],
				'labels' => ['text', ['notnull' => false]],
				'datasets' => ['text', ['notnull' => false]],
				'visibility' => ['string', ['notnull' => true, 'length' => 16, 'default' => 'private']],
				'created_by' => ['string', ['notnull' => false, 'length' => 64]],
				'created_at' => ['datetime', ['notnull' => false]],
				'updated_at' => ['datetime', ['notnull' => false]],
			],
			'indexes' => [
				'idx_or_anaser_key' => [['series_key'], true],
				'idx_or_anaser_scope' => [['register_id', 'schema_id'], false],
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

		$this->assertSame(['Created openregister_case_tokens table', 'Created openregister_analytics_series table'], $lines);
	}

	public function testOnlyMissingTablesAreCreated(): void {
		$created = [];
		$lines   = $this->runChange(existing: ['openregister_case_tokens'], created: $created);

		$this->assertSame(['openregister_analytics_series'], array_keys($created));
		$this->assertNotContains('Created openregister_case_tokens table', $lines);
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

		$this->assertSame($schema, (new Version1Date20260615000000())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
