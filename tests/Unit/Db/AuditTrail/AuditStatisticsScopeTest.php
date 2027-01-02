<?php

/**
 * AuditStatisticsScopeTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\AuditTrail
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\AuditTrail;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\AuditTrail\AuditStatisticsScope;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Audit statistics narrow to the register and schema they name, and count the lines created in the last hours.
 */
#[CoversClass(\OCA\OpenRegister\Db\AuditTrail\AuditStatisticsScope::class)]
class AuditStatisticsScopeTest extends TestCase {

	/**
	 * Bound parameter values, in order.
	 *
	 * @var array<int, array{0: mixed, 1: mixed}>
	 */
	private array $params = [];

	/**
	 * Conditions added with andWhere, in order.
	 *
	 * @var array<int, string>
	 */
	private array $where = [];

	/**
	 * A query builder double that records its parameters and conditions.
	 *
	 * @return IQueryBuilder
	 */
	private function qb(): IQueryBuilder {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn (string $c, string $v): string => $c . ' = ' . $v);
		$expr->method('gte')->willReturnCallback(static fn (string $c, string $v): string => $c . ' >= ' . $v);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			function (mixed $value, mixed $type) {
				$this->params[] = [$value, $type];
				return ':p' . count($this->params);
			}
		);
		$qb->method('andWhere')->willReturnCallback(
			function (string $condition) use (&$qb) {
				$this->where[] = $condition;
				return $qb;
			}
		);

		return $qb;
	}//end qb()

	public function testARegisterAndSchemaNarrowAsStrings(): void {
		(new AuditStatisticsScope(registerId: 3, schemaId: 12))->narrow(qb: $this->qb());

		$this->assertSame(['register = :p1', 'schema = :p2'], $this->where);
		$this->assertSame([['3', IQueryBuilder::PARAM_STR], ['12', IQueryBuilder::PARAM_STR]], $this->params);
	}//end testARegisterAndSchemaNarrowAsStrings()

	public function testNoIdsNarrowNothing(): void {
		(new AuditStatisticsScope())->narrow(qb: $this->qb());
		(new AuditStatisticsScope(schemaId: null))->narrow(qb: $this->qb());

		$this->assertSame([], $this->where);
	}//end testNoIdsNarrowNothing()

	public function testOnlyASchemaNarrowsBySchema(): void {
		(new AuditStatisticsScope(schemaId: 12))->narrow(qb: $this->qb());

		$this->assertSame(['schema = :p1'], $this->where);
	}//end testOnlyASchemaNarrowsBySchema()

	public function testTheWindowStartsTheGivenHoursAgo(): void {
		$scope        = new AuditStatisticsScope();
		$scope->hours = 6;
		$before       = time();
		$condition    = $scope->createdInWindow(qb: $this->qb());

		$this->assertSame('created >= :p1', $condition);
		$since = strtotime($this->params[0][0]);
		$this->assertEqualsWithDelta($before - (6 * 3600), $since, 5);
		$this->assertSame(IQueryBuilder::PARAM_STR, $this->params[0][1]);
	}//end testTheWindowStartsTheGivenHoursAgo()

	public function testWithoutHoursTheWindowIsADay(): void {
		$scope        = new AuditStatisticsScope();
		$scope->hours = null;
		$before       = time();
		$scope->createdInWindow(qb: $this->qb());

		$this->assertEqualsWithDelta($before - (24 * 3600), strtotime($this->params[0][0]), 5);
		$this->assertSame(10, $scope->limit);
		$this->assertSame([], $scope->exclude);
	}//end testWithoutHoursTheWindowIsADay()
}//end class
