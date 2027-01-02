<?php

/**
 * Tests for the payload a waited sub-flow child without fanOut starts with.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowExecution;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\SubFlowNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * @spec openspec/changes/archive/2027-01-01-flow-child-payload-reference/specs/flow-sub-flow/spec.md#requirement-a-waited-child-that-does-not-read-payload-gets-a-reference-req-fcpr-001
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SubFlowChildRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SubFlowPayloadUse::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SubFlowNode::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowToken::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExecution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunOrigin::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunQueueOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LogicNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SubFlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SubFlowTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunConstants::class)]
class SubFlowChildPayloadReferenceTest extends TestCase {

	/** @var FlowLocator&\PHPUnit\Framework\MockObject\Stub */
	private FlowLocator $resolvers;

	/** @var FlowRunService&\PHPUnit\Framework\MockObject\Stub */
	private FlowRunService $runs;

	/** @var array<string, mixed>|null */
	private ?array $childContext = null;

	/**
	 * Build the collaborators and capture the context each child is queued with.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->resolvers = $this->createStub(FlowLocator::class);
		$this->runs = $this->createStub(FlowRunService::class);
		$this->runs->method('queueRun')->willReturnCallback(
			function (string $flowId, FlowRunQueueOptions $options): FlowRun {
				$this->childContext = $options->context;
				return $this->flowRun(status: FlowRun::STATUS_QUEUED);
			}
		);
		$this->runs->method('executePass')->willReturn($this->flowRun(status: FlowRun::STATUS_COMPLETED));
	}//end setUp()

	/**
	 * A run in a given status with no items.
	 *
	 * @param string $status The status.
	 *
	 * @return FlowRun
	 */
	private function flowRun(string $status): FlowRun {
		$run = new FlowRun();
		$run->setStatus($status);
		$run->setItems([]);
		$run->setContext([]);
		return $run;
	}//end flowRun()

	/**
	 * Run the sub-flow step with a 200-row parent payload and the given child flow.
	 *
	 * @param array<string, mixed> $childFlow The child flow's document.
	 * @param array<string, mixed> $config    The step configuration.
	 *
	 * @return void
	 */
	private function runStep(array $childFlow, array $config = ['flow' => 'child']): void {
		$l = $this->createStub(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		$this->resolvers->method('resolveFlow')->willReturn($childFlow);
		$node = new SubFlowNode(
			new FlowExecution($this->resolvers, $this->runs, new NullLogger()),
			new FlowNodePresentation($l, $this->createStub(IURLGenerator::class))
		);

		$rows = array_map(static fn (int $i): array => ['id' => $i, 'title' => 'Row '.$i], range(1, 200));
		$node->execute(new FlowNodeCall(
			items: [['json' => ['id' => 1]]],
			config: $config,
			context: ['runUuid' => 'parent-run', 'payload' => ['rows' => $rows]]
		));
	}//end runStep()

	/**
	 * A waited child without fanOut that never reads payload gets the parent's run uuid, not its payload.
	 *
	 * @return void
	 */
	public function testAChildThatDoesNotReadPayloadGetsAReference(): void {
		$this->runStep(childFlow: ['id' => 'child', 'trigger' => ['type' => 'manual'], 'nodes' => [], 'edges' => []]);

		self::assertIsArray($this->childContext);
		self::assertArrayNotHasKey('payload', $this->childContext);
		self::assertSame('parent-run', $this->childContext['parentRunUuid']);
	}//end testAChildThatDoesNotReadPayloadGetsAReference()

	/**
	 * A waited child whose expressions read payload still gets the parent's payload whole.
	 *
	 * @return void
	 */
	public function testAChildThatReadsPayloadStillGetsIt(): void {
		$this->runStep(
			childFlow: [
				'id'    => 'child',
				'nodes' => [['id' => 'n1', 'type' => 'set', 'config' => ['values' => ['n' => '{{ payload.rows }}']]]],
				'edges' => [],
			]
		);

		self::assertCount(200, $this->childContext['payload']['rows']);
		self::assertArrayNotHasKey('parentRunUuid', $this->childContext);
	}//end testAChildThatReadsPayloadStillGetsIt()

	/**
	 * A fire-and-forget child keeps the payload: a queued child without a subject is seeded from it.
	 *
	 * @return void
	 */
	public function testAFireAndForgetChildKeepsThePayload(): void {
		$this->runStep(childFlow: ['id' => 'child', 'nodes' => [], 'edges' => []], config: ['flow' => 'child', 'wait' => false]);

		self::assertCount(200, $this->childContext['payload']['rows']);
	}//end testAFireAndForgetChildKeepsThePayload()
}//end class
