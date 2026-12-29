<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250908174500;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The unique uuid index on objects.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250908174500::class)]
class Version1Date20250908174500Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheIndexIsAddedAndReported(): void {
		$table = $this->table(hasColumn: true, hasIndex: false);
		$table->expects($this->once())->method('addUniqueIndex')->with(['uuid'], 'unique_uuid');

		$this->assertSame(
			[
				'🔧 Adding UNIQUE constraint on UUID field...',
				'✅ Added UNIQUE constraint on uuid field',
				'🎯 This enables proper bulk update operations',
				'🚀 INSERT...ON DUPLICATE KEY UPDATE will now work correctly',
			],
			$this->runChange(table: $table)
		);
	}

	public function testARefusedIndexIsReportedAndTheMigrationContinues(): void {
		$table = $this->table(hasColumn: true, hasIndex: false);
		$table->method('addUniqueIndex')->willThrowException(new RuntimeException('duplicate values'));

		$this->assertSame(
			[
				'🔧 Adding UNIQUE constraint on UUID field...',
				'❌ Could not create UUID unique constraint: duplicate values',
				'⚠️  This may cause duplicate object creation during imports',
				'ℹ️  Migration continuing without UUID constraint',
			],
			$this->runChange(table: $table)
		);
	}

	public function testAnExistingIndexIsReported(): void {
		$table = $this->table(hasColumn: true, hasIndex: true);
		$table->expects($this->never())->method('addUniqueIndex');

		$this->assertSame(
			['🔧 Adding UNIQUE constraint on UUID field...', 'ℹ️  UUID unique constraint already exists'],
			$this->runChange(table: $table)
		);
	}

	public function testAMissingColumnIsReported(): void {
		$table = $this->table(hasColumn: false, hasIndex: false);
		$table->expects($this->never())->method('addUniqueIndex');

		$this->assertSame(
			['🔧 Adding UNIQUE constraint on UUID field...', '⚠️  UUID column not found - cannot add unique constraint'],
			$this->runChange(table: $table)
		);
	}

	public function testAMissingTableIsReported(): void {
		$this->assertSame(
			['⚠️  openregister_objects table not found', '🎉 UUID unique constraint migration completed'],
			$this->runChange(table: null)
		);
	}

	/**
	 * An objects table double with or without the uuid column and the unique index.
	 *
	 * @param bool $hasColumn Whether it has the uuid column.
	 * @param bool $hasIndex  Whether it has the unique_uuid index.
	 *
	 * @return mixed The double.
	 */
	private function table(bool $hasColumn, bool $hasIndex): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('uuid')->willReturn($hasColumn);
		$table->method('hasIndex')->with('unique_uuid')->willReturn($hasIndex);
		return $table;
	}

	/**
	 * Run the change on a schema holding this objects table, or none.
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

		$this->assertSame($schema, (new Version1Date20250908174500())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
