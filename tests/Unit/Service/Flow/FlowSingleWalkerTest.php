<?php

/**
 * Unit tests for FlowSingleWalker and FlowWalkParts: the single in-memory walk, driven directly.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowEngineServices;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowSingleWalker;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowWalkParts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;
use Symfony\Component\Workflow\Workflow;

/**
 * Walks a flow through FlowSingleWalker without FlowEngine, so the walk is tested on its own.
 *
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowSingleWalker::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowWalkParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowEngineServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStart::class)]
class FlowSingleWalkerTest extends TestCase {

	/**
	 * The step ids in the order they were dispatched.
	 *
	 * @var string[]
	 */
	private array $dispatched = [];

	/**
	 * A dispatcher that records each step and fails on the one named.
	 */
	private function dispatcher(?string $failOn=null): FlowStepDispatcher {
		$seen = &$this->dispatched;
		return new class($seen, $failOn) implements FlowStepDispatcher {
			public function __construct(private array &$seen, private readonly ?string $failOn) {
			}

			public function dispatch(array $step, array $items, array $context): array {
				$name         = (string)($step['id'] ?? '');
				$this->seen[] = $name;
				if ($name === $this->failOn) {
					throw new RuntimeException('step blew up');
				}

				return $items;
			}
		};
	}//end dispatcher()

	/**
	 * Two steps, first then second.
	 */
	private function linearFlow(?string $onError=null): array {
		$first = ['id' => 'first', 'type' => 'test.step'];
		if ($onError !== null) {
			$first['onError'] = $onError;
		}

		return [
			'id'    => 'linear',
			'nodes' => [$first, ['id' => 'second', 'type' => 'test.step']],
			'edges' => [['id' => 'first-second', 'from' => 'first', 'to' => 'second']],
		];
	}//end linearFlow()

	/**
	 * Set a run up as FlowEngine does, and hand it to the single walk.
	 */
	private function walk(array $flow, FlowStepDispatcher $dispatcher): array {
		$services = new FlowEngineServices();
		$walker   = new FlowSingleWalker(parts: new FlowWalkParts(services: $services, logger: $this->createMock(LoggerInterface::class)));

		$subject = new class {
			public $marking = [];
		};
		$start   = new FlowRunStart(flow: $flow, store: new MethodMarkingStore(false, 'marking'), subject: $subject, dispatcher: $dispatcher);
		$start   = $start->startingAt(node: null);
		$start->items = FlowItems::fromSubject(subject: $subject);

		$workflow = new Workflow(definition: (new FlowDefinitionBuilder())->build(flow: $flow), markingStore: $start->store, name: 'linear');
		$start->placeItems = $services->placement->seedRun(start: $start, workflow: $workflow);

		return $walker->walkSingle(pass: $start->walkPass(workflow: $workflow));
	}//end walk()

	public function testTheWalkFiresEveryStepInOrderAndCompletes(): void {
		$result = $this->walk($this->linearFlow(), $this->dispatcher());

		$this->assertSame(FlowEngine::STATUS_COMPLETED, $result['status']);
		$this->assertSame(['first', 'second'], $this->dispatched);
		$this->assertCount(2, $result['log']);
	}//end testTheWalkFiresEveryStepInOrderAndCompletes()

	public function testAFailedStepEndsTheWalkAsFailedWithItsMessage(): void {
		$result = $this->walk($this->linearFlow(), $this->dispatcher(failOn: 'first'));

		$this->assertSame(FlowEngine::STATUS_FAILED, $result['status']);
		$this->assertSame('step blew up', $result['error']);
		$this->assertSame(['first'], $this->dispatched);
	}//end testAFailedStepEndsTheWalkAsFailedWithItsMessage()

	public function testAContinuePolicyWalksOnPastAFailedStep(): void {
		$result = $this->walk($this->linearFlow(onError: FlowEngine::ON_ERROR_CONTINUE), $this->dispatcher(failOn: 'first'));

		$this->assertSame(FlowEngine::STATUS_COMPLETED, $result['status']);
		$this->assertSame(['first', 'second'], $this->dispatched);
	}//end testAContinuePolicyWalksOnPastAFailedStep()

	public function testADeadLetterPolicyEndsTheWalkInItsOwnState(): void {
		$result = $this->walk($this->linearFlow(onError: FlowEngine::ON_ERROR_DEAD_LETTER), $this->dispatcher(failOn: 'first'));

		$this->assertSame(FlowEngine::STATUS_DEAD_LETTER, $result['status']);
		$this->assertSame('step blew up', $result['error']);
	}//end testADeadLetterPolicyEndsTheWalkInItsOwnState()

	public function testThePartsShareOneSetOfGuardsAndKeepTheServices(): void {
		$services = new FlowEngineServices();
		$parts    = new FlowWalkParts(services: $services, logger: $this->createMock(LoggerInterface::class));

		$this->assertSame($services, $parts->services);
		$this->assertNotSame($parts->routing, (new FlowWalkParts(services: $services, logger: $this->createMock(LoggerInterface::class)))->routing);
		$this->assertSame(
			$parts->guards,
			(new \ReflectionProperty($parts->steps, 'guards'))->getValue($parts->steps)
		);
	}//end testThePartsShareOneSetOfGuardsAndKeepTheServices()
}//end class
