<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251201120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The organisation column and its index on views.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251201120000::class)]
class Version1Date20251201120000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheColumnAndIndexAreAddedAndReported(): void {
		$calls = [];
		$lines = $this->runChange(table: $this->table(hasColumn: false, calls: $calls));

		$this->assertSame(
			[
				['organisation', Types::STRING, ['notnull' => false, 'length' => 36, 'default' => null, 'comment' => 'Organisation UUID for multi-tenancy']],
				['views_organisation_index', ['organisation']],
			],
			$calls
		);
		// The column exists once added, so the closing check reports it too, as it always has.
		$this->assertSame(
			[
				'🔧 Adding organisation column to openregister_views table...',
				'✅ Added organisation column to openregister_views table',
				'ℹ️  Organisation column already exists in openregister_views table',
			],
			$lines
		);
	}

	public function testAnExistingColumnIsOnlyReported(): void {
		$calls = [];
		$lines = $this->runChange(table: $this->table(hasColumn: true, calls: $calls));

		$this->assertSame([], $calls);
		$this->assertSame(['ℹ️  Organisation column already exists in openregister_views table'], $lines);
	}

	public function testAMissingTableIsReported(): void {
		$this->assertSame(['ℹ️  openregister_views table does not exist, skipping...'], $this->runChange(table: null));
	}

	/**
	 * A views table double; what is added to it, it then has.
	 *
	 * @param bool        $hasColumn Whether it has the organisation column.
	 * @param list<array> $calls     Receives one entry per addition.
	 *
	 * @return mixed The double.
	 */
	private function table(bool $hasColumn, array &$calls): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static function () use (&$hasColumn): bool {
			return $hasColumn;
		});
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) use (&$calls, &$hasColumn) {
			$calls[]   = [$name, $type, $options];
			$hasColumn = true;
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(static function (array $columns, string $index) use (&$calls, $table) {
			$calls[] = [$index, $columns];
			return $table;
		});
		return $table;
	}

	/**
	 * Run the change on a schema holding this views table, or none.
	 *
	 * @param mixed $table The table double, or null.
	 *
	 * @return list<string> The info lines written.
	 */
	private function runChange(mixed $table): array {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn($table !== null);
		$schema->method('getTable')->willReturnCallback(static fn (): mixed => $table);

		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});

		$this->assertSame($schema, (new Version1Date20251201120000())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
