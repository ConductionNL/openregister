<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260106000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The mappings table.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260106000000::class)]
class Version1Date20260106000000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Every column with its type and options, in the order they are added.
	 */
	private const COLUMNS = [
			'id' => ['bigint', ['autoincrement' => true, 'notnull' => true]],
			'uuid' => ['string', ['notnull' => true, 'length' => 255]],
			'reference' => ['string', ['notnull' => false, 'length' => 255]],
			'version' => ['string', ['notnull' => true, 'length' => 255, 'default' => '0.0.1']],
			'name' => ['string', ['notnull' => true, 'length' => 255]],
			'description' => ['text', ['notnull' => false]],
			'mapping' => ['json', ['notnull' => false]],
			'unset' => ['json', ['notnull' => false]],
			'cast' => ['json', ['notnull' => false]],
			'pass_through' => ['boolean', ['notnull' => true, 'default' => false]],
			'configurations' => ['json', ['notnull' => false]],
			'slug' => ['string', ['notnull' => false, 'length' => 255]],
			'organisation' => ['string', ['notnull' => false, 'length' => 255]],
			'created' => ['datetime', ['notnull' => true, 'default' => 'CURRENT_TIMESTAMP']],
			'updated' => ['datetime', ['notnull' => true, 'default' => 'CURRENT_TIMESTAMP']],
	];

	/**
	 * Every index: name => [columns, unique].
	 */
	private const INDEXES = [
			'openreg_mappings_uuid_idx' => [['uuid'], false],
			'openreg_mappings_name_idx' => [['name'], false],
			'openreg_mappings_slug_idx' => [['slug'], false],
			'openreg_mappings_org_idx' => [['organisation'], false],
	];

	public function testTheTableIsCreatedWithEveryColumnThenTheKeyThenTheIndexes(): void {
		$created = [];
		$lines   = $this->runChange(existing: [], created: $created);

		$this->assertSame(['openregister_mappings'], array_keys($created));
		$calls    = $created['openregister_mappings'];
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
		$this->assertSame(
			[
				'📋 Creating openregister_mappings table...',
				'   ✓ Table openregister_mappings created successfully',
				'   ℹ️  Table openregister_mappings already exists, skipping',
			],
			$lines
		);
	}

	public function testAnExistingTableIsLeftAlone(): void {
		$created = [];
		$lines   = $this->runChange(existing: ['openregister_mappings'], created: $created);

		$this->assertSame([], $created);
		$this->assertSame(['   ℹ️  Table openregister_mappings already exists, skipping'], $lines);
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

		$this->assertSame($schema, (new Version1Date20260106000000())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
