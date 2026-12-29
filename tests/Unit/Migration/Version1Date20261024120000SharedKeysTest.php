<?php

/**
 * Direct test for Version1Date20261024120000::sharedKeys.
 *
 * The migration's own test replaces sharedKeys(); this one runs it over a
 * recording query builder, so the query it asks and the count it answers are pinned.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261024120000;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20261024120000::class)]
final class Version1Date20261024120000SharedKeysTest extends TestCase {

	/**
	 * Each task key held by more than one task is one row of the grouped query, and the count is the number of rows.
	 *
	 * @return void
	 */
	public function testSharedKeysCountsTheKeysHeldMoreThanOnce(): void {
		$calls = [];
		$qb    = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'groupBy', 'having'] as $method) {
			$qb->method($method)->willReturnCallback(
				function (...$args) use ($method, &$calls, $qb): IQueryBuilder {
					$calls[$method] = $args;
					return $qb;
				}
			);
		}

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('isNotNull')->with('task_key')->willReturn('task_key IS NOT NULL');
		$expr->method('gt')->willReturnCallback(static fn ($left, $right): string => 'COUNT(*) > ' . $right);
		$qb->method('expr')->willReturn($expr);
		$func = $this->createMock(IFunctionBuilder::class);
		$func->method('count')->with('*')->willReturn($this->createMock(IQueryFunction::class));
		$qb->method('func')->willReturn($func);
		$qb->method('createNamedParameter')->with(1)->willReturn(':one');

		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn([['task_key' => 'intake'], ['task_key' => 'review']]);
		$result->expects($this->once())->method('closeCursor');
		$qb->expects($this->once())->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$this->assertSame(2, (new Version1Date20261024120000($db))->sharedKeys());
		$this->assertSame(['task_key'], $calls['select']);
		$this->assertSame(Version1Date20261024120000::TABLE, $calls['from'][0]);
		$this->assertSame(['task_key IS NOT NULL'], $calls['where']);
		$this->assertSame(['task_key'], $calls['groupBy']);
		$this->assertSame(['COUNT(*) > :one'], $calls['having']);
	}//end testSharedKeysCountsTheKeysHeldMoreThanOnce()
}//end class
