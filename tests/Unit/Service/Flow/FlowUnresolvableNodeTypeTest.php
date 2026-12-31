<?php

/**
 * An unresolvable flow node type fails its step visibly (flow-engine-unification task 1.8): a bare id such as `step` for the catalogue's `acme.step` ends the run as failed with the reason, and is never skipped as a no-op that reports success.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent;
use OCA\OpenRegister\Service\Flow\RegistryStepDispatcher;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;

/**
 * A node that changes observable state: it counts its executions.
 */
class CountingStepNode implements IFlowNode {

	public int $executions = 0;

	public function getId(): string {
		return 'acme.step';
	}

	public function getDisplayName(): string {
		return 'Step';
	}

	public function getDescription(): string {
		return 'Counts its executions.';
	}

	public function getIcon(): string {
		return '';
	}

	public function isAvailableForScope(int $scope): bool {
		return true;
	}

	public function validateConfig(array $config): void {
	}

	public function execute(FlowNodeCall $call): array {
		$this->executions++;
		$out = [];
		foreach ($call->items as $index => $item) {
			$json = (array)($item['json'] ?? []);
			$json['counted'] = $this->executions;
			$out[] = FlowItems::item(json: $json, options: new FlowItemOptions(binary: [], fromItemIndex: $index));
		}

		return $out;
	}
}

/**
 * Marking subject for the walk.
 */
class UnresolvableNodeSubject {

	public $marking = [];
}

#[CoversClass(\OCA\OpenRegister\Service\Flow\RegistryStepDispatcher::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeRegistry::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowEngine::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\EdgeArrival::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowEngineServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExitChoice::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpression::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepCondition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepConditionReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpressionDataOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowGraph::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopAdvance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopPlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopRouting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopAttempts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemPlacement::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeExits::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeTaxonomyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowResumeState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStart::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepOutput::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSubjectItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTokenRouter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkLimit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\ItemFiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\ItemSeed::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\LoweredFlow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\StepDispatch::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Compat\ImplementationForm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeInvoker::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStateDelta::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowErrorPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepRetry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepFailure::class)]
class FlowUnresolvableNodeTypeTest extends TestCase {

	private CountingStepNode $node;

	private FlowEngine $engine;

	private RegistryStepDispatcher $dispatcher;

	protected function setUp(): void {
		$this->node = new CountingStepNode();
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(
			function (RegisterFlowNodesEvent $event): void {
				$event->registerNode($this->node);
			}
		);
		$registry = new FlowNodeRegistry($events, $this->createMock(LoggerInterface::class));
		$this->dispatcher = new RegistryStepDispatcher(registry: $registry);
		$this->engine = new FlowEngine(new FlowDefinitionBuilder(), $this->createMock(LoggerInterface::class));
	}

	private function runFlow(string $firstType): array {
		$flow = [
			'id' => 'palette-flow',
			'nodes' => [
				['id' => 'first', 'type' => $firstType],
				['id' => 'second', 'type' => 'acme.step'],
			],
			'edges' => [['id' => 'first-second', 'from' => 'first', 'to' => 'second']],
		];

		return $this->engine->run(
			start: new FlowRunStart(
				flow: $flow,
				store: new MethodMarkingStore(false, 'marking'),
				subject: new UnresolvableNodeSubject(),
				dispatcher: $this->dispatcher
			)
		);
	}

	public function testANamespacedPaletteNodeRunsAndChangesState(): void {
		$result = $this->runFlow('acme.step');

		$this->assertSame(FlowEngine::STATUS_COMPLETED, $result['status']);
		$this->assertSame(2, $this->node->executions);
	}

	public function testABareIdFailsTheRunWithTheReasonInsteadOfBeingSkipped(): void {
		$result = $this->runFlow('step');

		$this->assertSame(FlowEngine::STATUS_FAILED, $result['status']);
		$this->assertStringContainsString('No app provides the flow node type "step"', (string)$result['error']);
		// Nothing ran: the walk stopped at the unresolvable step, it did not skip past it.
		$this->assertSame(0, $this->node->executions);
	}
}
