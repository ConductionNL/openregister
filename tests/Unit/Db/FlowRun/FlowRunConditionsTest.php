<?php

/**
 * Tests for FlowRunConditions, the WHERE fragments the run queries share.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\FlowRun;

use OCA\OpenRegister\Db\FlowRun\FlowRunConditions;
use OCA\OpenRegister\Db\FlowRunViewer;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/flow-runs/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\FlowRun\FlowRunConditions::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRunViewer::class)]
class FlowRunConditionsTest extends TestCase {

	public function testAnUnscopedViewerAddsNoCondition(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->never())->method('andWhere');

		(new FlowRunConditions())->scopeToVisible($qb, new FlowRunViewer(null, ['f1']));
	}

	public function testACallerSeesTheirOwnRunsAndTheRunsOfTheirFlows(): void {
		$or = $this->createMock(ICompositeExpression::class);
		$or->expects($this->once())->method('add')->with('in(flow_id)');
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->expects($this->once())->method('orX')->with('eq(triggered_by)')->willReturn($or);
		$expr->method('eq')->willReturnCallback(static fn (string $column): string => 'eq(' . $column . ')');
		$expr->method('in')->willReturnCallback(static fn (string $column): string => 'in(' . $column . ')');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturn(':p');
		$qb->expects($this->once())->method('andWhere')->with($or);

		(new FlowRunConditions())->scopeToVisible($qb, new FlowRunViewer('alice', ['f1']));
	}

	public function testBlankOrganisationAndSubjectNarrowNothing(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->never())->method('andWhere');

		$conditions = new FlowRunConditions();
		$conditions->narrowToOrganisation($qb, '');
		$conditions->narrowToOrganisation($qb, null);
		$conditions->narrowToSubject($qb, '');
		$conditions->narrowToSubject($qb, null);
	}

	public function testANamedOrganisationNarrowsTheQuery(): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->expects($this->once())->method('eq')->with('organisation', ':p')->willReturn('eq(organisation)');
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->with('org-1')->willReturn(':p');
		$qb->expects($this->once())->method('andWhere')->with('eq(organisation)');

		(new FlowRunConditions())->narrowToOrganisation($qb, 'org-1');
	}

	public function testFetchTotalReadsOneIntegerAndClosesTheCursor(): void {
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn('42');
		$result->expects($this->once())->method('closeCursor');
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('executeQuery')->willReturn($result);

		$this->assertSame(42, (new FlowRunConditions())->fetchTotal($qb));
	}

	public function testCreatedBeforeComparesTheCreationMomentAsADateTime(): void {
		$before = new \DateTime('2026-01-01 00:00:00');
		$expr   = $this->createMock(IExpressionBuilder::class);
		$expr->expects($this->once())->method('lt')->with('created', ':p')->willReturn('lt(created)');
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->expects($this->once())->method('createNamedParameter')
			->with($before, IQueryBuilder::PARAM_DATETIME_MUTABLE)->willReturn(':p');

		$this->assertSame('lt(created)', (new FlowRunConditions())->createdBefore($qb, $before));
	}

	public function testHasIdInBindsTheIdsAsAnIntegerList(): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->expects($this->once())->method('in')->with('id', ':p')->willReturn('in(id)');
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->expects($this->once())->method('createNamedParameter')
			->with([3, 5], IQueryBuilder::PARAM_INT_ARRAY)->willReturn(':p');

		$this->assertSame('in(id)', (new FlowRunConditions())->hasIdIn($qb, [3, 5]));
	}
}
