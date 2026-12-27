<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\Nodes\SubFlowNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use OCA\OpenRegister\Service\Flow\FlowRunOrigin;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

class SubFlowNodeTest extends TestCase {

	private FlowLocator $resolvers;

	private FlowRunService $runs;

	private SubFlowNode $node;

	protected function setUp(): void {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);

		$this->resolvers = $this->createMock(FlowLocator::class);
		$this->runs = $this->createMock(FlowRunService::class);

		$this->node = new SubFlowNode(
			new \OCA\OpenRegister\Service\Flow\FlowExecution($this->resolvers, $this->runs, new \Psr\Log\NullLogger()),
			new \OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation($l, $this->createMock(IURLGenerator::class))
		);
	}//end setUp()

	private function finishedRun(string $status, array $items = []): FlowRun {
		$run = new FlowRun();
		$run->setStatus($status);
		$run->setItems($items);
		return $run;
	}//end finishedRun()

	/**
	 * A waited child's write outcomes are rolled up into the sub-flow step's report.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-run-outcome-summary/spec.md#requirement-a-sub-flow-run-names-the-run-that-called-it-req-fesr-021
	 */
	public function testAWaitedChildsOutcomesRollUpIntoTheStepsReport(): void {
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'child', 'edges' => []]);
		$this->runs->method('queueRun')->willReturn($this->finishedRun(FlowRun::STATUS_QUEUED));
		$child = $this->finishedRun(FlowRun::STATUS_COMPLETED);
		$child->setLog([['transition' => 'w', 'type' => 'write', 'report' => ['outcomes' => ['created' => 2, 'updated' => 1]]]]);
		$this->runs->method('executePass')->willReturn($child);
		$report = new \OCA\OpenRegister\Service\Flow\FlowStepReport();

		$this->node->execute(new FlowNodeCall(items: [FlowItems::item(json: ['a' => 1]), FlowItems::item(json: ['a' => 2])], config: ['flowId' => 'child', 'fanOut' => true], context: [\OCA\OpenRegister\Service\Flow\FlowStepReport::CONTEXT_KEY => $report]));

		$outcomes = $report->take()['outcomes'];
		$this->assertSame(4, $outcomes['created']);
		$this->assertSame(2, $outcomes['updated']);
	}//end testAWaitedChildsOutcomesRollUpIntoTheStepsReport()

	/**
	 * In a dry run the sub-flow step runs too, and its child run inherits the dry-run mode.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#scenario-a-sub-flow-step-runs-its-child-as-a-dry-run
	 */
	public function testADryRunSimulatesASubFlowByRunningItsChildAsADryRun(): void {
		$this->resolvers->method('resolveFlow')->with('child')->willReturn(['id' => 'child', 'edges' => []]);
		$produced = [FlowItems::item(json: ['answer' => 42])];
		$this->runs->expects($this->once())->method('queueRun')
			->with('child', $this->callback(static fn (\OCA\OpenRegister\Service\Flow\FlowRunQueueOptions $o): bool => (new \OCA\OpenRegister\Service\Flow\FlowRunMode())->isDryRun(context: $o->context) === true))
			->willReturn($this->finishedRun(FlowRun::STATUS_QUEUED));
		$this->runs->method('executePass')->willReturn($this->finishedRun(FlowRun::STATUS_COMPLETED, $produced));

		$out = $this->node->simulate(new FlowNodeCall(items: [], config: ['flowId' => 'child'], context: ['mode' => 'dry-run']));

		$this->assertSame(42, $out[0]['json']['answer']);
	}//end testADryRunSimulatesASubFlowByRunningItsChildAsADryRun()

	/**
	 * A waited sub-flow runs seeded with the step's items, and its output items become the step's output.
	 *
	 * @spec openspec/specs/flow-sub-flow/spec.md#scenario-a-waited-sub-flow-returns-its-result
	 */
	public function testWaitRunsTheSubFlowAndReturnsItsItems(): void {
		$this->resolvers->method('resolveFlow')->with('child')->willReturn(['id' => 'child', 'edges' => []]);

		$stepItems = [FlowItems::item(json: ['in' => 1])];
		$produced = [FlowItems::item(json: ['answer' => 42])];
		$this->runs->method('queueRun')->willReturn($this->finishedRun(FlowRun::STATUS_QUEUED));
		$this->runs->expects($this->once())->method('executePass')
			->with($this->anything(), $this->callback(static fn (FlowRunOrigin $origin): bool => $origin->items === $stepItems))
			->willReturn($this->finishedRun(FlowRun::STATUS_COMPLETED, $produced));

		$out = $this->node->execute(new FlowNodeCall(items: $stepItems, config: ['flowId' => 'child'], context: []));

		$this->assertCount(1, $out);
		$this->assertSame(42, $out[0]['json']['answer']);
	}//end testWaitRunsTheSubFlowAndReturnsItsItems()

	/**
	 * With keepItems a waited, fanned-out sub-flow still runs once per item, but the
	 * step carries on with its own items instead of the children's output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-24-sub-flow-keep-items/specs/flow-sub-flow/spec.md#scenario-a-fanned-out-upsert-hands-on-one-item-per-record
	 */
	public function testKeepItemsCarriesOnWithTheStepsOwnItems(): void {
		$this->resolvers->method('resolveFlow')->with('child')->willReturn(['id' => 'child', 'edges' => []]);
		$stepItems = [FlowItems::item(json: ['key' => 'A-1']), FlowItems::item(json: ['key' => 'A-2'])];
		$followers = [FlowItems::item(json: ['follower' => 1]), FlowItems::item(json: ['follower' => 2])];
		$this->runs->method('queueRun')->willReturn($this->finishedRun(FlowRun::STATUS_QUEUED));
		$this->runs->expects($this->exactly(2))->method('executePass')
			->willReturn($this->finishedRun(FlowRun::STATUS_COMPLETED, $followers));

		$config = ['flowId' => 'child', 'fanOut' => true, 'keepItems' => true];
		$out = $this->node->execute(new FlowNodeCall(items: $stepItems, config: $config, context: []));

		$this->assertSame($stepItems, $out);
	}//end testKeepItemsCarriesOnWithTheStepsOwnItems()

	/**
	 * With keepItems a child that did not complete still fails the step.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-24-sub-flow-keep-items/specs/flow-sub-flow/spec.md#requirement-a-waited-sub-flow-can-keep-its-own-items-req-sfk-001
	 */
	public function testKeepItemsStillRaisesOnAFailedChild(): void {
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'child', 'edges' => []]);
		$this->runs->method('queueRun')->willReturn($this->finishedRun(FlowRun::STATUS_QUEUED));
		$this->runs->method('executePass')->willReturn($this->finishedRun(FlowRun::STATUS_FAILED));

		$this->expectException(\RuntimeException::class);
		$this->node->execute(new FlowNodeCall(items: [FlowItems::item(json: ['a' => 1])], config: ['flowId' => 'child', 'keepItems' => true], context: []));
	}//end testKeepItemsStillRaisesOnAFailedChild()

	/**
	 * The node form offers keepItems as a switch, after the per-item switch.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-24-sub-flow-keep-items/specs/flow-sub-flow/spec.md#requirement-the-node-form-offers-keepitems-req-sfk-002
	 */
	public function testTheFormOffersKeepItemsAsASwitch(): void {
		$fields = $this->node->configForm();
		$keys = array_column($fields, 'key');

		$this->assertSame(['flowId', 'wait', 'fanOut', 'keepItems'], $keys);
		$field = $fields[3];
		$this->assertSame('boolean', $field['type']);
		$this->assertSame('Keep this step\'s own items', $field['label']);
		$this->assertStringContainsString('instead of the flow\'s result', $field['help']);
		$this->assertContains('keepItems', $this->node->configKeys());
	}//end testTheFormOffersKeepItemsAsASwitch()

	public function testFireAndForgetQueuesAndPassesItemsThrough(): void {
		$input = [FlowItems::item(json: ['in' => 1])];

		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'child']);
		$this->runs->expects($this->once())->method('queueRun')->willReturn($this->finishedRun(FlowRun::STATUS_QUEUED));
		$this->runs->expects($this->never())->method('executePass');

		$out = $this->node->execute(new FlowNodeCall(items: $input, config: ['flowId' => 'child', 'wait' => false], context: []));

		// The parent's items are untouched — a fired sub-flow does not feed back.
		$this->assertSame($input, $out);
	}//end testFireAndForgetQueuesAndPassesItemsThrough()

	public function testAnUnknownSubFlowIsRefused(): void {
		$this->resolvers->method('resolveFlow')->willReturn(null);

		$this->expectException(UnexpectedValueException::class);
		$this->node->execute(new FlowNodeCall(items: [], config: ['flowId' => 'nope'], context: []));
	}//end testAnUnknownSubFlowIsRefused()

	/**
	 * @spec openspec/specs/flow-sub-flow/spec.md#scenario-a-flow-cannot-call-itself-round-a-cycle
	 */
	public function testAFlowCannotCallItself(): void {
		// 'child' is already on the stack the run is inside; it resolves, so only the cycle can refuse it.
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'child', 'edges' => []]);
		$this->runs->expects($this->never())->method('queueRun');
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('a flow cannot call itself');
		$this->node->execute(new FlowNodeCall(items: [], config: ['flowId' => 'child'], context: ['flowStack' => ['parent', 'child']]));
	}//end testAFlowCannotCallItself()

	/**
	 * @spec openspec/specs/flow-sub-flow/spec.md#scenario-nesting-past-the-ceiling-is-refused
	 */
	public function testNestingTooDeepIsRefused(): void {
		$deep = array_map(static fn (int $n): string => 'f' . $n, range(1, 16));

		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'one-more', 'edges' => []]);
		$this->runs->expects($this->never())->method('queueRun');
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('Sub-flows are nested too deeply');
		$this->node->execute(new FlowNodeCall(items: [], config: ['flowId' => 'one-more'], context: ['flowStack' => $deep]));
	}//end testNestingTooDeepIsRefused()

	public function testAWaitedSubRunThatDidNotCompleteRaises(): void {
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'child']);
		$this->runs->method('queueRun')->willReturn($this->finishedRun(FlowRun::STATUS_QUEUED));
		$this->runs->method('executePass')->willReturn($this->finishedRun(FlowRun::STATUS_FAILED));

		$this->expectException(RuntimeException::class);
		$this->node->execute(new FlowNodeCall(items: [], config: ['flowId' => 'child'], context: []));
	}//end testAWaitedSubRunThatDidNotCompleteRaises()

	/**
	 * Parent P (pinned to version 1) calls child C: the child run is queued
	 * under C's own id, so the queue path pins it to C's published version (7),
	 * and that pinned child run is the one executed.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#scenario-the-child-pins-its-own-published-version
	 */
	public function testTheChildPinsItsOwnPublishedVersion(): void {
		$this->resolvers->method('resolveFlow')->with('child-c')->willReturn(['id' => 'child-c', 'edges' => []]);
		$child = $this->finishedRun(FlowRun::STATUS_QUEUED);
		$child->setFlowId('child-c');
		$child->setFlowVersion(7);
		$this->runs->expects($this->once())->method('queueRun')
			->with('child-c', $this->callback(static fn (\OCA\OpenRegister\Service\Flow\FlowRunQueueOptions $o): bool => $o->trigger === 'sub-flow'))
			->willReturn($child);
		$this->runs->expects($this->once())->method('executePass')
			->with($this->callback(static fn (\OCA\OpenRegister\Service\Flow\FlowRunPass $pass): bool => $pass->run === $child && $pass->run->getFlowVersion() === 7))
			->willReturn($this->finishedRun(FlowRun::STATUS_COMPLETED, []));

		$this->node->execute(new FlowNodeCall(items: [], config: ['flowId' => 'child-c'], context: ['flowId' => 'parent-p', 'flowVersion' => 1, 'flowStack' => ['parent-p']]));
	}//end testTheChildPinsItsOwnPublishedVersion()

	/**
	 * A sub-flow step naming a never-published flow fails with the queue
	 * path's refusal, which names the flow and that it has no published
	 * version; the draft is never executed.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#scenario-a-child-with-only-a-draft-refuses-the-call
	 */
	public function testAChildWithOnlyADraftRefusesTheCall(): void {
		$this->resolvers->method('resolveFlow')->willReturn(['id' => 'draft-only']);
		$refusal = new \OCA\OpenRegister\Service\Flow\FlowLifecycleRefused(
			reason: \OCA\OpenRegister\Service\Flow\FlowLifecycleRefused::REASON_NO_PUBLISHED_VERSION,
			flowId: 'draft-only'
		);
		$this->runs->method('queueRun')->willThrowException($refusal);
		$this->runs->expects($this->never())->method('executePass');

		try {
			$this->node->execute(new FlowNodeCall(items: [], config: ['flowId' => 'draft-only'], context: []));
			$this->fail('a never-published child was called');
		} catch (\OCA\OpenRegister\Service\Flow\FlowLifecycleRefused $e) {
			$this->assertSame(\OCA\OpenRegister\Service\Flow\FlowLifecycleRefused::REASON_NO_PUBLISHED_VERSION, $e->getReason());
			$this->assertStringContainsString('flow draft-only', $e->getMessage());
			$this->assertStringContainsString('no published version', $e->getMessage());
		}
	}//end testAChildWithOnlyADraftRefusesTheCall()

	public function testASubFlowStepNeedsAFlow(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node->validateConfig([]);
	}//end testASubFlowStepNeedsAFlow()

	public function testItIsAvailableInBothScopes(): void {
		$this->assertTrue($this->node->isAvailableForScope(IManager::SCOPE_ADMIN));
		$this->assertTrue($this->node->isAvailableForScope(IManager::SCOPE_USER));
	}//end testItIsAvailableInBothScopes()

	/**
	 * A step may name its sub-flow by slug: it is resolved in the calling flow's organisation when the step runs.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-a-flow-reference-may-be-a-slug
	 */
	public function testASlugNamesTheSubFlowOfTheCallingFlowsOrganisation(): void {
		$this->resolvers->expects($this->once())->method('resolveFlowReference')
			->with('jira-issue-upsert', 'parent-uuid')
			->willReturn('child-uuid');
		$this->resolvers->expects($this->once())->method('resolveFlow')->with('child-uuid')->willReturn(['id' => 'child-uuid', 'edges' => []]);
		$this->runs->method('queueRun')->willReturn($this->finishedRun(FlowRun::STATUS_QUEUED));
		$this->runs->method('executePass')->willReturn($this->finishedRun(FlowRun::STATUS_COMPLETED, []));

		$this->node->execute(new FlowNodeCall(items: [], config: ['flow' => 'jira-issue-upsert'], context: ['flowId' => 'parent-uuid']));
	}//end testASlugNamesTheSubFlowOfTheCallingFlowsOrganisation()
}//end class
