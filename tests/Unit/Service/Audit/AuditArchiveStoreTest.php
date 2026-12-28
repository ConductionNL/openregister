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
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		/** @var IQueryBuilder&MockObject $qb */
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('orderBy')->willReturnSelf();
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

		$page = $store->archivePage(filters: [], limit: 2, cursor: 0);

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

		$page = $store->archivePage(filters: [], limit: 10, cursor: 0);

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
			limit: 10,
			cursor: 50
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

		$store->archivePage(filters: [], limit: 100000, cursor: 0);
		$this->assertSame(expected: 501, actual: $max);

		$store->archivePage(filters: [], limit: 0, cursor: 0);
		$this->assertSame(expected: 2, actual: $max);
	}//end testTheLimitIsBounded()
}//end class
