<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260326000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every call the seven-table migration makes on an empty schema, in order, against a recorded golden file.
 *
 * The golden file was written from the migration as it was before its table definitions moved into a
 * constant, so each column's type and options, the primary key, every index (unique or not, its name and
 * columns) and the order of all of them stay exactly as they were.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260326000000::class)]
class Version1Date20260326000000GoldenTest extends TestCase {
	use SchemaTableMockTrait;

	private const GOLDEN = __DIR__ . '/fixtures/Version1Date20260326000000.golden.json';

	/**
	 * Every call, as [table, method, arguments...], in the order the migration made it.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $calls = [];

	public function testAnEmptySchemaGetsExactlyTheRecordedTables(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->method('createTable')->willReturnCallback(fn (string $name) => $this->recordingTable($name));

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->calls[] = ['output', 'info', $message];
		});

		(new Version1Date20260326000000())->changeSchema($output, static fn () => $schema, []);

		$this->assertSame(json_decode((string) file_get_contents(self::GOLDEN), true), $this->calls);
	}

	public function testTheGoldenFileCoversAllSevenTables(): void {
		$golden  = json_decode((string) file_get_contents(self::GOLDEN), true);
		$created = array_values(array_filter($golden, static fn (array $call): bool => $call[1] === 'createTable'));

		$this->assertCount(7, $created);
		$this->assertGreaterThan(100, count($golden));
	}

	/**
	 * A table double that records every call made on it.
	 *
	 * @param string $name The table name.
	 *
	 * @return mixed The double.
	 */
	private function recordingTable(string $name): mixed {
		$this->calls[] = [$name, 'createTable'];
		$table = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options) use ($name) {
			$this->calls[] = [$name, 'addColumn', $column, $type, $options];
			return $this->createColumnMock();
		});
		$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use ($name, $table) {
			$this->calls[] = [$name, 'setPrimaryKey', $columns];
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(function (array $columns, string $index) use ($name, $table) {
			$this->calls[] = [$name, 'addUniqueIndex', $columns, $index];
			return $table;
		});
		$table->method('addIndex')->willReturnCallback(function (array $columns, string $index) use ($name, $table) {
			$this->calls[] = [$name, 'addIndex', $columns, $index];
			return $table;
		});
		return $table;
	}
}
