<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251107160000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The uuid column and its index on file_texts.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251107160000::class)]
class Version1Date20251107160000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLE = 'openregister_file_texts';

	public function testTheColumnAndItsIndexAreAdded(): void {
		$calls = [];
		$lines = $this->runChange(table: $this->table(columns: [], indexes: [], calls: $calls));

		$this->assertSame(
			[
				['uuid', Types::STRING, ['notnull' => false, 'length' => 36, 'comment' => 'Unique identifier for external referencing']],
				['file_texts_uuid_idx', ['uuid']],
			],
			$calls
		);
		// The column exists once added, so the closing check reports it too, as it always has.
		$this->assertSame(
			[
				'📄 Adding UUID column to file_texts table...',
				'✅ Added UUID column to file_texts table',
				'ℹ️  UUID column already exists in file_texts table',
			],
			$lines
		);
	}

	public function testAnExistingIndexIsNotAddedAgain(): void {
		$calls = [];
		$this->runChange(table: $this->table(columns: [], indexes: ['file_texts_uuid_idx'], calls: $calls));

		$this->assertSame(['uuid'], array_column($calls, 0));
	}

	public function testAnExistingColumnIsOnlyReported(): void {
		$calls = [];
		$lines = $this->runChange(table: $this->table(columns: ['uuid'], indexes: [], calls: $calls));

		$this->assertSame([], $calls);
		$this->assertSame(
			['📄 Adding UUID column to file_texts table...', 'ℹ️  UUID column already exists in file_texts table'],
			$lines
		);
	}

	public function testAMissingTableIsLeftAlone(): void {
		$this->assertSame(['📄 Adding UUID column to file_texts table...'], $this->runChange(table: null));
	}

	/**
	 * A table double with these columns and indexes; what is added to it, it then has.
	 *
	 * @param list<string> $columns The columns it has.
	 * @param list<string> $indexes The indexes it has.
	 * @param list<array>  $calls   Receives one entry per addColumn or addIndex.
	 *
	 * @return mixed The double.
	 */
	private function table(array $columns, array $indexes, array &$calls): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static function (string $name) use (&$columns): bool {
			return in_array($name, $columns, true);
		});
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) use (&$calls, &$columns) {
			$calls[]   = [$name, $type, $options];
			$columns[] = $name;
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(static function (array $cols, string $name) use (&$calls, $table) {
			$calls[] = [$name, $cols];
			return $table;
		});
		return $table;
	}

	/**
	 * Run the schema change on a schema holding this table, or none.
	 *
	 * @param mixed $table The table double, or null.
	 *
	 * @return list<string> The info lines written.
	 */
	private function runChange(mixed $table): array {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(fn (string $name): bool => $name === self::TABLE && $table !== null);
		$schema->method('getTable')->willReturnCallback(static fn (): mixed => $table);

		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});

		$this->assertSame($schema, (new Version1Date20251107160000())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
