<?php

/**
 * OutcomeFilterTest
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

use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\QueryPage;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An outcome filter narrows by outcome when it has one, and pages the query when it has a page.
 */
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[CoversClass(\OCA\OpenRegister\Db\OutcomeFilter::class)]
class OutcomeFilterTest extends TestCase {

	/**
	 * Apply a filter and return what it did to the query, as lines, in order.
	 *
	 * @param OutcomeFilter $filter The filter.
	 *
	 * @return array<int, string>
	 */
	private function applied(OutcomeFilter $filter): array {
		$done = [];
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn (string $column, string $value): string => $column . ' = ' . $value);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(static fn (mixed $value): string => ':' . $value);
		$qb->method('andWhere')->willReturnCallback(
			function (string $condition) use (&$done, $qb) {
				$done[] = 'where ' . $condition;
				return $qb;
			}
		);
		$qb->method('setMaxResults')->willReturnCallback(
			function (?int $limit) use (&$done, $qb) {
				$done[] = 'limit ' . $limit;
				return $qb;
			}
		);
		$qb->method('setFirstResult')->willReturnCallback(
			function (int $offset) use (&$done, $qb) {
				$done[] = 'offset ' . $offset;
				return $qb;
			}
		);
		$filter->applyTo(qb: $qb);

		return $done;
	}//end applied()

	public function testNoOutcomeAndNoPageChangeNothing(): void {
		$this->assertSame([], $this->applied(new OutcomeFilter()));
	}//end testNoOutcomeAndNoPageChangeNothing()

	public function testAnOutcomeNarrowsTheQuery(): void {
		$this->assertSame(['where outcome = :skipped'], $this->applied(new OutcomeFilter(outcome: 'skipped')));
	}//end testAnOutcomeNarrowsTheQuery()

	public function testAnOutcomeAndAPageNarrowThenPage(): void {
		$this->assertSame(
			['where outcome = :failed', 'limit 20', 'offset 40'],
			$this->applied(new OutcomeFilter(outcome: 'failed', page: new QueryPage(limit: 20, offset: 40)))
		);
	}//end testAnOutcomeAndAPageNarrowThenPage()

	public function testAPageAloneOnlyPages(): void {
		$this->assertSame(['limit 5'], $this->applied(new OutcomeFilter(page: new QueryPage(limit: 5, offset: null))));
	}//end testAPageAloneOnlyPages()
}//end class
