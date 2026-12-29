<?php

/**
 * FlowNodeResumeScope: narrows a walk's shared context to the one node about to run.
 *
 * Before a node is called, its own resume slot is put into its context, and the
 * resume signal is withheld from every node except the one that suspended and
 * is waiting for it. Split out of RegistryStepDispatcher, which only resolves
 * and calls the node.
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
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-must-be-able-to-resume-from-where-it-stopped
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Scopes the resume slot and the resume signal to one node's context.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-must-be-able-to-resume-from-where-it-stopped
 */
final class FlowNodeResumeScope {
	/**
	 * Scope the resume slot, then the resume signal, to the node about to run.
	 *
	 * @param array $step    The step configuration, whose `id` keys the slot.
	 * @param array $context The node context, modified in place.
	 *
	 * @return FlowNodeResumeState|null The scoped slot, for the caller to clear on a normal return; null when unavailable.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-must-be-able-to-resume-from-where-it-stopped
	 */
	public function apply(array $step, array &$context): ?FlowNodeResumeState {
		$scoped = $this->scopeResumeState(step: $step, context: $context);
		$this->scopeSignal(context: $context, scoped: $scoped);

		return $scoped;
	}//end apply()

	/**
	 * Put this node's resume slot into the context it is about to be called with.
	 *
	 * Returns the scoped handle so the caller can clear it on a normal return.
	 * Null when there is nothing to scope: a dispatcher built by the container
	 * (the flow tester, node unit tests) walks a context with no run behind it,
	 * and a node with no id has no slot to key.
	 *
	 * @param array $step The step configuration, whose `id` keys the slot.
	 * @param array $context The node context, modified in place.
	 *
	 * @return FlowNodeResumeState|null The scoped handle, or null when unavailable.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-must-be-able-to-resume-from-where-it-stopped
	 */
	private function scopeResumeState(array $step, array &$context): ?FlowNodeResumeState {
		$state = ($context[FlowResumeState::CONTEXT_KEY] ?? null);
		if ($state instanceof FlowResumeState === false) {
			return null;
		}

		$nodeId = trim((string)($step['id'] ?? ''));
		if ($nodeId === '') {
			return null;
		}

		$scoped = $state->forNode(nodeId: $nodeId);
		$context[FlowNodeResumeState::CONTEXT_KEY] = $scoped;

		return $scoped;
	}//end scopeResumeState()

	/**
	 * Withhold the resume signal from every node except the one it answers.
	 *
	 * A signal wakes a RUN, but it answers one NODE: the one that suspended and
	 * whose resume slot is still held. The walk's context is shared, so without
	 * this gate every wait node the resumed walk re-enters AFTER the answered
	 * one reads the same payload as its own answer and completes instead of
	 * suspending — a flow with two approval steps auto-approves the second the
	 * moment the first is granted, and a decision step downstream of an answered
	 * task adopts the task's payload as its decision outcome. Observed live on
	 * dossiq case flows (runs f8996ccc and ca50c56c, 2026-09-01): a DECISION
	 * node's outcome held `{decision, node: "ask-indiener", taskId}` — an
	 * applicant task's completion — and a second decision node inherited the
	 * first decision's reference because it never suspended at all.
	 *
	 * The slot is the addressee test, not `$context['resuming']`: the run-wide
	 * flag is true for every node of a resumed walk, while a held slot marks
	 * exactly the node that suspended and has not yet been given its answer.
	 * The dispatcher clears the slot when a node returns, so a wait node
	 * re-entered later in the SAME walk (a loop) asks fresh rather than
	 * re-reading a consumed answer. With no slot machinery at all (a
	 * container-built dispatcher walking a tester context) the signal is
	 * withheld too: with no slots there is no addressee, and withholding makes
	 * the node suspend visibly where delivering would answer the wrong
	 * question silently.
	 *
	 * The strip is LOCAL to this node's context copy — `dispatch()` receives
	 * `$context` by value — so the walk keeps carrying the signal to the node
	 * whose slot it answers, wherever in the round-robin that node is visited.
	 *
	 * @param array $context The node context, modified in place.
	 * @param FlowNodeResumeState|null $scoped This node's resume slot, when it has one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-run-suspended-on-an-external-signal-must-be-reachable
	 */
	private function scopeSignal(array &$context, ?FlowNodeResumeState $scoped): void {
		if (array_key_exists(FlowRunServiceInterface::SIGNAL_CONTEXT_KEY, $context) === false) {
			return;
		}

		if ($scoped !== null && $scoped->isResuming() === true) {
			// This node is the one that suspended: the answer is its to read.
			return;
		}

		unset($context[FlowRunServiceInterface::SIGNAL_CONTEXT_KEY]);

	}//end scopeSignal()
}//end class
