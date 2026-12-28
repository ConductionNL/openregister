<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250829120000;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Schema\ITable;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The duplicate (organisation, slug) cleanup that runs before the unique indexes are added.
 *
 * Pins that the first record of a group keeps its slug, every later one gets the next free
 * numbered slug, a numbered slug already taken is stepped over, and both tables are cleaned.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250829120000::class)]
class Version1Date20250829120000Test extends TestCase {
	/**
	 * Slug updates sent, as [table, id, new slug].
	 *
	 * @var array<int, array{0: string, 1: mixed, 2: string}>
	 */
	private array $updates = [];

	/**
	 * Tables whose duplicate groups were queried, in order.
	 *
	 * @var array<int, string>
	 */
	private array $groupQueries = [];

	public function testNoDuplicatesChangesNothing(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		$this->runCleanup(groups: [], records: [], taken: [], output: $output);

		$this->assertSame(['openregister_registers', 'openregister_schemas'], $this->groupQueries);
		$this->assertSame([], $this->updates);
	}

	public function testTheFirstRecordKeepsItsSlugAndTheRestAreNumbered(): void {
		$this->runCleanup(
			groups: ['openregister_registers' => [['organisation' => 'org-1', 'slug' => 'zaken', 'duplicate_count' => 3]]],
			records: [
				'openregister_registers' => [
					['id' => 4, 'title' => 'Zaken'],
					['id' => 9, 'title' => 'Zaken (kopie)'],
					['id' => 11, 'title' => 'Zaken (2)'],
				],
			],
			taken: []
		);

		$this->assertSame(
			[['openregister_registers', 9, 'zaken-2'], ['openregister_registers', 11, 'zaken-3']],
			$this->updates
		);
	}

	public function testANumberedSlugAlreadyTakenIsSteppedOver(): void {
		$this->runCleanup(
			groups: ['openregister_schemas' => [['organisation' => 'org-1', 'slug' => 'case', 'duplicate_count' => 2]]],
			records: ['openregister_schemas' => [['id' => 1, 'title' => 'Case'], ['id' => 2, 'title' => 'Case']]],
			taken: ['openregister_schemas' => ['org-1' => ['case-2', 'case-3']]]
		);

		$this->assertSame([['openregister_schemas', 2, 'case-4']], $this->updates);
	}

	public function testTheNextNumberIsTriedOneAtATime(): void {
		$this->runCleanup(
			groups: ['openregister_schemas' => [['organisation' => 'org-1', 'slug' => 'case', 'duplicate_count' => 2]]],
			records: ['openregister_schemas' => [['id' => 1, 'title' => 'Case'], ['id' => 2, 'title' => 'Case']]],
			taken: ['openregister_schemas' => ['org-1' => ['case-2']]]
		);

		$this->assertSame([['openregister_schemas', 2, 'case-3']], $this->updates);
	}

	public function testATakenSlugInAnotherOrganisationDoesNotCount(): void {
		$this->runCleanup(
			groups: ['openregister_schemas' => [['organisation' => 'org-1', 'slug' => 'case', 'duplicate_count' => 2]]],
			records: ['openregister_schemas' => [['id' => 1, 'title' => 'Case'], ['id' => 2, 'title' => 'Case']]],
			taken: ['openregister_schemas' => ['org-2' => ['case-2']]]
		);

		$this->assertSame([['openregister_schemas', 2, 'case-2']], $this->updates);
	}

	public function testEachRenameIsReportedAfterTheGroup(): void {
		$messages = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		$this->runCleanup(
			groups: ['openregister_registers' => [['organisation' => 'org-1', 'slug' => 'zaken', 'duplicate_count' => 2]]],
			records: ['openregister_registers' => [['id' => 4, 'title' => 'Zaken'], ['id' => 9, 'title' => 'Kopie']]],
			taken: [],
			output: $output
		);

		$this->assertSame(
			[
				"Found 2 duplicate registers with organisation 'org-1' and slug 'zaken'",
				"Updated registers 'Kopie' (ID: 9) from slug 'zaken' to 'zaken-2'",
			],
			$messages
		);
	}

	public function testBothTablesAreCleanedIndependently(): void {
		$this->runCleanup(
			groups: [
				'openregister_registers' => [['organisation' => 'o', 'slug' => 'r', 'duplicate_count' => 2]],
				'openregister_schemas'   => [['organisation' => 'o', 'slug' => 's', 'duplicate_count' => 2]],
			],
			records: [
				'openregister_registers' => [['id' => 1, 'title' => 'R'], ['id' => 2, 'title' => 'R']],
				'openregister_schemas'   => [['id' => 3, 'title' => 'S'], ['id' => 4, 'title' => 'S']],
			],
			taken: []
		);

		$this->assertSame(
			[['openregister_registers', 2, 'r-2'], ['openregister_schemas', 4, 's-2']],
			$this->updates
		);
	}

	/**
	 * Run preSchemaChange against an in-memory picture of both tables.
	 *
	 * @param array<string, array<int, array>>                       $groups  Duplicate groups per table.
	 * @param array<string, array<int, array>>                       $records Records of the (single) group per table, ordered by id.
	 * @param array<string, array<string, array<int, string>>>       $taken   Slugs already present per table and organisation.
	 * @param IOutput|null                                           $output  Output double.
	 *
	 * @return void
	 */
	private function runCleanup(array $groups, array $records, array $taken, ?IOutput $output = null, ?ISchemaWrapper $schema = null): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('getQueryBuilder')->willReturnCallback(
			fn (): IQueryBuilder => $this->queryBuilder($groups, $records, $taken)
		);

		$schema ??= $this->schemaWith(columns: ['organisation', 'slug']);
		$migration = new Version1Date20250829120000($connection);
		$migration->preSchemaChange($output ?? $this->createMock(IOutput::class), static fn () => $schema, []);
	}

	/**
	 * A schema in which both tables exist with the given columns.
	 *
	 * @param array<int, string> $columns The columns each table carries.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schemaWith(array $columns): ISchemaWrapper {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturn($table);

		return $schema;
	}

	/**
	 * #562: an upgrade from a release whose tables carry no organisation column yet skips the clean-up instead of failing.
	 *
	 * @return void
	 */
	public function testATableWithoutTheOrganisationColumnIsSkipped(): void {
		$this->runCleanup(
			groups: ['openregister_registers' => [['organisation' => 'o', 'slug' => 'r', 'duplicate_count' => 2]]],
			records: [],
			taken: [],
			schema: $this->schemaWith(columns: ['slug'])
		);

		$this->assertSame([], $this->groupQueries, 'no query runs against a table without the column');
		$this->assertSame([], $this->updates);
	}

	/**
	 * A query builder double that answers by the kind of query built on it.
	 *
	 * @param array<string, array<int, array>>                 $groups  Duplicate groups per table.
	 * @param array<string, array<int, array>>                 $records Group records per table.
	 * @param array<string, array<string, array<int, string>>> $taken   Slugs present per table and organisation.
	 *
	 * @return IQueryBuilder The double.
	 */
	private function queryBuilder(array $groups, array $records, array $taken): IQueryBuilder {
		$state = (object) ['kind' => null, 'table' => null, 'params' => [], 'slug' => null];

		$functions = $this->createMock(IFunctionBuilder::class);
		$functions->method('count')->willReturn($this->createMock(IQueryFunction::class));

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('func')->willReturn($functions);
		$qb->method('createNamedParameter')->willReturnCallback(static function ($value) use ($state): string {
			$state->params[] = $value;
			return ':p' . (count($state->params) - 1);
		});
		foreach (['where', 'andWhere', 'groupBy', 'having', 'orderBy'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('select')->willReturnCallback(static function (...$columns) use ($state, $qb): IQueryBuilder {
			$kinds = ['id' => 'records', 'organisation' => 'groups'];
			$state->kind = 'exists';
			if (is_string($columns[0]) === true && isset($kinds[$columns[0]]) === true) {
				$state->kind = $kinds[$columns[0]];
			}

			return $qb;
		});
		$qb->method('selectAlias')->willReturnSelf();
		$qb->method('from')->willReturnCallback(static function (string $table) use ($state, $qb): IQueryBuilder {
			$state->table = $table;
			return $qb;
		});
		$qb->method('update')->willReturnCallback(static function (string $table) use ($state, $qb): IQueryBuilder {
			$state->kind = 'update';
			$state->table = $table;
			return $qb;
		});
		$qb->method('set')->willReturnSelf();
		$qb->method('executeStatement')->willReturnCallback(function () use ($state): int {
			$this->assertSame('update', $state->kind);
			// Params in order: the new slug, then the id.
			$this->updates[] = [$state->table, $state->params[1], $state->params[0]];
			return 1;
		});
		$qb->method('executeQuery')->willReturnCallback(function () use ($state, $groups, $records, $taken): IResult {
			$result = $this->createMock(IResult::class);
			if ($state->kind === 'groups') {
				$this->groupQueries[] = $state->table;
				$result->method('fetchAll')->willReturn($groups[$state->table] ?? []);
			} elseif ($state->kind === 'records') {
				$result->method('fetchAll')->willReturn($records[$state->table] ?? []);
			} else {
				[$organisation, $slug] = $state->params;
				$exists = in_array($slug, $taken[$state->table][$organisation] ?? [], true);
				$result->method('fetchOne')->willReturn((string) (int) $exists);
			}

			return $result;
		});

		return $qb;
	}
}
