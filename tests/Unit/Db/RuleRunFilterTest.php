<?php

/**
 * RuleRunFilterTest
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

use DateTime;
use OCA\OpenRegister\Db\RuleRunFilter;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A rule run filter adds a condition for the verdict, the start and the end it was given, and none for the rest.
 */
#[CoversClass(\OCA\OpenRegister\Db\RuleRunFilter::class)]
class RuleRunFilterTest extends TestCase {

	/**
	 * Apply a filter and return its conditions as "column operator value type" strings, in order.
	 *
	 * @param RuleRunFilter $filter The filter.
	 *
	 * @return array<int, string>
	 */
	private function conditions(RuleRunFilter $filter): array {
		$where = [];
		$expr  = $this->createMock(IExpressionBuilder::class);
		foreach (['eq' => '=', 'gte' => '>=', 'lte' => '<='] as $method => $operator) {
			$expr->method($method)->willReturnCallback(
				static fn (string $column, string $value): string => $column . ' ' . $operator . ' ' . $value
			);
		}

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			static function (mixed $value, mixed $type=IQueryBuilder::PARAM_STR): string {
				if ($value instanceof DateTime) {
					$value = $value->format('Y-m-d');
				}

				return $value . ' ' . $type;
			}
		);
		$qb->method('andWhere')->willReturnCallback(
			function (string $condition) use (&$where, $qb) {
				$where[] = $condition;
				return $qb;
			}
		);
		$filter->applyTo(qb: $qb);

		return $where;
	}//end conditions()

	public function testNoFilterAddsNoCondition(): void {
		$this->assertSame([], $this->conditions(new RuleRunFilter()));
	}//end testNoFilterAddsNoCondition()

	public function testAnEmptyVerdictAddsNoCondition(): void {
		$this->assertSame([], $this->conditions(new RuleRunFilter(verdict: '')));
	}//end testAnEmptyVerdictAddsNoCondition()

	public function testEveryFilterAddsItsConditionInOrder(): void {
		$conditions = $this->conditions(
			new RuleRunFilter(verdict: 'failed', since: new DateTime('2026-12-01'), until: new DateTime('2026-12-28'))
		);

		$this->assertSame(
			[
				'verdict = failed ' . IQueryBuilder::PARAM_STR,
				'created >= 2026-12-01 ' . IQueryBuilder::PARAM_DATETIME_MUTABLE,
				'created <= 2026-12-28 ' . IQueryBuilder::PARAM_DATETIME_MUTABLE,
			],
			$conditions
		);
	}//end testEveryFilterAddsItsConditionInOrder()

	public function testOnlyAnEndAddsOnlyTheEndCondition(): void {
		$this->assertSame(
			['created <= 2026-12-28 ' . IQueryBuilder::PARAM_DATETIME_MUTABLE],
			$this->conditions(new RuleRunFilter(until: new DateTime('2026-12-28')))
		);
	}//end testOnlyAnEndAddsOnlyTheEndCondition()
}//end class
