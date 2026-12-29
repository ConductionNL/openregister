<?php

/**
 * AuditArchiveStore archive page test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\AuditArchiveStore;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuditArchiveStore::class)]
final class AuditArchiveStoreTest extends TestCase {

	/**
	 * A store whose query builder returns the given rows and records its conditions.
	 *
	 * @param array<int, array<string, mixed>> $rows       The rows the query returns.
	 * @param int|null                         $maxResults Receives the row limit set on the query.
	 * @param array<int, string>               $conditions Receives the column of each condition.
	 *
	 * @return AuditArchiveStore
	 */
	private function store(array $rows, ?int &$maxResults, array &$conditions): AuditArchiveStore {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('lt')->willReturnCallback(static function (string $column) use (&$conditions): string {
			$conditions[] = 'lt:' . $column;
			return 'x';
		});
		$expr->method('eq')->willReturnCallback(static function (string $column) use (&$conditions): string {
			$conditions[] = 'eq:' . $column;
			return 'x';
		});
		$expr->method('neq')->willReturnCallback(static function (string $column) use (&$conditions): string {
			$conditions[] = 'neq:' . $column;
			return 'x';
		});
		$expr->method('isNotNull')->willReturnCallback(static function (string $column) use (&$conditions): string {
			$conditions[] = 'isNotNull:' . $column;
			return 'x';
		});
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		/** @var IQueryBuilder&MockObject $qb */
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('orderBy')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturn(':p');
		$qb->method('setMaxResults')->willReturnCallback(static function (int $max) use (&$maxResults, $qb): IQueryBuilder {
			$maxResults = $max;
			return $qb;
		});
		$qb->method('executeQuery')->willReturn($result);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return new AuditArchiveStore(db: $db);
	}//end store()

	/**
	 * A page with more rows than its limit is cut and carries the id of its last row as cursor.
	 *
	 * @return void
	 */
	public function testAFullPageCarriesTheNextCursor(): void {
		$max        = null;
		$conditions = [];
		$store      = $this->store(rows: [['id' => 30], ['id' => 20], ['id' => 10]], maxResults: $max, conditions: $conditions);

		$page = $store->archivePage(filters: [], page: ['limit' => 2, 'cursor' => 0]);

		$this->assertSame(expected: 3, actual: $max);
		$this->assertSame(expected: [['id' => 30], ['id' => 20]], actual: $page['results']);
		$this->assertSame(expected: 20, actual: $page['nextCursor']);
		$this->assertSame(expected: [], actual: $conditions);
	}//end testAFullPageCarriesTheNextCursor()

	/**
	 * The last page has no next cursor.
	 *
	 * @return void
	 */
	public function testTheLastPageHasNoNextCursor(): void {
		$max        = null;
		$conditions = [];
		$store      = $this->store(rows: [['id' => 5]], maxResults: $max, conditions: $conditions);

		$page = $store->archivePage(filters: [], page: ['limit' => 10, 'cursor' => 0]);

		$this->assertNull(actual: $page['nextCursor']);
		$this->assertSame(expected: [['id' => 5]], actual: $page['results']);
	}//end testTheLastPageHasNoNextCursor()

	/**
	 * A cursor and each filter add their own condition; an unknown filter adds none.
	 *
	 * @return void
	 */
	public function testACursorAndFiltersNarrowTheQuery(): void {
		$max        = null;
		$conditions = [];
		$store      = $this->store(rows: [], maxResults: $max, conditions: $conditions);

		$store->archivePage(
			filters: ['register' => '2', 'schema' => 4, 'object_uuid' => 'abc', 'action' => 'create', 'user' => 'jan', 'bogus' => 'x'],
			page: ['limit' => 10, 'cursor' => 50]
		);

		$this->assertSame(expected: ['lt:id', 'eq:register', 'eq:schema', 'eq:object_uuid', 'eq:action', 'eq:user'], actual: $conditions);
	}//end testACursorAndFiltersNarrowTheQuery()

	/**
	 * The limit is kept between 1 and 500.
	 *
	 * @return void
	 */
	public function testTheLimitIsBounded(): void {
		$max        = null;
		$conditions = [];
		$store      = $this->store(rows: [], maxResults: $max, conditions: $conditions);

		$store->archivePage(filters: [], page: ['limit' => 100000, 'cursor' => 0]);
		$this->assertSame(expected: 501, actual: $max);

		$store->archivePage(filters: [], page: ['limit' => 0, 'cursor' => 0]);
		$this->assertSame(expected: 2, actual: $max);
	}//end testTheLimitIsBounded()

	/**
	 * Only sealed rows are offered for the move, oldest first and capped at the batch size.
	 *
	 * A row the seal sweep has not reached yet stays live: the sweep reads the
	 * live table only, so an unsealed row in the archive would never be sealed.
	 *
	 * @return void
	 */
	public function testOnlySealedRowsAreOfferedForTheMove(): void {
		$maxResults = null;
		$conditions = [];
		$rows = [['id' => 3, 'hash' => 'h3']];
		$store = $this->store(rows: $rows, maxResults: $maxResults, conditions: $conditions);

		$found = $store->rowsCreatedBefore(cutoff: new \DateTimeImmutable('2024-01-01'), belowId: 10);

		$this->assertSame(expected: $rows, actual: $found);
		$this->assertSame(expected: AuditArchiveStore::BATCH_SIZE, actual: $maxResults);
		$this->assertSame(expected: ['lt:created', 'lt:id', 'isNotNull:hash', 'neq:hash'], actual: $conditions);
	}//end testOnlySealedRowsAreOfferedForTheMove()

	/**
	 * The oldest unsealed live row bounds the move; none unsealed reads as null.
	 *
	 * @return void
	 */
	public function testTheOldestUnsealedLiveRowIsFound(): void {
		foreach ([[false, null], ['40', 40]] as [$fetched, $expected]) {
			$result = $this->createMock(IResult::class);
			$result->method('fetchOne')->willReturn($fetched);
			$expr = $this->createMock(IExpressionBuilder::class);
			$expr->expects($this->once())->method('isNull')->with('hash')->willReturn('x');
			$qb = $this->createMock(IQueryBuilder::class);
			$qb->method('select')->willReturnSelf();
			$qb->method('from')->willReturnSelf();
			$qb->method('where')->willReturnSelf();
			$qb->method('setMaxResults')->willReturnSelf();
			$qb->expects($this->once())->method('orderBy')->with('id', 'ASC')->willReturnSelf();
			$qb->method('expr')->willReturn($expr);
			$qb->method('executeQuery')->willReturn($result);
			$db = $this->createMock(IDBConnection::class);
			$db->method('getQueryBuilder')->willReturn($qb);

			$this->assertSame(expected: $expected, actual: (new AuditArchiveStore(db: $db))->earliestUnsealedLiveId());
		}
	}//end testTheOldestUnsealedLiveRowIsFound()

	/**
	 * A connection that records the move's statements and its transaction calls.
	 *
	 * @param array<int, string> $calls   Receives each call in order: begin, insert:<table>, set:<column>, delete:<table>, ids:<list>, commit, rollBack.
	 * @param int|null           $failOn  The number of the insert that throws, or null for none.
	 *
	 * @return IDBConnection&MockObject
	 */
	private function movingConnection(array &$calls, ?int $failOn=null): IDBConnection {
		$inserts = 0;
		$db      = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('beginTransaction')->willReturnCallback(static function () use (&$calls): void {
			$calls[] = 'begin';
		});
		$db->method('commit')->willReturnCallback(static function () use (&$calls): void {
			$calls[] = 'commit';
		});
		$db->method('rollBack')->willReturnCallback(static function () use (&$calls): void {
			$calls[] = 'rollBack';
		});
		$db->method('getQueryBuilder')->willReturnCallback(function () use (&$calls, &$inserts, $failOn): IQueryBuilder {
			$expr = $this->createMock(originalClassName: IExpressionBuilder::class);
			$expr->method('in')->willReturn('x');
			$qb = $this->createMock(originalClassName: IQueryBuilder::class);
			$qb->method('insert')->willReturnCallback(static function (string $table) use (&$calls, $qb): IQueryBuilder {
				$calls[] = 'insert:' . $table;
				return $qb;
			});
			$qb->method('delete')->willReturnCallback(static function (string $table) use (&$calls, $qb): IQueryBuilder {
				$calls[] = 'delete:' . $table;
				return $qb;
			});
			$qb->method('setValue')->willReturnCallback(static function (string $column) use (&$calls, $qb): IQueryBuilder {
				$calls[] = 'set:' . $column;
				return $qb;
			});
			$qb->method('createNamedParameter')->willReturnCallback(static function (mixed $value) use (&$calls): string {
				if (is_array($value) === true) {
					$calls[] = 'ids:' . implode(',', $value);
				}
				return ':p';
			});
			$qb->method('where')->willReturnSelf();
			$qb->method('expr')->willReturn($expr);
			$qb->method('executeStatement')->willReturnCallback(static function () use (&$calls, &$inserts, $failOn): int {
				if (end($calls) !== false && str_starts_with((string) end($calls), 'ids:') === true) {
					return 1;
				}
				$inserts++;
				if ($inserts === $failOn) {
					throw new \RuntimeException('archive insert failed');
				}
				return 1;
			});
			return $qb;
		});

		return $db;
	}//end movingConnection()

	/**
	 * A batch is copied to the archive, then deleted from the live table by id, in one committed transaction.
	 *
	 * @return void
	 */
	public function testAMoveCopiesThenDeletesInOneTransaction(): void {
		$calls = [];
		$store = new AuditArchiveStore(db: $this->movingConnection(calls: $calls));

		$store->move(rows: [['id' => '7', 'hash' => 'h7'], ['id' => '9', 'hash' => 'h9']]);

		$this->assertSame(
			expected: [
				'begin',
				'insert:' . AuditArchiveStore::ARCHIVE, 'set:id', 'set:hash',
				'insert:' . AuditArchiveStore::ARCHIVE, 'set:id', 'set:hash',
				'delete:' . AuditArchiveStore::LIVE, 'ids:7,9',
				'commit',
			],
			actual: $calls
		);
	}//end testAMoveCopiesThenDeletesInOneTransaction()

	/**
	 * A failed insert rolls the batch back, deletes nothing and rethrows.
	 *
	 * @return void
	 */
	public function testAFailedMoveRollsBackAndDeletesNothing(): void {
		$calls = [];
		$store = new AuditArchiveStore(db: $this->movingConnection(calls: $calls, failOn: 2));

		try {
			$store->move(rows: [['id' => '7'], ['id' => '9']]);
			$this->fail(message: 'The failed insert was swallowed.');
		} catch (\RuntimeException $failure) {
			$this->assertSame(expected: 'archive insert failed', actual: $failure->getMessage());
		}

		$this->assertSame(
			expected: ['begin', 'insert:' . AuditArchiveStore::ARCHIVE, 'set:id', 'insert:' . AuditArchiveStore::ARCHIVE, 'set:id', 'rollBack'],
			actual: $calls
		);
	}//end testAFailedMoveRollsBackAndDeletesNothing()
}//end class
