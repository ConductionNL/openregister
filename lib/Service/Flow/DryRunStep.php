<?php

/**
 * One step of a dry run: the node id, its configuration, the items it receives and the run context.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * One step of a dry run, as {@see PreviewStepDispatcher} performs or describes it.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
 */
final class DryRunStep {
	/**
	 * Constructor.
	 *
	 * @param string       $nodeId The step's node id, the key its preview is kept under.
	 * @param FlowNodeCall $call   The input items, the step configuration and the run-level metadata.
	 * @param array        $step   The step as the engine hands it, for a dispatcher that performs it; empty when not needed.
	 */
	public function __construct(
		public readonly string $nodeId,
		public readonly FlowNodeCall $call,
		public readonly array $step=[],
	) {
	}//end __construct()

	/**
	 * What the step's node is called with.
	 *
	 * @return FlowNodeCall The items, the step configuration and the context.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	public function nodeCall(): FlowNodeCall {
		return $this->call;
	}//end nodeCall()

	/**
	 * Put `performed: false` on the step's run-log entry, when the context carries its report handle.
	 *
	 * So a stored dry run shows a described step was passed through, not performed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-dry-run-is-a-stored-inspectable-run-req-fesr-003
	 */
	public function markNotPerformed(): void {
		$report = ($this->call->context[FlowStepReport::CONTEXT_KEY] ?? null);
		if ($report instanceof FlowStepReport) {
			$report->put(key: 'performed', value: false);
		}
	}//end markNotPerformed()
}//end class
