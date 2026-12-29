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
 * Every migration step that only creates tables, run against an empty and a fully migrated schema.
 *
 * The steps are found by reading lib/Migration: a step whose source creates a table (itself or through
 * a TableBlueprint) and neither alters an existing one (`getTable`, `dropTable`), touches rows, nor
 * takes constructor services is in scope, so a new step of that kind is covered without editing this test. On an empty
 * schema each created table must get exactly one primary key, unique column names, and indexes
 * over columns it has; on a schema where those tables exist the step must create nothing and
 * hand the schema back.
 *
 * @coversNothing Contract over many migration classes; the per-class tests name their own.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class CreateOnlyMigrationsTest extends TestCase {
	use SchemaTableMockTrait;

	private const OUT_OF_SCOPE = '/getTable|__construct|dropTable|executeStatement|executeQuery|getQueryBuilder|Server::get|\\\\OC::/';

	/**
	 * What each created table received.
	 *
	 * @var array<string, array<string, array>>
	 */
	private array $created = [];

	/**
	 * The create-only steps, by class.
	 *
	 * @return array<string, array{0: class-string}>
	 */
	public static function createOnlyProvider(): array {
		$steps = [];
		foreach (glob(__DIR__ . '/../../../lib/Migration/Version*.php') as $file) {
			$source = (string) file_get_contents($file);
			if (self::createsATable(source: $source) === false || preg_match(self::OUT_OF_SCOPE, $source) === 1) {
				continue;
			}

			$class = 'OCA\\OpenRegister\\Migration\\' . basename($file, '.php');
			$steps[basename($file, '.php')] = [$class];
		}

		return $steps;
	}

	/**
	 * Whether a step's source creates a table, itself or through a TableBlueprint.
	 *
	 * @param string $source The step's source.
	 *
	 * @return bool
	 */
	private static function createsATable(string $source): bool {
		return str_contains($source, 'createTable(') === true || str_contains($source, 'new TableBlueprint(') === true;
	}

	public function testTheDiscoveryFindsSteps(): void {
		$this->assertGreaterThan(50, count(self::createOnlyProvider()));
	}

	/**
	 * On an empty schema every created table is well formed.
	 *
	 * @param class-string $class The migration step.
	 *
	 * @return void
	 */
	#[DataProvider('createOnlyProvider')]
	public function testOnAnEmptySchemaEveryCreatedTableIsWellFormed(string $class): void {
		$schema = $this->runStep(class: $class, existing: null);

		$this->assertNotSame([], $this->created, $class . ' created no table on an empty schema');
		foreach ($this->created as $name => $table) {
			$this->assertCount(1, $table['primary'], $name . ': exactly one primary key');
			$this->assertSame(array_unique($table['columns']), $table['columns'], $name . ': a column added twice');
			foreach ($table['primary'][0] as $column) {
				$this->assertContains($column, $table['columns'], $name . ': primary key over a missing column');
			}

			foreach ($table['indexes'] as $index => $columns) {
				foreach ($columns as $column) {
					$this->assertContains($column, $table['columns'], $name . ' ' . $index . ': index over a missing column');
				}
			}
		}

		$this->assertInstanceOf(ISchemaWrapper::class, $schema);
	}

	/**
	 * On a schema that already holds every table the step creates nothing.
	 *
	 * @param class-string $class The migration step.
	 *
	 * @return void
	 */
	#[DataProvider('createOnlyProvider')]
	public function testOnAFullyMigratedSchemaNothingIsCreated(string $class): void {
		$schema = $this->runStep(class: $class, existing: true);

		$this->assertSame([], $this->created, $class . ' re-created a table that exists');
		$this->assertInstanceOf(ISchemaWrapper::class, $schema);
	}

	/**
	 * Run the step's changeSchema.
	 *
	 * @param class-string $class    The migration step.
	 * @param boolean|null $existing True when every table exists, null when none does.
	 *
	 * @return ISchemaWrapper|null The schema handed back.
	 */
	private function runStep(string $class, ?bool $existing): ?ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn($existing === true);
		$schema->method('createTable')->willReturnCallback(fn (string $name) => $this->recordingTable($name));

		return (new $class())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
	}

	/**
	 * A table double that records what is added to it.
	 *
	 * @param string $name The table name.
	 *
	 * @return mixed The double.
	 */
	private function recordingTable(string $name): mixed {
		$this->assertArrayNotHasKey($name, $this->created, $name . ' created twice');
		$this->created[$name] = ['columns' => [], 'primary' => [], 'indexes' => []];
		$table = $this->createTableMock();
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
