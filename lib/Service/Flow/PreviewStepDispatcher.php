<?php

/**
 * The step dispatcher of a flow dry-run.
 *
 * It takes the place of {@see RegistryStepDispatcher} when a flow is tried
 * against an object, and wraps it in a stored dry run. A step whose node
 * declares {@see IFlowSideEffectFree} or {@see IFlowReadOnly} is performed, so
 * the items a later step reads are shaped as in a run and a sync reads its
 * source. A writer that implements {@see IFlowWriteSimulation} is simulated:
 * it decides what it would write, writes nothing, and its items carry the
 * outcome each would have had. Every other step is described and NOT
 * performed: a node that implements
 * {@see IFlowNodePreview} says what it would do, any other node is named as a
 * step that would run, and its input items pass on unchanged. A step that
 * carries a pinned output ({@see PinnedStepOutput}) is neither performed nor
 * described: its configuration is checked and its pinned records pass on.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-dry-run-performs-the-steps-that-only-read-req-fesr-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Performs side-effect-free steps and describes the rest.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class PreviewStepDispatcher implements FlowStepDispatcher {
	/**
	 * What each step would do, by node id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $previews = [];

	/**
	 * The ids of the steps being dispatched, outermost first.
	 *
	 * @var list<string>
	 */
	private array $running = [];

	/**
	 * The previews of the writers inside each top-level step, one per pass, by that step's id.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $nestedPreviews = [];

	/**
	 * Constructor.
	 *
	 * @param FlowNodeRegistryInterface $registry The node registry.
	 * @param FlowStepDispatcher|null $performer Performs the steps a dry run executes, with the run's guard
	 *                                           and acting identity; null invokes the node bare.
	 */
	public function __construct(
		private readonly FlowNodeRegistryInterface $registry,
		private readonly ?FlowStepDispatcher $performer = null,
	) {
	}//end __construct()

	/**
	 * Perform a side-effect-free step, describe any other.
	 *
	 * @param array $step The step (the node) configuration.
	 * @param array $items The input items.
	 * @param array $context Run-level metadata.
	 *
	 * @return array The output items: the pinned ones for a pinned step, the node's for a performed step, the input otherwise.
	 *
	 * @throws \UnexpectedValueException When the step refuses its configuration or its pin is malformed.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	#[\Override]
	public function dispatch(array $step, array $items, array $context): array {
		$type = trim((string)($step['type'] ?? ''));
		if ($type === '') {
			return $items;
		}

		$node = $this->registry->get(type: $type);
		$pinned = $this->pinnedItems(node: $node, step: $step);
		if ($pinned !== null) {
			return $pinned;
		}

		$nodeId = (string)($step['id'] ?? $type);

		return $this->routeWithin(
			node: $node,
			step: $step,
			dryRunStep: new DryRunStep(nodeId: $nodeId, config: (array)($step['config'] ?? []), items: $items, context: $context)
		);
	}//end dispatch()

	/**
	 * Route a step while it counts as the one running, so a writer inside it knows which step owns it.
	 *
	 * @param IFlowNode  $node       The step's node.
	 * @param array      $step       The step as the engine hands it.
	 * @param DryRunStep $dryRunStep The node id, configuration, input items and run context.
	 *
	 * @return array The output items.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-dry-run-simulates-the-writing-steps-req-fesr-002
	 */
	private function routeWithin(IFlowNode $node, array $step, DryRunStep $dryRunStep): array {
		$this->running[] = $dryRunStep->nodeId;
		try {
			return $this->route(node: $node, step: $step, dryRunStep: $dryRunStep);
		} finally {
			array_pop($this->running);
		}
	}//end routeWithin()

	/**
	 * The pinned records of a pinned step, its configuration checked; null for a step without a pin.
	 *
	 * Pinned output stands in for the step, but a configuration the real run refuses still fails here.
	 *
	 * @param IFlowNode $node The step's node.
	 * @param array     $step The step as the engine hands it.
	 *
	 * @return array|null
	 *
	 * @throws \UnexpectedValueException When the step refuses its configuration or its pin is malformed.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	private function pinnedItems(IFlowNode $node, array $step): ?array {
		$pinned = (new PinnedStepOutput())->itemsOf(step: $step);
		if ($pinned === null) {
			return null;
		}

		$node->validateConfig((array)($step['config'] ?? []));
		$this->previews[(string)($step['id'] ?? $step['type'])] = [
			'performed' => false,
			'pinned' => true,
			'summary' => sprintf('%s uses its pinned output (%d item(s))', $node->getDisplayName(), count($pinned)),
		];

		return $pinned;
	}//end pinnedItems()

	/**
	 * Perform a step that only reads, simulate a writer, describe any other.
	 *
	 * @param IFlowNode  $node       The step's node.
	 * @param array      $step       The step as the engine hands it.
	 * @param DryRunStep $dryRunStep The node id, configuration, input items and run context.
	 *
	 * @return array The output items.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-dry-run-performs-the-steps-that-only-read-req-fesr-001
	 */
	private function route(IFlowNode $node, array $step, DryRunStep $dryRunStep): array {
		if ($node instanceof IFlowSideEffectFree || $node instanceof IFlowReadOnly) {
			$this->previews[$dryRunStep->nodeId] = ['performed' => true, 'summary' => $node->getDisplayName()];
			return $this->perform(node: $node, step: $step, dryRunStep: $dryRunStep);
		}

		if ($node instanceof IFlowWriteSimulation) {
			return $this->simulate(node: $node, step: $dryRunStep);
		}

		return $this->previewStep(node: $node, step: $dryRunStep);
	}//end route()

	/**
	 * Perform a step that has no effect or only reads.
	 *
	 * @param IFlowNode $node The step's node.
	 * @param array $step The step as the engine hands it.
	 * @param DryRunStep $dryRunStep The node id, configuration, input items and run context.
	 *
	 * @return array The node's output items.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-dry-run-performs-the-steps-that-only-read-req-fesr-001
	 */
	private function perform(IFlowNode $node, array $step, DryRunStep $dryRunStep): array {
		$context = array_replace($dryRunStep->context, [FlowStepDispatcher::HANDED_CONTEXT_KEY => $this]);
		if ($this->performer !== null) {
			return $this->performer->dispatch(step: $step, items: $dryRunStep->items, context: $context);
		}

		$call = new DryRunStep(nodeId: $dryRunStep->nodeId, config: $dryRunStep->config, items: $dryRunStep->items, context: $context);
		return (new FlowNodeInvoker())->execute(node: $node, call: $call->nodeCall());
	}//end perform()

	/**
	 * Simulate a writer: what it would write, counted per outcome, and nothing written.
	 *
	 * A writer that cannot decide is described instead, with the reason.
	 *
	 * @param IFlowNode&IFlowWriteSimulation $node The step's node.
	 * @param DryRunStep                     $step The node id, configuration, input items and run context.
	 *
	 * @return array The items the writer would output, each with its `_write` outcome.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-dry-run-simulates-the-writing-steps-req-fesr-002
	 */
	private function simulate(IFlowNode&IFlowWriteSimulation $node, DryRunStep $step): array {
		$simulation = (new FlowWriteSimulator())->simulate(node: $node, call: $step->nodeCall());
		if ($simulation['items'] === null) {
			$preview = $this->previewStep(node: $node, step: $step);
			$this->previews[$step->nodeId]['notSimulated'] = $simulation['error'];
			return $preview;
		}

		$this->previews[$step->nodeId] = $simulation['preview'];
		$this->countInsideLoop(preview: $simulation['preview']);

		return $simulation['items'];
	}//end simulate()

	/**
	 * Keep the preview of a simulated writer under the top-level step that runs it, when it runs inside one.
	 *
	 * @param array<string, mixed> $preview The writer's preview, with its outcome counts.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-dry-run-simulates-the-writing-steps-req-fesr-002
	 */
	private function countInsideLoop(array $preview): void {
		if (count($this->running) > 1) {
			$this->nestedPreviews[$this->running[0]][] = $preview;
		}
	}//end countInsideLoop()

	/**
	 * Validate and describe a step that is neither performed nor simulated.
	 *
	 * @param IFlowNode  $node The step's node.
	 * @param DryRunStep $step The node id, configuration, input items and run context.
	 *
	 * @return array The input items, unchanged.
	 *
	 * @throws \UnexpectedValueException When the step refuses its configuration.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	private function previewStep(IFlowNode $node, DryRunStep $step): array {
		// A described step is never executed, so its own check has to run here
		// for a configuration the real run refuses to fail in the dry run too.
		$node->validateConfig($step->config);
		$this->previews[$step->nodeId] = $this->describe(node: $node, step: $step);
		$step->markNotPerformed();

		return $step->items;
	}//end previewStep()

	/**
	 * What a step that is not performed would do.
	 *
	 * @param IFlowNode  $node The step's node.
	 * @param DryRunStep $step The node id, configuration, input items and run context.
	 *
	 * @return array<string, mixed> The preview: `performed` false and the node's summary.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	private function describe(IFlowNode $node, DryRunStep $step): array {
		if ($node instanceof IFlowNodePreview) {
			return array_merge(['performed' => false], $node->preview(call: $step->nodeCall()));
		}

		return ['performed' => false, 'summary' => $node->getDisplayName() . ' would run'];
	}//end describe()

	/**
	 * What each step reached would do, by node id; a step that runs writers carries their previews under `nested`, one per pass.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	public function previews(): array {
		$previews = $this->previews;
		foreach ($this->nestedPreviews as $owner => $nested) {
			$previews[$owner]['nested'] = $nested;
		}

		return $previews;
	}//end previews()
}//end class
