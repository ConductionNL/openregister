<?php

/**
 * SearchConditionsTest: the raw search conditions a mapper listing ORs into its query.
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

use OCA\OpenRegister\Db\SearchConditions;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\TestCase;

/**
 * SearchConditions adds one ORed clause and binds its parameters, or touches nothing.
 */
class SearchConditionsTest extends TestCase {
	/**
	 * No condition adds no clause and binds nothing, even when parameters are given.
	 *
	 * @return void
	 */
	public function testNoConditionLeavesTheQueryAlone(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->never())->method('andWhere');
		$qb->expects($this->never())->method('setParameter');

		(new SearchConditions(params: ['q' => '%x%']))->applyTo(qb: $qb);
	}//end testNoConditionLeavesTheQueryAlone()

	/**
	 * The conditions are ORed into one parenthesised clause and every parameter is bound by name.
	 *
	 * @return void
	 */
	public function testConditionsAreOredAndParametersBound(): void {
		$calls = [];
		$qb    = $this->createMock(IQueryBuilder::class);
		$qb->method('andWhere')->willReturnCallback(
			function (...$args) use (&$calls, $qb) {
				$calls[] = ['andWhere', ...$args];
				return $qb;
			}
		);
		$qb->method('setParameter')->willReturnCallback(
			function (...$args) use (&$calls, $qb) {
				$calls[] = ['setParameter', $args[0], $args[1]];
				return $qb;
			}
		);

		$search = new SearchConditions(conditions: ['title LIKE :q', 'slug = :s'], params: ['q' => '%x%', 's' => 'y']);
		$search->applyTo(qb: $qb);

		$this->assertSame(
			[
				['andWhere', '(title LIKE :q OR slug = :s)'],
				['setParameter', 'q', '%x%'],
				['setParameter', 's', 'y'],
			],
			$calls
		);
	}//end testConditionsAreOredAndParametersBound()
}//end class
