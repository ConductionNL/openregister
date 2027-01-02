<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of BulkJobGuards (scope, object ceiling, undo-data ceiling and
 * justification refusals with their reasons and details), FlowRunStart
 * (start node override keeps context and streams, refusal shape, walk pass
 * carries the run state) and NativeAggregationStatement::windowedTotal.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\BulkAction\BulkActionInterface;
use OCA\OpenRegister\BulkAction\ReversibleBulkActionInterface;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\BulkJobRefusedException;
use OCA\OpenRegister\Service\Aggregation\NativeAggregationQuery;
use OCA\OpenRegister\Service\Aggregation\NativeAggregationStatement;
use OCA\OpenRegister\Service\BulkJob\BulkJobGuards;
use OCA\OpenRegister\Service\BulkJob\RehearsedJob;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Workflow\Definition;
use Symfony\Component\Workflow\MarkingStore\MarkingStoreInterface;
use Symfony\Component\Workflow\Workflow;

#[CoversClass(\OCA\OpenRegister\Service\BulkJob\BulkJobGuards::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunStart::class)]
#[CoversClass(\OCA\OpenRegister\Service\Aggregation\NativeAggregationStatement::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\RehearsedJob::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\NativeAggregationQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\BulkJob::class)]
#[UsesClass(\OCA\OpenRegister\Exception\BulkJobRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class BulkGuardsRunStartAndWindowedTotalTest extends TestCase {

	private function refusal(callable $act): BulkJobRefusedException {
		try {
			$act();
		} catch (BulkJobRefusedException $e) {
			return $e;
		}
		$this->fail('No refusal');
	}//end refusal()

	public function testScopeNeedsBothRegisterAndSchema(): void {
		$guards = new BulkJobGuards(100);
		$guards->assertScope(1, 2);

		foreach ([[null, 2], [1, null], [null, null]] as [$register, $schema]) {
			try {
				$guards->assertScope($register, $schema);
				$this->fail('No refusal');
			} catch (InvalidArgumentException $e) {
				$this->assertStringStartsWith('A bulk job needs both a register and a schema.', $e->getMessage());
			}
		}
	}//end testScopeNeedsBothRegisterAndSchema()

	public function testCeilingAllowsItsOwnCountAndRefusesOneMore(): void {
		$guards = new BulkJobGuards(100);
		$guards->assertCeiling(10, 10);

		$e = $this->refusal(fn () => $guards->assertCeiling(11, 10));
		$this->assertSame('ceiling', $e->getReason());
		$this->assertSame(['ceiling' => 10, 'count' => 11], $e->getDetails());
		$this->assertStringContainsString('at most 10 objects in one bulk job, and this selection holds 11.', $e->getMessage());
	}//end testCeilingAllowsItsOwnCountAndRefusesOneMore()

	private function reversible(array $plan): ReversibleBulkActionInterface {
		$action = $this->createMock(ReversibleBulkActionInterface::class);
		$action->method('reversalPlanFor')->willReturn($plan);
		return $action;
	}//end reversible()

	public function testUndoCeilingSumsEncodedPlans(): void {
		$plan    = ['n' => 'xxxxx'];
		$size    = strlen((string) json_encode($plan));
		$objects = [new ObjectEntity(), new ObjectEntity()];

		(new BulkJobGuards(2 * $size))->assertUndoCeiling(new RehearsedJob($this->reversible($plan), $objects, []));

		$e = $this->refusal(
			fn () => (new BulkJobGuards((2 * $size) - 1))->assertUndoCeiling(new RehearsedJob($this->reversible($plan), $objects, []))
		);
		$this->assertSame('undo-ceiling', $e->getReason());
		$this->assertSame(['ceiling' => (2 * $size) - 1, 'objects' => 2], $e->getDetails());
		$this->assertStringStartsWith('This instance stores at most ' . ((2 * $size) - 1) . ' bytes of undo data', $e->getMessage());

		(new BulkJobGuards(0))->assertUndoCeiling(new RehearsedJob($this->createMock(BulkActionInterface::class), $objects, []));
	}//end testUndoCeilingSumsEncodedPlans()

	public function testJustificationIsNeededOnlyWhenTheActionAsks(): void {
		$guards = new BulkJobGuards(100);
		$asks   = $this->createMock(BulkActionInterface::class);
		$asks->method('requiresJustification')->willReturn(true);
		$asks->method('getId')->willReturn('anonymise');
		$free = $this->createMock(BulkActionInterface::class);
		$free->method('requiresJustification')->willReturn(false);

		$job = new BulkJob();
		$guards->assertJustification($free, $job);

		$job->setJustification('  ');
		$e = $this->refusal(fn () => $guards->assertJustification($asks, $job));
		$this->assertSame('justification-required', $e->getReason());
		$this->assertSame(['action' => 'anonymise'], $e->getDetails());
		$this->assertSame('The action anonymise cannot be committed without a written reason. Nothing was modified.', $e->getMessage());

		$this->assertSame('justification-required', $this->refusal(fn () => $guards->assertJustification($asks, new BulkJob()))->getReason());

		$job->setJustification('Court order 12');
		$guards->assertJustification($asks, $job);
	}//end testJustificationIsNeededOnlyWhenTheActionAsks()

	private function start(array $flow): FlowRunStart {
		return new FlowRunStart(
			$flow,
			$this->createMock(MarkingStoreInterface::class),
			new stdClass(),
			$this->createMock(FlowStepDispatcher::class)
		);
	}//end start()

	public function testStartingAtOverridesTheInitialNodeOnACopy(): void {
		$start = $this->start(['initial' => 'a', 'nodes' => []])->withContext(['k' => 'v']);

		$this->assertSame($start, $start->startingAt(null));
		$this->assertSame($start, $start->startingAt(''));

		$moved = $start->startingAt('b');
		$this->assertNotSame($start, $moved);
		$this->assertSame(['initial' => 'b', 'nodes' => []], $moved->flow);
		$this->assertSame('a', $start->flow['initial']);
		$this->assertSame(['k' => 'v'], $moved->context);
		$this->assertSame($start->store, $moved->store);
		$this->assertSame($start->subject, $moved->subject);
		$this->assertSame($start->dispatcher, $moved->dispatcher);
		$this->assertNull($moved->streams);
	}//end testStartingAtOverridesTheInitialNodeOnACopy()

	public function testRefusedAndWalkPassCarryTheRunState(): void {
		$start = $this->start(['initial' => 'a'])->withContext(['k' => 'v']);
		$start->items = [['json' => 1]];
		$start->placeItems = ['a' => [['json' => 2]]];

		$this->assertSame(
			['status' => FlowEngine::STATUS_FAILED, 'log' => [], 'context' => ['k' => 'v'], 'items' => [['json' => 1]], 'error' => 'no'],
			$start->refused('no')
		);

		$pass = $start->walkPass(new Workflow(new Definition([], [])));
		$this->assertSame(['k' => 'v'], $pass->context);
		$this->assertSame([['json' => 1]], $pass->items);
		$this->assertSame(['a' => [['json' => 2]]], $pass->placeItems);
		$this->assertSame(['initial' => 'a'], $pass->flow);
	}//end testRefusedAndWalkPassCarryTheRunState()

	public function testWindowedTotalOnlyForCumulativeOnPostgres(): void {
		$postgres = new NativeAggregationQuery('postgres', '"', 't', 'm');
		$mysql    = new NativeAggregationQuery('mysql', '`', 't', 'm');

		$this->assertTrue((new NativeAggregationStatement($postgres, 'sql', true))->windowedTotal());
		$this->assertFalse((new NativeAggregationStatement($postgres, 'sql', false))->windowedTotal());
		$this->assertFalse((new NativeAggregationStatement($mysql, 'sql', true))->windowedTotal());
	}//end testWindowedTotalOnlyForCumulativeOnPostgres()
}//end class
