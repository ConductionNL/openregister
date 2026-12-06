<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Object\UniqueUuidIndex;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * UniqueUuidIndex::duplicates, which no test reached: the uuids held by more than one row,
 * with their counts, capped at the sample size.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class UniqueUuidIndexDuplicatesDirectTest extends TestCase {

	private IQueryBuilder&MockObject $qb;

	private IResult&MockObject $result;

	private IExpressionBuilder&MockObject $expr;

	private UniqueUuidIndex $index;

	protected function setUp(): void {
		parent::setUp();
		$this->qb     = $this->createMock(IQueryBuilder::class);
		$this->result = $this->createMock(IResult::class);
		$this->expr   = $this->createMock(IExpressionBuilder::class);
		$count = $this->createMock(IQueryFunction::class);
		$func  = $this->createMock(IFunctionBuilder::class);
		$func->method('count')->with('*')->willReturn($count);

		foreach (['select', 'selectAlias', 'from', 'where', 'groupBy', 'having', 'orderBy', 'setMaxResults'] as $chain) {
			$this->qb->method($chain)->willReturnSelf();
		}

		$this->qb->method('func')->willReturn($func);
		$this->qb->method('expr')->willReturn($this->expr);
		$this->qb->method('createNamedParameter')->with(1)->willReturn(':one');
		$this->qb->method('executeQuery')->willReturn($this->result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($this->qb);
		$this->index = new UniqueUuidIndex($db, $this->createMock(IConfig::class));
	}//end setUp()

	public function testUuidsHeldMoreThanOnceComeBackWithTheirCounts(): void {
		$this->qb->expects($this->once())->method('from')->with('openregister_table_3_9')->willReturnSelf();
		$this->qb->expects($this->once())->method('groupBy')->with('_uuid')->willReturnSelf();
		$this->qb->expects($this->once())->method('setMaxResults')->with(5)->willReturnSelf();
		$this->expr->expects($this->once())->method('isNotNull')->with('_uuid')->willReturn('_uuid IS NOT NULL');
		$this->expr->expects($this->once())->method('gt')->with($this->anything(), ':one')->willReturn('COUNT(*) > 1');
		$this->qb->expects($this->once())->method('having')->with('COUNT(*) > 1')->willReturnSelf();
		$this->result->method('fetch')->willReturnOnConsecutiveCalls(
			['_uuid' => 'a-1', 'cnt' => '2'],
			['_uuid' => 'b-2', 'cnt' => 4],
			false
		);
		$this->result->expects($this->once())->method('closeCursor');

		$this->assertSame(['a-1' => 2, 'b-2' => 4], $this->index->duplicates('openregister_table_3_9', 5));
	}//end testUuidsHeldMoreThanOnceComeBackWithTheirCounts()

	public function testNoDuplicatesIsAnEmptyListAndTheDefaultCapIsTheSample(): void {
		$this->qb->expects($this->once())->method('setMaxResults')->with(UniqueUuidIndex::SAMPLE)->willReturnSelf();
		$this->result->method('fetch')->willReturn(false);

		$this->assertSame([], $this->index->duplicates('openregister_table_3_9'));
	}//end testNoDuplicatesIsAnEmptyListAndTheDefaultCapIsTheSample()
}//end class
