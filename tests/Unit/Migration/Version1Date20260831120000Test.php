<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260831120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The fleet-generic task store: tasks, candidate index, relations and audit.
 *
 * Pins the four tables, their keys and indexes, and the deliberate absences the migration
 * documents: no stored overdue figures, no app-named column, plain strings for state and
 * performer type, and no foreign key that would cascade a task delete into the audit.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260831120000::class)]
class Version1Date20260831120000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLES = [
		'openregister_tasks',
		'openregister_task_candidates',
		'openregister_task_relations',
		'openregister_task_audit',
	];

	/**
	 * What each created table received.
	 *
	 * @var array<string, array<string, array>>
	 */
	private array $created = [];

	public function testAnEmptySchemaGetsTheFourTables(): void {
		$this->runCreate(existing: []);

		$this->assertSame(self::TABLES, array_keys($this->created));
		foreach ($this->created as $name => $table) {
			$this->assertSame([['id']], $table['primary'], $name);
			$this->assertSame([], $table['foreign'], $name);
		}
	}

	public function testTheTaskTableIndexesItsHotPaths(): void {
		$this->runCreate(existing: []);

		$tasks = $this->created['openregister_tasks'];
		$this->assertSame(['or_tasks_uuid' => ['uuid']], $tasks['unique']);
		$this->assertSame(
			[
				'or_tasks_assignee_open' => ['assignee', 'is_terminal', 'due_at'],
				'or_tasks_open_due'      => ['is_terminal', 'due_at'],
				'or_tasks_object'        => ['object_uuid'],
				'or_tasks_run'           => ['run_uuid'],
			],
			$tasks['index']
		);
		$this->assertSame(
			['or_task_cand_kind_ref' => ['kind', 'ref'], 'or_task_cand_task' => ['task_id']],
			$this->created['openregister_task_candidates']['index']
		);
		$this->assertSame(
			['or_task_rel_object_role' => ['object_uuid', 'role'], 'or_task_rel_task' => ['task_id']],
			$this->created['openregister_task_relations']['index']
		);
		$this->assertSame(['or_task_audit_task' => ['task_id']], $this->created['openregister_task_audit']['index']);
	}

	public function testOverdueIsNeverStored(): void {
		$this->runCreate(existing: []);

		$columns = array_keys($this->created['openregister_tasks']['columns']);
		foreach (['overdue', 'days_until_due', 'days_overdue', 'is_overdue'] as $absent) {
			$this->assertNotContains($absent, $columns);
		}

		$this->assertContains('due_at', $columns);
	}

	public function testStateAndPerformerTypeArePlainStrings(): void {
		$this->runCreate(existing: []);

		$columns = $this->created['openregister_tasks']['columns'];
		$this->assertSame([Types::STRING, 20, true], $columns['state']);
		$this->assertSame([Types::STRING, 20, true], $columns['performer_type']);
		$this->assertSame([Types::JSON, null, false], $columns['candidate_users']);
		$this->assertSame([Types::JSON, null, false], $columns['candidate_groups']);
	}

	public function testEveryIndexNamesColumnsTheTableHas(): void {
		$this->runCreate(existing: []);

		foreach ($this->created as $name => $table) {
			foreach (array_merge($table['unique'], $table['index']) as $index => $columns) {
				foreach ($columns as $column) {
					$this->assertArrayHasKey($column, $table['columns'], $name . ' ' . $index);
				}
			}
		}
	}

	public function testTablesAlreadyPresentAreLeftAlone(): void {
		$this->runCreate(existing: ['openregister_tasks', 'openregister_task_audit']);

		$this->assertSame(['openregister_task_candidates', 'openregister_task_relations'], array_keys($this->created));

		$this->created = [];
		$this->runCreate(existing: self::TABLES);
		$this->assertSame([], $this->created);
	}

	/**
	 * Run changeSchema on a schema holding the given tables.
	 *
	 * @param array<int, string> $existing Tables already present.
	 *
	 * @return void
	 */
	private function runCreate(array $existing): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$schema->method('createTable')->willReturnCallback(fn (string $name) => $this->recordingTable($name));

		$handedBack = (new Version1Date20260831120000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
		$this->assertSame($schema, $handedBack);
	}

	/**
	 * A table double that records what is added to it.
	 *
	 * @param string $name The table name.
	 *
	 * @return mixed The double.
	 */
	private function recordingTable(string $name): mixed {
		$this->created[$name] = ['columns' => [], 'primary' => [], 'unique' => [], 'index' => [], 'foreign' => []];
		$table = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options = []) use ($name) {
			$this->created[$name]['columns'][$column] = [$type, $options['length'] ?? null, $options['notnull'] ?? null];
			return $this->createColumnMock();
		});
		$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use ($name, $table) {
			$this->created[$name]['primary'][] = $columns;
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(function (array $columns, string $index) use ($name, $table) {
			$this->created[$name]['unique'][$index] = $columns;
			return $table;
		});
		$table->method('addIndex')->willReturnCallback(function (array $columns, string $index) use ($name, $table) {
			$this->created[$name]['index'][$index] = $columns;
			return $table;
		});
		if (method_exists($this->schemaTableClass(), 'addForeignKeyConstraint') === true) {
			$table->method('addForeignKeyConstraint')->willReturnCallback(function (...$args) use ($name, $table) {
				$this->created[$name]['foreign'][] = $args;
				return $table;
			});
		}

		return $table;
	}
}
