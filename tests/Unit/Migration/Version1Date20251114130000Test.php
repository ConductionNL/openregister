<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251114130000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\IResult;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The move of a schema's single `extend` parent into `all_of`, then the drop of `extend`.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251114130000::class)]
class Version1Date20251114130000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Updates sent, as [id, all_of].
	 *
	 * @var array<int, array{0: mixed, 1: mixed}>
	 */
	private array $updates = [];

	/**
	 * Info lines written.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	public function testWithoutTheTableOrColumnNothingIsRead(): void {
		foreach ([[false, false], [true, false]] as [$hasTable, $hasColumn]) {
			$connection = $this->createMock(IDBConnection::class);
			$connection->expects($this->never())->method('getQueryBuilder');

			(new Version1Date20251114130000($connection))
				->preSchemaChange($this->recordingOutput(), fn () => $this->schema($hasTable, $hasColumn), []);
		}

		$this->assertSame([], $this->messages);
	}

	public function testEachExtendBecomesAOneParentAllOf(): void {
		$this->runMove([['id' => 2, 'extend' => 'person'], ['id' => 7, 'extend' => '15']]);

		$this->assertSame([[2, '["person"]'], [7, '["15"]']], $this->updates);
		$this->assertSame(
			['🔄 Migrating extend values to allOf...', '   ✓ Migrated 2 schema(s) from extend to allOf'],
			$this->messages
		);
	}

	public function testASingleMovedSchemaIsCounted(): void {
		$this->runMove([['id' => 2, 'extend' => 'person']]);

		$this->assertSame('   ✓ Migrated 1 schema(s) from extend to allOf', end($this->messages));
	}

	public function testNoSchemaWithExtendSaysSo(): void {
		$this->runMove([]);

		$this->assertSame([], $this->updates);
		$this->assertSame(['🔄 Migrating extend values to allOf...', '   ℹ️  No schemas with extend field found'], $this->messages);
	}

	public function testChangeSchemaDropsTheExtendColumn(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('extend')->willReturn(true);
		$table->expects($this->once())->method('dropColumn')->with('extend');
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_schemas')->willReturn(true);
		$schema->method('getTable')->willReturn($table);

		$migration = new Version1Date20251114130000($this->createMock(IDBConnection::class));
		$this->assertSame($schema, $migration->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertContains('   ✓ Removed extend column from schemas table', $this->messages);
	}

	public function testChangeSchemaLeavesAnAlreadyDroppedColumn(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(false);
		$table->expects($this->never())->method('dropColumn');
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturn($table);

		(new Version1Date20251114130000($this->createMock(IDBConnection::class)))
			->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(
			['🔧 Removing deprecated extend column...', '   ⚠️  extend column does not exist (already removed)'],
			$this->messages
		);
	}

	public function testChangeSchemaWithoutTheTableSaysSo(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		(new Version1Date20251114130000($this->createMock(IDBConnection::class)))
			->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame('⚠️  Schemas table does not exist!', end($this->messages));
	}

	/**
	 * Run preSchemaChange over the given schema rows.
	 *
	 * @param array<int, array<string, mixed>> $rows Schemas with an extend value.
	 *
	 * @return void
	 */
	private function runMove(array $rows): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder($rows));

		(new Version1Date20251114130000($connection))
			->preSchemaChange($this->recordingOutput(), fn () => $this->schema(true, true), []);
	}

	/**
	 * A schema whose schemas table may or may not exist and carry `extend`.
	 *
	 * @param boolean $hasTable  Whether the table exists.
	 * @param boolean $hasColumn Whether it has the extend column.
	 *
	 * @return ISchemaWrapper The double.
	 */
	private function schema(bool $hasTable, bool $hasColumn): ISchemaWrapper {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('extend')->willReturn($hasColumn);
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_schemas')->willReturn($hasTable);
		$schema->method('getTable')->willReturn($table);
		return $schema;
	}

	/**
	 * A query builder double streaming the rows and recording updates.
	 *
	 * @param array<int, array<string, mixed>> $rows Schemas with an extend value.
	 *
	 * @return IQueryBuilder The double.
	 */
	private function queryBuilder(array $rows): IQueryBuilder {
		$state = (object) ['params' => []];
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('createNamedParameter')->willReturnCallback(static function ($value) use ($state): string {
			$state->params[] = $value;
			return ':p' . (count($state->params) - 1);
		});
		foreach (['select', 'from', 'where', 'andWhere', 'update', 'set'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnOnConsecutiveCalls(...array_merge($rows, [false]));
		$qb->method('executeQuery')->willReturn($result);
		$qb->method('executeStatement')->willReturnCallback(function () use ($state): int {
			$this->updates[] = [$state->params[1], $state->params[0]];
			return 1;
		});
		return $qb;
	}

	/**
	 * An output double that records its info lines.
	 *
	 * @return IOutput The double.
	 */
	private function recordingOutput(): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->messages[] = $message;
		});
		return $output;
	}
}
