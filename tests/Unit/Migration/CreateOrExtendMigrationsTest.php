<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every migration step that creates a table when it is missing and extends it when it is there.
 *
 * Found by reading lib/Migration: a step whose source both creates and reads a table, adds
 * columns or indexes, and does not drop or change anything, touch rows or take constructor
 * services (the integration link tables, among others). On an empty schema each created table
 * must get one primary key over its own columns and indexes over columns it has; on a schema
 * whose tables already hold every column and index the step must create and add nothing.
 *
 * @coversNothing Contract over many migration classes; the per-class tests name their own.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class CreateOrExtendMigrationsTest extends TestCase {
	use SchemaTableMockTrait;

	private const OUT_OF_SCOPE = '/__construct|dropTable|dropColumn|dropIndex|changeColumn|modifyColumn|executeStatement|'
		. 'executeQuery|executeUpdate|getQueryBuilder|Server::get|\\\\OC::|getColumn\(/';

	/**
	 * Steps the discovery finds that derive a table from another one instead of creating or extending it.
	 *
	 * Version1Date20261228140000 copies the live audit table's columns into the archive table, so on an
	 * empty schema there is nothing to copy and it creates nothing, and it never extends the archive.
	 * AuditTrailArchiveTableTest covers it on its own.
	 *
	 * @var array<int, string>
	 */
	private const DERIVED = ['Version1Date20261228140000'];

	/**
	 * What each created table received.
	 *
	 * @var array<string, array<string, array>>
	 */
	private array $created = [];

	/**
	 * Columns and indexes added to tables that already existed.
	 *
	 * @var array<int, string>
	 */
	private array $added = [];

	/**
	 * The create-or-extend steps, by class.
	 *
	 * @return array<string, array{0: class-string}>
	 */
	public static function createOrExtendProvider(): array {
		$steps = [];
		foreach (glob(__DIR__ . '/../../../lib/Migration/Version*.php') as $file) {
			$source = (string) file_get_contents($file);
			if (str_contains($source, 'createTable(') === false || str_contains($source, 'getTable(') === false) {
				continue;
			}

			if (in_array(basename($file, '.php'), self::DERIVED, true) === true) {
				continue;
			}

			if (preg_match('/->add(Column|Index|UniqueIndex)\(/', $source) !== 1 || preg_match(self::OUT_OF_SCOPE, $source) === 1) {
				continue;
			}

			$steps[basename($file, '.php')] = ['OCA\\OpenRegister\\Migration\\' . basename($file, '.php')];
		}

		return $steps;
	}

	public function testTheDiscoveryFindsSteps(): void {
		$this->assertGreaterThan(10, count(self::createOrExtendProvider()));
	}

	/**
	 * On an empty schema every created table is well formed.
	 *
	 * @param class-string $class The migration step.
	 *
	 * @return void
	 */
	#[DataProvider('createOrExtendProvider')]
	public function testOnAnEmptySchemaEveryCreatedTableIsWellFormed(string $class): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(fn (string $name): bool => isset($this->created[$name]));
		$schema->method('createTable')->willReturnCallback(fn (string $name) => $this->recordingTable($name));
		// A table the step reads without creating (an older table it extends) is a bare existing one.
		$schema->method('getTable')->willReturnCallback(
			fn (string $name) => ($this->created[$name]['double'] ?? $this->createTableMock())
		);

		$this->assertSame($schema, (new $class())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));

		$this->assertNotSame([], $this->created, $class . ' created no table on an empty schema');
		foreach ($this->created as $name => $table) {
			$this->assertCount(1, $table['primary'], $name . ': exactly one primary key');
			$this->assertSame(array_unique($table['columns']), $table['columns'], $name . ': a column added twice');
			foreach (array_merge($table['primary'], array_values($table['indexes'])) as $columns) {
				foreach ($columns as $column) {
					$this->assertContains($column, $table['columns'], $name . ': key or index over a missing column');
				}
			}
		}
	}

	/**
	 * A fully migrated schema gets nothing created or added.
	 *
	 * @param class-string $class The migration step.
	 *
	 * @return void
	 */
	#[DataProvider('createOrExtendProvider')]
	public function testAFullyMigratedSchemaGetsNothing(string $class): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(true);
		$table->method('hasIndex')->willReturn(true);
		$table->method('addColumn')->willReturnCallback(function (string $name) {
			$this->added[] = 'column ' . $name;
			return $this->createColumnMock();
		});
		foreach (['addIndex', 'addUniqueIndex'] as $method) {
			$table->method($method)->willReturnCallback(function (array $columns, ?string $name = null) use ($table) {
				$this->added[] = 'index ' . ($name ?? implode(',', $columns));
				return $table;
			});
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturn($table);
		$schema->expects($this->never())->method('createTable');

		$this->assertSame($schema, (new $class())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
		$this->assertSame([], $this->added, $class . ' added to a table that already has it');
	}

	/**
	 * A table double that records what is added to it and answers from that record.
	 *
	 * @param string $name The table name.
	 *
	 * @return mixed The double.
	 */
	private function recordingTable(string $name): mixed {
		$this->assertArrayNotHasKey($name, $this->created, $name . ' created twice');
		$table = $this->createTableMock();
		$this->created[$name] = ['columns' => [], 'primary' => [], 'indexes' => [], 'double' => $table];
		$table->method('hasColumn')->willReturnCallback(fn (string $column): bool => in_array($column, $this->created[$name]['columns'], true));
		$table->method('hasIndex')->willReturnCallback(fn (string $index): bool => isset($this->created[$name]['indexes'][$index]));
		$table->method('addColumn')->willReturnCallback(function (string $column) use ($name) {
			$this->created[$name]['columns'][] = $column;
			return $this->createColumnMock();
		});
		$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use ($name, $table) {
			$this->created[$name]['primary'][] = $columns;
			return $table;
		});
		foreach (['addIndex', 'addUniqueIndex'] as $method) {
			$table->method($method)->willReturnCallback(function (array $columns, ?string $index = null) use ($name, $table) {
				$this->created[$name]['indexes'][$index ?? implode('_', $columns)] = $columns;
				return $table;
			});
		}

		return $table;
	}
}
