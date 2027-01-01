<?php

/**
 * QueryPageTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\QueryPage;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A query page sets only the limit and offset it was given.
 */
#[CoversClass(\OCA\OpenRegister\Db\QueryPage::class)]
class QueryPageTest extends TestCase {

	/**
	 * Apply a page and return the limit and offset it set, null when it set none.
	 *
	 * @param QueryPage $page The page.
	 *
	 * @return array{0: int|null, 1: int|null}
	 */
	private function applied(QueryPage $page): array {
		$set = [null, null];
		$qb  = $this->createMock(IQueryBuilder::class);
		$qb->method('setMaxResults')->willReturnCallback(
			function (?int $limit) use (&$set, $qb) {
				$set[0] = $limit;
				return $qb;
			}
		);
		$qb->method('setFirstResult')->willReturnCallback(
			function (int $offset) use (&$set, $qb) {
				$set[1] = $offset;
				return $qb;
			}
		);
		$page->applyTo(qb: $qb);

		return $set;
	}//end applied()

	public function testALimitAndOffsetAreBothSet(): void {
		$this->assertSame([25, 50], $this->applied(new QueryPage(limit: 25, offset: 50)));
	}//end testALimitAndOffsetAreBothSet()

	public function testOnlyALimitLeavesTheOffsetAlone(): void {
		$this->assertSame([10, null], $this->applied(new QueryPage(limit: 10, offset: null)));
	}//end testOnlyALimitLeavesTheOffsetAlone()

	public function testOnlyAnOffsetLeavesTheLimitAlone(): void {
		$this->assertSame([null, 30], $this->applied(new QueryPage(limit: null, offset: 30)));
	}//end testOnlyAnOffsetLeavesTheLimitAlone()

	public function testZeroIsSetNotSkipped(): void {
		$this->assertSame([0, 0], $this->applied(new QueryPage(limit: 0, offset: 0)));
	}//end testZeroIsSetNotSkipped()

	public function testNoLimitAndNoOffsetSetNothing(): void {
		$this->assertSame([null, null], $this->applied(new QueryPage(limit: null, offset: null)));
	}//end testNoLimitAndNoOffsetSetNothing()
}//end class
