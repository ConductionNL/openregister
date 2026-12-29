<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use Doctrine\DBAL\Types\Types;
use OCA\OpenRegister\Migration\Version1Date20260901180000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The sequence columns and unique sequence index on tasks.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260901180000::class)]
class Version1Date20260901180000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testEveryMissingTaskColumnAndTheIndexAreAdded(): void {
		$calls = [];
		$this->runChange(tasks: $this->table(columns: [], indexes: [], calls: $calls));

		$this->assertSame(
			[
				['sequence_uuid', Types::STRING, ['notnull' => false, 'length' => 36]],
				['sequence_position', Types::INTEGER, ['notnull' => false]],
				['legacy_step_id', Types::BIGINT, ['notnull' => false]],
				['unique or_tasks_sequence', ['sequence_uuid', 'sequence_position']],
			],
			$calls
		);
	}

	public function testExistingTaskColumnsAndIndexAreLeftAlone(): void {
		$calls = [];
		$this->runChange(tasks: $this->table(columns: ['sequence_uuid', 'legacy_step_id'], indexes: ['or_tasks_sequence'], calls: $calls));

		$this->assertSame([['sequence_position', Types::INTEGER, ['notnull' => false]]], $calls);
	}

	/**
	 * Run the change with this tasks table, the sequences table present and no steps or runs table.
	 *
	 * @param mixed $tasks The tasks table double.
	 *
	 * @return void
	 */
	private function runChange(mixed $tasks): void {
		$sequences = $this->createTableMock();
		$schema    = $this->schema(tables: ['openregister_task_sequences' => $sequences, 'openregister_tasks' => $tasks]);
		$schema->expects($this->never())->method('createTable');

		$this->assertSame($schema, (new Version1Date20260901180000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	/**
	 * A table double with these columns and indexes that records what is added to it.
	 *
	 * @param list<string> $columns The columns it has.
	 * @param list<string> $indexes The indexes it has.
	 * @param list<array>  $calls   Receives one entry per addition.
	 *
	 * @return mixed The double.
	 */
	private function table(array $columns, array $indexes, array &$calls): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $typeName, array $options = []) use (&$calls) {
			$calls[] = [$name, $typeName, $options];
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(static function (array $columns, string $indexName) use (&$calls, $table) {
			$calls[] = [$indexName, $columns];
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(static function (array $columns, string $indexName) use (&$calls, $table) {
			$calls[] = ['unique ' . $indexName, $columns];
			return $table;
		});
		return $table;
	}

	/**
	 * A schema double holding these tables; any other is absent.
	 *
	 * @param array<string, mixed> $tables The table doubles by name.
	 *
	 * @return ISchemaWrapper The double.
	 */
	private function schema(array $tables): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $tableName): bool => isset($tables[$tableName]));
		$schema->method('getTable')->willReturnCallback(static fn (string $tableName): mixed => $tables[$tableName]);
		return $schema;
	}

}
