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

		$counts = (new FlowWriteOutcomes())->countOwnItems(items: $items, inherited: $call->items);
		$report = ($call->context[FlowStepReport::CONTEXT_KEY] ?? null);
		if ($report instanceof FlowStepReport) {
			$report->put(key: FlowWriteOutcomes::REPORT_KEY, value: $counts);
		}

		return ['items' => $items, 'preview' => $this->preview(node: $node, counts: $counts), 'error' => null];
	}//end simulate()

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
