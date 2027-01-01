<?php

/**
 * ObjectIndexRows: the writes on the object index table, one statement per row or per chunk of 500 uuids.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectIndexEntry;
use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCA\OpenRegister\Db\ObjectIndexRows;
use OCA\OpenRegister\Db\ObjectIndexRowSet;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */
class ObjectIndexRowsTest extends TestCase {

	/**
	 * The database connection.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	/**
	 * Per query builder, the calls made on it as [method, args], with named parameters resolved to their values.
	 *
	 * @var array<int, array<int, array{0: string, 1: array<int, mixed>}>>
	 */
	private array $queries = [];

	/**
	 * What the next executeStatement() calls return, in order; 1 once the list runs out.
	 *
	 * @var int[]
	 */
	private array $affected = [];

	protected function setUp(): void {
		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder());
	}

	private function queryBuilder(): IQueryBuilder {
		$index = count($this->queries);
		$this->queries[$index] = [];

		$expr = $this->createMock(IExpressionBuilder::class);
		foreach (['eq', 'in'] as $method) {
			$expr->method($method)->willReturnCallback(
				static fn (string $column, string $value): string => (string)json_encode([$method, $column, json_decode($value, true)])
			);
		}

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			static fn (mixed $value, mixed $type = IQueryBuilder::PARAM_STR): string => (string)json_encode(['param' => $value, 'type' => $type])
		);
		foreach (['delete', 'update', 'insert', 'set', 'setValue', 'where', 'andWhere'] as $method) {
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
				return array_shift($this->affected) ?? 1;
			}
		);

		return $qb;
	}

	private function rows(): ObjectIndexRows {
		return new ObjectIndexRows(db: $this->db);
	}

	/**
	 * The calls of one query builder with the given method.
	 *
	 * @param int    $index  The query builder.
	 * @param string $method The method.
	 *
	 * @return array<int, array<int, mixed>> The argument lists.
	 */
	private function calls(int $index, string $method): array {
		$calls = array_filter($this->queries[$index], static fn (array $call): bool => $call[0] === $method);
		return array_values(array_map(static fn (array $call): array => $call[1], $calls));
	}

	/**
	 * The column => value pairs a builder writes through set() or setValue().
	 *
	 * @param int    $index  The query builder.
	 * @param string $method set or setValue.
	 *
	 * @return array<string, mixed> The values.
	 */
	private function written(int $index, string $method): array {
		$values = [];
		foreach ($this->calls($index, $method) as $args) {
			$values[$args[0]] = json_decode($args[1], true)['param'];
		}
		return $values;
	}

	/**
	 * The conditions of one query builder, as [operator, column, value].
	 *
	 * @param int $index The query builder.
	 *
	 * @return array<int, array<int, mixed>> The conditions.
	 */
	private function conditions(int $index): array {
		$conditions = [];
		foreach (array_merge($this->calls($index, 'where'), $this->calls($index, 'andWhere')) as $args) {
			[$operator, $column, $parameter] = json_decode($args[0], true);
			$conditions[] = [$operator, $column, $parameter['param']];
		}
		return $conditions;
	}

	public function testAnIndexedRowIsUpdatedInPlace(): void {
		$this->rows()->upsert([3, 17], [['_uuid' => 'u-1', '_slug' => 'my-slug', '_uri' => 'https://x/1', '_deleted' => null]]);

		$this->assertCount(1, $this->queries);
		$this->assertSame([ObjectIndexMapper::TABLE], array_column($this->calls(0, 'update'), 0));
		$this->assertSame(['slug' => 'my-slug', 'uri' => 'https://x/1', 'deleted_at' => null], $this->written(0, 'set'));
		$this->assertSame(
			[['in', 'uuid', ['u-1']], ['eq', 'register_id', 3], ['eq', 'schema_id', 17]],
			$this->conditions(0)
		);
	}

	public function testARowTheIndexDoesNotHoldYetIsInsertedWithItsTable(): void {
		$this->affected = [0];

		$this->rows()->upsert([4, 9], [['_uuid' => 'u-2', '_slug' => 's', '_uri' => null]]);

		$this->assertCount(2, $this->queries);
		$this->assertSame([ObjectIndexMapper::TABLE], array_column($this->calls(1, 'insert'), 0));
		$this->assertSame(
			['uuid' => 'u-2', 'register_id' => 4, 'schema_id' => 9, 'slug' => 's', 'uri' => null, 'deleted_at' => null],
			$this->written(1, 'setValue')
		);
		$this->assertSame(IQueryBuilder::PARAM_INT, json_decode($this->calls(1, 'setValue')[1][1], true)['type']);
	}

	public function testRowsWithoutAUsableUuidAreSkipped(): void {
		$this->rows()->upsert([1, 2], [['_slug' => 'a'], ['_uuid' => ''], ['_uuid' => ['x']], ['_uuid' => 'u-3']]);

		$this->assertCount(1, $this->queries);
		$this->assertSame([['in', 'uuid', ['u-3']], ['eq', 'register_id', 1], ['eq', 'schema_id', 2]], $this->conditions(0));
	}

	public function testOnlyARealDeletionMarkStampsTheRowDeleted(): void {
		$rows = [
			['_uuid' => 'a', '_deleted' => ['deleted' => 'x']],
			['_uuid' => 'b', '_deleted' => '[]'],
			['_uuid' => 'c', '_deleted' => 'null'],
			['_uuid' => 'd', '_deleted' => ''],
			['_uuid' => 'e', '_deleted' => []],
		];

		$this->rows()->upsert([1, 2], $rows);

		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $this->written(0, 'set')['deleted_at']);
		foreach ([1, 2, 3, 4] as $index) {
			$this->assertNull($this->written($index, 'set')['deleted_at'], 'row ' . $index);
		}
	}

	public function testScalarSlugsAreTextAndEmptyOnesAreNull(): void {
		$this->rows()->upsert([1, 2], [['_uuid' => 7, '_slug' => 42, '_uri' => '']]);

		$this->assertSame(['slug' => '42', 'uri' => null, 'deleted_at' => null], $this->written(0, 'set'));
		$this->assertSame([['in', 'uuid', ['7']], ['eq', 'register_id', 1], ['eq', 'schema_id', 2]], $this->conditions(0));
	}

	public function testUpdateAnswersHowManyRowsChanged(): void {
		$this->affected = [3];

		$changed = $this->rows()->update(new ObjectIndexEntry(ids: [5, 6], uuid: 'u-9', values: ['slug' => 'new']));

		$this->assertSame(3, $changed);
		$this->assertSame(['slug' => 'new'], $this->written(0, 'set'));
	}

	public function testDeleteRemovesTheRowsInChunksOfFiveHundred(): void {
		$uuids = array_map(static fn (int $i): string => 'u-' . $i, range(1, 1200));

		$this->rows()->delete(new ObjectIndexRowSet(ids: [2, 8], uuids: $uuids));

		$this->assertCount(3, $this->queries);
		$sizes = [];
		foreach ([0, 1, 2] as $index) {
			$this->assertSame([ObjectIndexMapper::TABLE], array_column($this->calls($index, 'delete'), 0));
			$this->assertCount(1, $this->calls($index, 'executeStatement'));
			$conditions = $this->conditions($index);
			$sizes[] = count($conditions[0][2]);
			$this->assertSame([['eq', 'register_id', 2], ['eq', 'schema_id', 8]], array_slice($conditions, 1));
		}
		$this->assertSame([500, 500, 200], $sizes);
		$this->assertSame('u-1001', $this->conditions(2)[0][2][0]);
	}

	public function testMarkDeletedStampsTheTimeAndMarkRestoredClearsIt(): void {
		$set = new ObjectIndexRowSet(ids: [1, 2], uuids: ['a', 'b']);

		$this->rows()->markDeleted($set);
		$this->rows()->markRestored($set);

		$this->assertCount(2, $this->queries);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $this->written(0, 'set')['deleted_at']);
		$this->assertSame(['deleted_at' => null], $this->written(1, 'set'));
		$this->assertSame([['in', 'uuid', ['a', 'b']], ['eq', 'register_id', 1], ['eq', 'schema_id', 2]], $this->conditions(1));
	}

	public function testDeleteTableRemovesEveryRowOfOneRegisterAndSchema(): void {
		$this->affected = [12];

		$removed = $this->rows()->deleteTable([4, 11]);

		$this->assertSame(12, $removed);
		$this->assertSame([['eq', 'register_id', 4], ['eq', 'schema_id', 11]], $this->conditions(0));
	}

	public function testCopyTableCopiesEveryRowWithAUuidFromTheMagicTable(): void {
		$this->db->expects($this->once())->method('executeStatement')->willReturnCallback(
			function (string $sql, array $params, array $types): int {
				$this->assertStringContainsString('INSERT INTO *PREFIX*' . ObjectIndexMapper::TABLE, $sql);
				$this->assertStringContainsString('FROM *PREFIX*openregister_table_4_11 WHERE _uuid IS NOT NULL', $sql);
				$this->assertSame([4, 11], $params);
				$this->assertSame([IQueryBuilder::PARAM_INT, IQueryBuilder::PARAM_INT], $types);
				return 25;
			}
		);

		$this->assertSame(25, $this->rows()->copyTable('openregister_table_4_11', [4, 11]));
	}
}
