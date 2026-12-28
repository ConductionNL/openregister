<?php

/**
 * Handing the shares of an object's files to their new owner.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\ObjectFileShareReowner;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every share of the given files that someone else owns, and that is not made with the new owner itself, is re-owned,
 * in chunks of 500, and the re-owned count is summed.
 *
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\ObjectFileShareReowner::class)]
final class ObjectFileShareReownerTest extends TestCase {

	/**
	 * Recorded parameters and expressions per query.
	 *
	 * @var list<array{params: list<array{0: mixed, 1: mixed}>, where: list<string>, set: list<string>, table: string}>
	 */
	private array $queries = [];

	/**
	 * A connection whose query builders record what they are told and affect the given counts.
	 *
	 * @param list<int> $affected Rows affected per statement.
	 *
	 * @return IDBConnection The connection.
	 */
	private function connection(array $affected): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(function () use (&$affected): IQueryBuilder {
			$index = count($this->queries);
			$this->queries[$index] = ['params' => [], 'where' => [], 'set' => [], 'table' => ''];
			$expr = $this->createMock(IExpressionBuilder::class);
			$expr->method('in')->willReturnCallback(static fn ($column, $value): string => $column . ' IN ' . $value);
			$expr->method('eq')->willReturnCallback(static fn ($column, $value): string => $column . ' = ' . $value);
			$expr->method('neq')->willReturnCallback(static fn ($column, $value): string => $column . ' <> ' . $value);
			$expr->method('isNull')->willReturnCallback(static fn ($column): string => $column . ' IS NULL');
			$expr->method('orX')->willReturnCallback(static fn (...$parts): ICompositeExpression => new class('(' . implode(' OR ', $parts) . ')') implements ICompositeExpression {
				public function __construct(private string $sql) {
				}

				public function addMultiple(array $parts = []): ICompositeExpression {
					return $this;
				}

				public function add($part): ICompositeExpression {
					return $this;
				}

				public function count(): int {
					return 2;
				}

				public function getType(): string {
					return 'OR';
				}

				public function __toString(): string {
					return $this->sql;
				}
			});

			$qb = $this->createMock(IQueryBuilder::class);
			$qb->method('expr')->willReturn($expr);
			$qb->method('createNamedParameter')->willReturnCallback(function ($value, $type = IQueryBuilder::PARAM_STR) use ($index): string {
				$this->queries[$index]['params'][] = [$value, $type];
				return ':p' . (count($this->queries[$index]['params']) - 1);
			});
			$qb->method('update')->willReturnCallback(function (string $table) use ($qb, $index): IQueryBuilder {
				$this->queries[$index]['table'] = $table;
				return $qb;
			});
			$qb->method('set')->willReturnCallback(function (string $column, $value) use ($qb, $index): IQueryBuilder {
				$this->queries[$index]['set'][] = $column . ' = ' . $value;
				return $qb;
			});
			foreach (['where', 'andWhere'] as $method) {
				$qb->method($method)->willReturnCallback(function ($predicate) use ($qb, $index): IQueryBuilder {
					$this->queries[$index]['where'][] = (string)$predicate;
					return $qb;
				});
			}

			$qb->method('executeStatement')->willReturnCallback(static function () use (&$affected): int {
				return array_shift($affected);
			});
			return $qb;
		});

		return $db;
	}//end connection()

	/**
	 * One chunk: public-link shares of those files not already owned by the new owner are re-owned.
	 *
	 * @return void
	 */
	public function testEveryShareOfTheFilesIsReowned(): void {
		$count = (new ObjectFileShareReowner(db: $this->connection(affected: [2])))->reown(fileIds: [11, 12], owner: 'bob');

		$this->assertSame(2, $count);
		$this->assertCount(1, $this->queries);
		$this->assertSame('share', $this->queries[0]['table']);
		// The initiator moves too: Nextcloud hides a link whose initiator cannot reach the file (live: 404).
		$this->assertSame(['uid_owner = :p0', 'uid_initiator = :p1'], $this->queries[0]['set']);
		// No share_type filter: a colleague's share breaks like a link does (live: 503 'File by id not found').
		$this->assertSame(['file_source IN :p2', 'uid_owner <> :p3', '(share_with IS NULL OR share_with <> :p4)'], $this->queries[0]['where']);
		$this->assertSame(
			[['bob', IQueryBuilder::PARAM_STR], ['bob', IQueryBuilder::PARAM_STR], [[11, 12], IQueryBuilder::PARAM_INT_ARRAY], ['bob', IQueryBuilder::PARAM_STR], ['bob', IQueryBuilder::PARAM_STR]],
			$this->queries[0]['params']
		);
	}//end testEveryShareOfTheFilesIsReowned()

	/**
	 * More than 500 files are re-owned in chunks of 500, and the counts are summed.
	 *
	 * @return void
	 */
	public function testManyFilesAreReownedInChunksOf500(): void {
		$count = (new ObjectFileShareReowner(db: $this->connection(affected: [400, 1])))->reown(fileIds: range(1, 501), owner: 'bob');

		$this->assertSame(401, $count);
		$this->assertCount(2, $this->queries);
		$this->assertCount(500, $this->queries[0]['params'][2][0]);
		$this->assertSame([501], $this->queries[1]['params'][2][0]);
	}//end testManyFilesAreReownedInChunksOf500()

	/**
	 * No files means no query and nothing re-owned.
	 *
	 * @return void
	 */
	public function testNoFilesMeansNoQuery(): void {
		$this->assertSame(0, (new ObjectFileShareReowner(db: $this->connection(affected: [])))->reown(fileIds: [], owner: 'bob'));
		$this->assertSame([], $this->queries);
	}//end testNoFilesMeansNoQuery()

	/**
	 * A connection whose one share lookup finds a row or not, and records the file id asked for.
	 *
	 * @param mixed $row What the lookup fetches: a row, or false for none.
	 *
	 * @return IDBConnection The connection.
	 */
	private function lookup(mixed $row): IDBConnection {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn ($column, $value): string => $column . ' = ' . $value);

		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn($row);
		$result->expects($this->once())->method('closeCursor');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(function ($value, $type = IQueryBuilder::PARAM_STR): string {
			$this->queries[0]['params'][] = [$value, $type];
			return ':p0';
		});
		$qb->method('select')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('from')->willReturnCallback(function (string $table) use ($qb): IQueryBuilder {
			$this->queries[0]['table'] = $table;
			return $qb;
		});
		$qb->method('where')->willReturnCallback(function ($predicate) use ($qb): IQueryBuilder {
			$this->queries[0]['where'][] = (string)$predicate;
			return $qb;
		});
		$qb->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		return $db;
	}//end lookup()

	/**
	 * A file with a share row of any kind has shares.
	 *
	 * @return void
	 */
	public function testAFileWithAShareRowHasShares(): void {
		$this->assertTrue((new ObjectFileShareReowner(db: $this->lookup(row: ['id' => 7])))->hasShares(fileId: 42));
		$this->assertSame('share', $this->queries[0]['table']);
		$this->assertSame(['file_source = :p0'], $this->queries[0]['where']);
		$this->assertSame([[42, IQueryBuilder::PARAM_INT]], $this->queries[0]['params']);
	}//end testAFileWithAShareRowHasShares()

	/**
	 * A file without share rows has none.
	 *
	 * @return void
	 */
	public function testAFileWithoutShareRowsHasNone(): void {
		$this->assertFalse((new ObjectFileShareReowner(db: $this->lookup(row: false)))->hasShares(fileId: 42));
	}//end testAFileWithoutShareRowsHasNone()
}//end class
