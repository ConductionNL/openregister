<?php

/**
 * FlowTriggerMapper's orphan sweep removes only rows whose flow is gone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

use OCA\OpenRegister\Db\FlowReadCache;
use OCA\OpenRegister\Db\FlowTriggerMapper;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * The orphan sweep of the derived trigger index.
 */
class FlowTriggerMapperOrphanTest extends TestCase {

	/**
	 * The delete is restricted to rows whose flow_uuid is not in the flows table.
	 *
	 * 🔴 THE `notIn` IS THE WHOLE SAFETY PROPERTY: without it the sweep empties
	 * the index and every live flow stops firing. So the test asserts the
	 * predicate is built against the flows table, not merely that a delete ran.
	 *
	 * @return void
	 */
	public function testDeleteOrphanedOnlyRemovesRowsWhoseFlowIsGone(): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->expects($this->once())
			->method('notIn')
			->with('flow_uuid', '(SELECT uuid FROM oc_openregister_flows)')
			->willReturn('flow_uuid NOT IN (...)');

		$sub = $this->createMock(IQueryBuilder::class);
		$sub->expects($this->once())->method('select')->with('uuid')->willReturnSelf();
		$sub->expects($this->once())->method('from')->with('openregister_flows')->willReturnSelf();
		$sub->method('getSQL')->willReturn('SELECT uuid FROM oc_openregister_flows');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createFunction')->willReturnArgument(0);
		$qb->expects($this->once())->method('delete')->with(FlowTriggerMapper::TABLE)->willReturnSelf();
		$qb->expects($this->once())->method('where')->with('flow_uuid NOT IN (...)')->willReturnSelf();
		$qb->expects($this->once())->method('executeStatement')->willReturn(88);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnOnConsecutiveCalls($qb, $sub);

		$this->assertSame(88, (new FlowTriggerMapper($db))->deleteOrphaned());
	}//end testDeleteOrphanedOnlyRemovesRowsWhoseFlowIsGone()

	/**
	 * The shared index answers are dropped, so no reader keeps naming a removed flow.
	 *
	 * @return void
	 */
	public function testDeleteOrphanedForgetsTheSharedAnswers(): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$sub = $this->createMock(IQueryBuilder::class);
		$sub->method('select')->willReturnSelf();
		$sub->method('from')->willReturnSelf();
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('delete')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('executeStatement')->willReturn(0);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnOnConsecutiveCalls($qb, $sub);
		$reads = $this->createMock(FlowReadCache::class);
		$reads->expects($this->once())->method('forget');

		$this->assertSame(0, (new FlowTriggerMapper($db, $reads))->deleteOrphaned());
	}//end testDeleteOrphanedForgetsTheSharedAnswers()
}//end class
