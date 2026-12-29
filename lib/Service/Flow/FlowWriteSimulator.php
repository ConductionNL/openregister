<?php

/**
 * Runs a writer's simulation for a dry run and reports what it would have written.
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
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-dry-run-simulates-the-writing-steps-req-fesr-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use Throwable;

/**
 * Counts the simulated items per outcome, puts the counts in the step report
 * under `outcomes` and in the step preview, and turns a writer that throws
 * into a reason instead of a failed dry run.
 */
final class FlowWriteSimulator {

	/**
	 * Simulate one writing step.
	 *
	 * @param IFlowNode&IFlowWriteSimulation $node The writer.
	 * @param FlowNodeCall $call The step's items, configuration and run context.
	 *
	 * @return array{items: array|null, preview: array<string, mixed>, error: string|null} The simulated items and
	 *                                                                                     the preview, or null items
	 *                                                                                     and the reason.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-dry-run-simulates-the-writing-steps-req-fesr-002
	 */
	public function simulate(IFlowNode&IFlowWriteSimulation $node, FlowNodeCall $call): array {
		try {
			$items = $node->simulate(call: $call);
		} catch (Throwable $error) {
			return ['items' => null, 'preview' => [], 'error' => $error->getMessage()];
		}

		$counts = $this->outcomes(call: $call, items: $items);

		return ['items' => $items, 'preview' => $this->preview(node: $node, counts: $counts), 'error' => null];
	}//end simulate()

	/**
	 * The outcomes of a simulated step, kept in its report.
	 *
	 * A step that reported outcomes of its own (a sub-flow adding up what its children
	 * would write, a repeat step adding up its passes) keeps them; for any other step the
	 * outcomes are counted from the write records its items gained.
	 *
	 * @param FlowNodeCall $call  The step's call.
	 * @param array        $items The simulated items.
	 *
	 * @return array<string, int> The outcome counts.
	 *
	 * @spec openspec/changes/dry-run-sub-flow-outcomes/specs/flow-run-outcome-summary/spec.md
	 */
	private function outcomes(FlowNodeCall $call, array $items): array {
		$report = ($call->context[FlowStepReport::CONTEXT_KEY] ?? null);
		if ($report instanceof FlowStepReport === false) {
			$report = null;
		}

		$reported = $report?->value(key: FlowWriteOutcomes::REPORT_KEY);
		if (is_array($reported) === true) {
			return $reported;
		}

		$counts = (new FlowWriteOutcomes())->countOwnItems(items: $items, inherited: $call->items);
		$report?->put(key: FlowWriteOutcomes::REPORT_KEY, value: $counts);

		return $counts;
	}//end outcomes()

	/**
	 * The preview of a simulated step.
	 *
	 * @param IFlowNode $node The writer.
	 * @param array<string, int> $counts The outcome counts.
	 *
	 * @return array<string, mixed>
	 */
	private function preview(IFlowNode $node, array $counts): array {
		return [
			'performed' => false,
			'simulated' => true,
			'summary' => $node->getDisplayName() . ' was simulated',
			FlowWriteOutcomes::REPORT_KEY => $counts,
		];
	}//end preview()
}//end class
