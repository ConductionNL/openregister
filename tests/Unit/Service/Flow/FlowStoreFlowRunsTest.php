<?php

/**
 * Scenario of the flow-store spec: a flow authored in the store resolves and runs through the flow engine.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowTriggerMapper;
use OCA\OpenRegister\Db\FlowVersionMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowLocatorStores;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Support\OneServiceContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;

/**
 * A flow saved in the flow store is found by its id and runs to completion, step by step.
 *
 * @spec openspec/specs/flow-store/spec.md#scenario-a-flow-authored-in-the-store-runs
 */
#[CoversClass(FlowLocator::class)]
#[CoversClass(FlowEngine::class)]
final class FlowStoreFlowRunsTest extends TestCase {

	/**
	 * A stored flow of two steps resolves from the store and the engine runs both steps in order, then completes.
	 *
	 * @spec openspec/specs/flow-store/spec.md#scenario-a-flow-authored-in-the-store-runs
	 *
	 * @return void
	 */
	public function testAFlowSavedInTheStoreRunsThroughTheEngine(): void {
		$flow = new Flow();
		$flow->setUuid('stored-flow');
		$flow->setName('Intake');
		$flow->setOwner('alice');
		$flow->setNodes([['id' => 'first', 'type' => 'test.step'], ['id' => 'second', 'type' => 'test.step']]);
		$flow->setEdges([['id' => 'first-second', 'from' => 'first', 'to' => 'second']]);

		$mapper = $this->createMock(originalClassName: FlowMapper::class);
		$mapper->method('findByUuid')->with('stored-flow')->willReturn($flow);
		$locator = new FlowLocator(
			stores: new FlowLocatorStores(
				mapper: $mapper,
				triggerMapper: $this->createMock(originalClassName: FlowTriggerMapper::class),
				versions: $this->createMock(originalClassName: FlowVersionMapper::class)
			),
			container: new OneServiceContainer(id: ObjectOperationsInterface::class, service: $this->createMock(originalClassName: ObjectService::class)),
			logger: new NullLogger()
		);

		$document = $locator->resolveFlow(flowId: 'stored-flow');
		$this->assertIsArray(actual: $document);

		$dispatcher = new class implements FlowStepDispatcher {

			/**
			 * The ids of the steps that ran, in order.
			 *
			 * @var list<string>
			 */
			public array $ran = [];

			/**
			 * The items each step was handed, by step id.
			 *
			 * @var array<string, array<int, mixed>>
			 */
			public array $seen = [];

			/**
			 * Record the step and hand back one item that names it.
			 *
			 * @param array<string, mixed> $step    The step.
			 * @param array<int, mixed>    $items   The items handed in.
			 * @param array<string, mixed> $context The run context.
			 *
			 * @return array<int, mixed> The items out.
			 */
			public function dispatch(array $step, array $items, array $context): array {
				$this->ran[] = (string)$step['id'];
				$this->seen[(string)$step['id']] = $items;
				return [['json' => ['ranBy' => $step['id']]]];
			}//end dispatch()
		};

		$subject = new class {

			/**
			 * The marking the engine keeps on the subject.
			 *
			 * @var array<string, int>
			 */
			public $marking = [];
		};

		$engine = new FlowEngine(builder: new FlowDefinitionBuilder(), logger: new NullLogger());
		$start  = new FlowRunStart(
			flow: $document,
			store: new MethodMarkingStore(false, 'marking'),
			subject: $subject,
			dispatcher: $dispatcher
		);
		$result = $engine->run(start: $start);

		$this->assertSame(expected: FlowEngine::STATUS_COMPLETED, actual: $result['status']);
		$this->assertSame(expected: ['first', 'second'], actual: $dispatcher->ran);
		$handedToSecond = $dispatcher->seen['second'][0]['json']['ranBy'];
		$this->assertSame(expected: 'first', actual: $handedToSecond, message: 'the second step is handed what the first produced');
	}//end testAFlowSavedInTheStoreRunsThroughTheEngine()
}//end class
