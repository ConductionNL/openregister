<?php

/**
 * The object index keeps up with writes and never fails one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCA\OpenRegister\Db\ObjectIndexProbe;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class ObjectIndexMapperTest extends TestCase {

	private IDBConnection&MockObject $db;

	private IAppConfig&MockObject $appConfig;

	/**
	 * Every query built, as a log of [method, args].
	 *
	 * @var array<int, array<int, array{0: string, 1: array}>>
	 */
	private array $queries = [];

	/**
	 * What executeStatement() answers, in order (default 1).
	 *
	 * @var array<int, int|RuntimeException>
	 */
	private array $statementResults = [];

	/**
	 * Rows executeQuery() answers, in order.
	 *
	 * @var array<int, array<int, array<string, mixed>>>
	 */
	private array $queryRows = [];

	/**
	 * App config values set.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	protected function setUp(): void {
		parent::setUp();
		$this->queries = [];
		$this->statementResults = [];
		$this->queryRows = [];
		$this->config = [];

		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder());

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $this->config[$key] ?? $default
		);
		$this->appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
	}//end setUp()

	/**
	 * A query builder double that logs every call.
	 *
	 * @return IQueryBuilder&MockObject
	 */
	private function queryBuilder(): IQueryBuilder {
		$index = count($this->queries);
		$this->queries[$index] = [];

		$expr = $this->createMock(IExpressionBuilder::class);
		foreach (['eq', 'in', 'isNull'] as $method) {
			$expr->method($method)->willReturnCallback(
				function (...$args) use ($method, $index): string {
					$this->queries[$index][] = ['expr.' . $method, $args];
					return $method . '(' . (string)$args[0] . ')';
				}
			);
		}

		$expr->method('orX')->willReturnCallback(
			function (...$args) use ($index): \OCP\DB\QueryBuilder\ICompositeExpression {
				$this->queries[$index][] = ['expr.orX', $args];
				return $this->createMock(\OCP\DB\QueryBuilder\ICompositeExpression::class);
			}
		);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(fn ($value): string => ':' . json_encode($value));
		foreach (['delete', 'update', 'insert', 'set', 'setValue', 'where', 'andWhere', 'select', 'selectDistinct', 'from', 'orderBy', 'addOrderBy', 'setMaxResults'] as $method) {
			$qb->method($method)->willReturnCallback(
				function (...$args) use ($method, $index, $qb): IQueryBuilder {
					$this->queries[$index][] = [$method, $args];
					return $qb;
				}
			);
		}

		$qb->method('executeStatement')->willReturnCallback(
			function () use ($index): int {
				$this->queries[$index][] = ['executeStatement', []];
				$next = array_shift($this->statementResults) ?? 1;
				if ($next instanceof RuntimeException) {
					throw $next;
				}

				return $next;
			}
		);
		$qb->method('executeQuery')->willReturnCallback(
			function (): IResult {
				$rows = array_shift($this->queryRows) ?? [];
				$result = $this->createMock(IResult::class);
				$result->method('fetchAll')->willReturn($rows);
				return $result;
			}
		);

		return $qb;
	}//end queryBuilder()

	/**
	 * The mapper under test.
	 *
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return ObjectIndexMapper
	 */
	private function mapper(?LoggerInterface $logger = null): ObjectIndexMapper {
		return new ObjectIndexMapper(db: $this->db, services: new \OCA\OpenRegister\Db\ObjectIndexMapperServices($this->appConfig, $logger ?? $this->createMock(LoggerInterface::class)));
	}//end mapper()

	/**
	 * The methods called on one logged query.
	 *
	 * @param int $index The query.
	 *
	 * @return string[]
	 */
	private function methods(int $index): array {
		return array_map(static fn (array $call): string => $call[0], $this->queries[$index]);
	}//end methods()

	public function testTableIdsAreReadFromTheMagicTableName(): void {
		$this->assertSame([3, 17], ObjectIndexMapper::tableIds(tableName: 'openregister_table_3_17'));
		$this->assertNull(ObjectIndexMapper::tableIds(tableName: 'openregister_objects'));
		$this->assertNull(ObjectIndexMapper::tableIds(tableName: 'openregister_table_3_17; DROP'));
	}//end testTableIdsAreReadFromTheMagicTableName()

	public function testAnExistingEntryIsUpdatedNotDuplicated(): void {
		$this->statementResults = [1];

		$this->mapper()->record(tableName: 'openregister_table_1_2', row: ['_uuid' => 'u-1', '_slug' => 'my-slug', '_uri' => 'https://x/1', '_deleted' => null]);

		$this->assertCount(1, $this->queries);
		$this->assertContains('update', $this->methods(0));
		$sets = array_filter($this->queries[0], static fn (array $call): bool => $call[0] === 'set');
		$this->assertSame(['slug', 'uri', 'deleted_at'], array_values(array_map(static fn (array $call): string => $call[1][0], $sets)));
	}//end testAnExistingEntryIsUpdatedNotDuplicated()

	public function testANewRowIsInsertedWithItsTable(): void {
		$this->statementResults = [0, 1];

		$this->mapper()->record(tableName: 'openregister_table_4_9', row: ['_uuid' => 'u-2', '_slug' => 's', '_uri' => null, '_deleted' => '{"time":"x"}']);

		$this->assertCount(2, $this->queries);
		$this->assertContains('insert', $this->methods(1));
		$values = [];
		foreach ($this->queries[1] as $call) {
			if ($call[0] === 'setValue') {
				$values[$call[1][0]] = $call[1][1];
			}
		}

		$this->assertSame(':"u-2"', $values['uuid']);
		$this->assertSame(':4', $values['register_id']);
		$this->assertSame(':9', $values['schema_id']);
		$this->assertNotSame(':null', $values['deleted_at'], 'a row written deleted is indexed as deleted');
	}//end testANewRowIsInsertedWithItsTable()

	public function testARowWithoutUuidOrAnotherTableIsSkipped(): void {
		$this->mapper()->recordMany(tableName: 'openregister_table_1_2', rows: [['_slug' => 'no-uuid']]);
		$this->mapper()->record(tableName: 'openregister_objects', row: ['_uuid' => 'u']);

		$this->assertSame([], array_filter($this->queries));
	}//end testARowWithoutUuidOrAnotherTableIsSkipped()

	public function testAFailedMaintenanceWriteNeverFailsTheObjectWrite(): void {
		$this->statementResults = [new RuntimeException('index is down')];
		$this->config[ObjectIndexMapper::COMPLETE_KEY] = '1';

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$this->mapper(logger: $logger)->forget(tableName: 'openregister_table_1_2', uuids: ['u']);

		$this->assertSame('0', $this->config[ObjectIndexMapper::COMPLETE_KEY], 'a failed write marks the index incomplete, so reads scan');
	}//end testAFailedMaintenanceWriteNeverFailsTheObjectWrite()

	public function testInsideATransactionTheWriteRunsInASavepoint(): void {
		$this->db->method('inTransaction')->willReturn(true);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');
		$this->statementResults = [new RuntimeException('constraint')];

		$this->mapper()->markDeleted(tableName: 'openregister_table_1_2', uuids: ['u']);
	}//end testInsideATransactionTheWriteRunsInASavepoint()

	public function testReadsTrustTheIndexOnlyWhenCompleteAndSwitchedOn(): void {
		$mapper = $this->mapper();
		$this->assertFalse($mapper->isReadable());

		$mapper->markComplete();
		$this->assertTrue($mapper->isReadable());

		$this->config[ObjectIndexMapper::READS_KEY] = '0';
		$this->assertFalse($mapper->isReadable(), 'the operator switch turns index reads off');
	}//end testReadsTrustTheIndexOnlyWhenCompleteAndSwitchedOn()

	public function testAUuidOnlyLocateComparesTheUuidAndNamesEachTableOnce(): void {
		$this->queryRows = [[
			['register_id' => 1, 'schema_id' => 2],
			['register_id' => 1, 'schema_id' => 2],
			['register_id' => 3, 'schema_id' => 4],
		]];

		$tables = $this->mapper()->locate(probe: new ObjectIndexProbe(identifier: 'u', includeDeleted: false, registerIdScope: null), uuidOnly: true);

		$this->assertSame(['openregister_table_1_2', 'openregister_table_3_4'], $tables);
		$compared = array_map(
			static fn (array $call): string => (string)$call[1][0],
			array_filter($this->queries[0], static fn (array $call): bool => $call[0] === 'expr.eq')
		);
		$this->assertSame(['uuid'], array_values($compared));
		$this->assertContains('expr.isNull', $this->methods(0), 'a deleted row does not count unless asked');
	}//end testAUuidOnlyLocateComparesTheUuidAndNamesEachTableOnce()

	public function testTheUriIsProbedOnlyWhenUuidAndSlugFoundNothing(): void {
		$this->queryRows = [[], [['register_id' => 5, 'schema_id' => 6]]];

		$tables = $this->mapper()->locate(probe: new ObjectIndexProbe(identifier: 'https://x/1', includeDeleted: true, registerIdScope: 5));

		$this->assertSame(['openregister_table_5_6'], $tables);
		$this->assertCount(2, $this->queries);
		$first  = array_values(array_map(static fn (array $call): string => (string)$call[1][0], array_filter($this->queries[0], static fn (array $c): bool => $c[0] === 'expr.eq')));
		$second = array_values(array_map(static fn (array $call): string => (string)$call[1][0], array_filter($this->queries[1], static fn (array $c): bool => $c[0] === 'expr.eq')));
		$this->assertSame(['uuid', 'slug', 'register_id'], $first);
		$this->assertSame(['uri', 'register_id'], $second);
		$this->assertNotContains('expr.isNull', $this->methods(0), 'includeDeleted keeps deleted rows');
	}//end testTheUriIsProbedOnlyWhenUuidAndSlugFoundNothing()

	public function testABatchLocateGroupsTheUuidsByTable(): void {
		$this->queryRows = [[
			['uuid' => 'a', 'register_id' => 1, 'schema_id' => 2],
			['uuid' => 'b', 'register_id' => 3, 'schema_id' => 4],
			['uuid' => 'c', 'register_id' => 1, 'schema_id' => 2],
		]];

		$located = $this->mapper()->locateUuids(uuids: ['a', 'b', 'c', 'a'], includeDeleted: false, registerIdScope: null);

		$this->assertSame(['openregister_table_1_2' => ['a', 'c'], 'openregister_table_3_4' => ['b']], $located);
		$this->assertCount(1, $this->queries, 'one probe for a batch under the chunk size');
		$in = array_values(array_filter($this->queries[0], static fn (array $call): bool => $call[0] === 'expr.in'));
		$this->assertSame('uuid', $in[0][1][0]);
		$this->assertSame(':' . json_encode(['a', 'b', 'c']), $in[0][1][1], 'each uuid is asked once');
		$this->assertContains('expr.isNull', $this->methods(0), 'a deleted row does not count unless asked');
	}//end testABatchLocateGroupsTheUuidsByTable()

	public function testABatchLocateHonoursTheScopesAndTheDeletedFlag(): void {
		$this->queryRows = [[]];

		$this->assertSame([], $this->mapper()->locateUuids(uuids: ['a'], includeDeleted: true, registerIdScope: 5, schemaIdScope: [6, 7]));

		$eq = array_values(array_filter($this->queries[0], static fn (array $call): bool => $call[0] === 'expr.eq'));
		$in = array_values(array_filter($this->queries[0], static fn (array $call): bool => $call[0] === 'expr.in'));
		$this->assertSame('register_id', $eq[0][1][0]);
		$this->assertSame(['uuid', 'schema_id'], array_map(static fn (array $call): string => $call[1][0], $in));
		$this->assertSame(':' . json_encode([6, 7]), $in[1][1][1]);
		$this->assertNotContains('expr.isNull', $this->methods(0), 'includeDeleted keeps deleted rows');
	}//end testABatchLocateHonoursTheScopesAndTheDeletedFlag()

	public function testABatchLocateIsChunked(): void {
		$uuids = array_map(static fn (int $i): string => 'u' . $i, range(1, 501));
		$this->queryRows = [[], []];

		$this->mapper()->locateUuids(uuids: $uuids, includeDeleted: false, registerIdScope: null);

		$this->assertCount(2, $this->queries, '501 uuids take two probes of at most 500');
	}//end testABatchLocateIsChunked()

	public function testSyncTableReplacesTheTablesRowsInOneTransaction(): void {
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->once())->method('executeStatement')
			->with($this->callback(static fn (string $sql): bool => str_contains($sql, 'INSERT INTO *PREFIX*openregister_object_index')
				&& str_contains($sql, 'FROM *PREFIX*openregister_table_7_8')))
			->willReturn(12);

		$this->assertSame(12, $this->mapper()->syncTable(tableName: 'openregister_table_7_8'));
		$this->assertContains('delete', $this->methods(0));
	}//end testSyncTableReplacesTheTablesRowsInOneTransaction()

	public function testPruneDeletesOnlyTablesThatNoLongerExist(): void {
		$this->queryRows = [[
			['register_id' => 1, 'schema_id' => 2],
			['register_id' => 9, 'schema_id' => 9],
		]];

		$deleted = $this->mapper()->pruneTablesExcept(tableNames: ['openregister_table_1_2']);

		$this->assertSame(1, $deleted);
		$this->assertCount(2, $this->queries, 'one listing, one delete for the vanished table');
	}//end testPruneDeletesOnlyTablesThatNoLongerExist()
	/**
	 * Exactly null, '', 'null', [] and '[]' mean not deleted; any other `_deleted` value marks the row deleted.
	 *
	 * @return void
	 */
	public function testOnlyTheEmptyDeletedValuesLeaveARowLive(): void {
		$cases = [[null, true], ['', true], ['null', true], [[], true], ['[]', true], [false, false], [0, false], ['0', false], ['{}', false], [['t' => 1], false]];
		foreach ($cases as [$value, $live]) {
			$this->queries = [];
			$this->statementResults = [1];
			$this->mapper()->record(tableName: 'openregister_table_1_2', row: ['_uuid' => 'u', '_deleted' => $value]);

			$sets = [];
			foreach ($this->queries[0] as $call) {
				if ($call[0] === 'set') {
					$sets[$call[1][0]] = $call[1][1];
				}
			}

			$this->assertSame($live, $sets['deleted_at'] === ':null', json_encode($value));
		}
	}//end testOnlyTheEmptyDeletedValuesLeaveARowLive()

	/**
	 * Of a batch, only rows with a non-empty scalar uuid are upserted, each once, in order.
	 *
	 * @return void
	 */
	public function testABatchUpsertsOnlyRowsWithAUsableUuid(): void {
		$this->statementResults = [1, 1, 1];

		$this->mapper()->recordMany(
			tableName: 'openregister_table_1_2',
			rows: [['_uuid' => ''], ['_uuid' => ['x']], ['_uuid' => 'a'], ['_uuid' => null], ['_uuid' => 0], ['_uuid' => 7]]
		);

		$uuids = [];
		foreach ($this->queries as $calls) {
			foreach ($calls as $call) {
				if ($call[0] === 'expr.in' && $call[1][0] === 'uuid') {
					$uuids[] = $call[1][1];
				}
			}
		}

		$this->assertSame([':["a"]', ':["0"]', ':["7"]'], $uuids);
	}//end testABatchUpsertsOnlyRowsWithAUsableUuid()

	public function testASavepointThatSucceedsIsCommittedNotRolledBack(): void {
		$this->db->method('inTransaction')->willReturn(true);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->never())->method('rollBack');

		$this->mapper()->forget(tableName: 'openregister_table_1_2', uuids: ['u']);

		$this->assertContains('delete', $this->methods(0));
	}//end testASavepointThatSucceedsIsCommittedNotRolledBack()

	public function testMarkDeletedChunksTheUuidsAndRestoresWithNull(): void {
		$uuids = array_map(static fn (int $i): string => 'u' . $i, range(1, 501));

		$this->mapper()->markDeleted(tableName: 'openregister_table_1_2', uuids: $uuids, deleted: false);

		$this->assertCount(2, $this->queries, '501 uuids take two updates of at most 500');
		$sets = array_values(array_filter($this->queries[1], static fn (array $call): bool => $call[0] === 'set'));
		$this->assertSame(['deleted_at', ':null'], $sets[0][1]);
	}//end testMarkDeletedChunksTheUuidsAndRestoresWithNull()

	public function testPruneDeletesTheVanishedTableByItsRegisterAndSchema(): void {
		$this->queryRows = [[['register_id' => '9', 'schema_id' => '8']]];

		$this->mapper()->pruneTablesExcept(tableNames: ['openregister_objects', 'openregister_table_1_2']);

		$eqs = array_values(array_filter($this->queries[1], static fn (array $call): bool => $call[0] === 'expr.eq'));
		$this->assertSame([['register_id', ':9'], ['schema_id', ':8']], array_map(static fn (array $call): array => [$call[1][0], $call[1][1]], $eqs));
	}//end testPruneDeletesTheVanishedTableByItsRegisterAndSchema()
}//end class
