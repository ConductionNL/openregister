<?php

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock builders use positional args.

namespace OCA\OpenRegister\Tests\Support;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Runs a migration's changeSchema on a recording schema and returns the shape of every table it created.
 *
 * The shape is what the database ends up with: each table's columns in order with their type and options,
 * its primary key, and its indexes by name with their columns and uniqueness, in the order they were
 * added, and its foreign keys when it has any. Where the primary key and the indexes were added between
 * the columns is left out, because it does not change the table. A table counts as present once it is
 * created, as on a real schema.
 *
 * Use it with a golden file written from the migration before a refactor, to show the refactor creates the
 * same tables. Run the test once with WRITE_GOLDEN=1 before changing the migration to write that file.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
trait MigrationShapeRecorderTrait {
	use SchemaTableMockTrait;

	/**
	 * The shape of each created table, by table name, in creation order.
	 *
	 * @var array<string, array{columns: list<array>, primary: list<string>, indexes: array<string, array>}>
	 */
	private array $recordedTables = [];

	/**
	 * Every output line, prefixed with its level.
	 *
	 * @var list<string>
	 */
	private array $recordedOutput = [];

	/**
	 * The table doubles handed out, by table name, so a foreign key can name the table it points at.
	 *
	 * @var array<string, mixed>
	 */
	private array $tableDoubles = [];

	/**
	 * Run the migration's changeSchema on a schema holding the given tables.
	 *
	 * @param object             $migration The migration step.
	 * @param array<int, string> $existing  Tables already present.
	 *
	 * @return array{tables: array<string, array>, output: list<string>} The shape and the output lines.
	 */
	private function recordMigrationShape(object $migration, array $existing = []): array {
		$this->recordedTables = [];
		$this->recordedOutput = [];
		$this->tableDoubles   = [];
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			fn (string $name): bool => in_array($name, $existing, true) === true || isset($this->recordedTables[$name]) === true
		);
		$schema->method('createTable')->willReturnCallback(fn (string $name) => $this->shapeRecordingTable(name: $name));
		$schema->method('getTable')->willReturnCallback(fn (string $name) => $this->tableDoubles[$name] ?? $this->createTableMock());

		$migration->changeSchema($this->shapeRecordingOutput(), static fn () => $schema, []);

		return ['tables' => $this->recordedTables, 'output' => $this->recordedOutput];
	}

	/**
	 * Compare a recorded shape with a golden JSON file.
	 *
	 * @param array<string, mixed> $shape  The recorded shape.
	 * @param string               $golden The golden file's path.
	 *
	 * @return void
	 */
	private function assertMatchesGoldenShape(array $shape, string $golden): void {
		// WRITE_GOLDEN=1 records the golden file instead: run it on the migration as it is BEFORE a refactor.
		if (getenv('WRITE_GOLDEN') === '1') {
			file_put_contents($golden, json_encode($shape, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
			$this->markTestSkipped('Golden file written: ' . basename($golden));
		}

		$this->assertSame(json_decode((string) file_get_contents($golden), true, 512, JSON_THROW_ON_ERROR), $shape);
	}

	/**
	 * An output double that records each line.
	 *
	 * @return IOutput The double.
	 */
	private function shapeRecordingOutput(): IOutput {
		$output = $this->createMock(IOutput::class);
		foreach (['info', 'warning'] as $level) {
			$output->method($level)->willReturnCallback(function (string $message) use ($level): void {
				$this->recordedOutput[] = $level . ': ' . $message;
			});
		}

		return $output;
	}

	/**
	 * A table double that records its columns, primary key and indexes.
	 *
	 * @param string $name The table name.
	 *
	 * @return mixed The double.
	 */
	private function shapeRecordingTable(string $name): mixed {
		$this->recordedTables[$name] = ['columns' => [], 'primary' => [], 'indexes' => []];
		$table = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options = []) use ($name) {
			$this->recordedTables[$name]['columns'][] = [$column, $type, $options];
			return $this->createColumnMock();
		});
		$table->method('setPrimaryKey')->willReturnCallback($this->recordIndex(name: $name, table: $table, kind: 'primary'));
		$table->method('addUniqueIndex')->willReturnCallback($this->recordIndex(name: $name, table: $table, kind: 'unique'));
		$table->method('addIndex')->willReturnCallback($this->recordIndex(name: $name, table: $table, kind: 'index'));
		$table->method('addForeignKeyConstraint')->willReturnCallback(
			function (mixed $foreign, array $local, array $remote, array $options = [], mixed $fkName = null) use ($name, $table) {
				$target = array_search($foreign, $this->tableDoubles, true);
				$this->recordedTables[$name]['foreignKeys'][] = [$target, $local, $remote, $options, $fkName];
				return $table;
			}
		);
		$this->tableDoubles[$name] = $table;
		return $table;
	}

	/**
	 * A callback that records one index, or the primary key, on the named table.
	 *
	 * @param string $name  The table name.
	 * @param mixed  $table The table double, returned for chaining.
	 * @param string $kind  primary, unique or index.
	 *
	 * @return Closure The callback.
	 */
	private function recordIndex(string $name, mixed $table, string $kind): Closure {
		return function (array $columns, mixed $index = null) use ($name, $table, $kind) {
			if ($kind === 'primary') {
				$this->recordedTables[$name]['primary'] = $columns;
				return $table;
			}

			$this->recordedTables[$name]['indexes'][(string) $index] = [$columns, $kind === 'unique'];
			return $table;
		};
	}
}
