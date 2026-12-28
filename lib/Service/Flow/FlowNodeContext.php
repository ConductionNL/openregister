<?php

/**
 * Builds the context a flow node is dispatched with.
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
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;

/**
 * The context a node is dispatched with: the run's identity fields (always from
 * the run, never from its stored context), the token and resume slots as
 * objects, the guard, the step report, the audit attribution and the flow state.
 *
 * Split from {@see FlowRunService}, which builds the guard and hands it here.
 *
 * @spec openspec/specs/flow-runs/spec.md
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */
final class FlowNodeContext {

	/**
	 * Constructor.
	 *
	 * @param FlowStepHistory  $history The run's step history, which predicts the audit base.
	 * @param FlowStateBinding $state   The flow's own state table.
	 */
	public function __construct(
		private readonly FlowStepHistory $history,
		private readonly FlowStateBinding $state,
	) {
	}//end __construct()

	/**
	 * The node context a walk starts from, before its live handles are added.
	 *
	 * `triggeredBy` carries PROVENANCE into the node context — who caused the run.
	 * Nothing else in lib/ ever wrote this key, so every trigger reached its nodes
	 * ownerless and only hand-injected contexts (tests, harnesses) worked. An
	 * explicit context value still wins for provenance, so a caller can record
	 * that a run was made on someone's behalf. See or#2158.
	 *
	 * 🔴 `runAs` carries AUTHORIZATION, and comes from the RUN — never from the
	 * context, even when the context names one. That asymmetry is the point.
	 * Context is caller-supplied at queue time, so honouring a context `runAs`
	 * would let any caller who can start a flow name the identity its steps
	 * execute as, which is precisely the widening ADR-099 forbids: identity may
	 * narrow along an invocation chain, and widening needs a grant checked
	 * against the caller, not a key in a payload.
	 *
	 * The run's value is re-read on EVERY walk, including a resume, so a run
	 * parked for weeks picks up its identity again rather than carrying a stale
	 * copy forward in its stored context.
	 *
	 * @param FlowRun $run The run being executed.
	 * @param boolean $resuming Whether this walk resumes a suspended run.
	 *
	 * @return array The starting context.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $resuming is a fact about the
	 * run being reported into the context, not a mode switch on this method.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-every-sent-email-is-announced-to-listeners
	 */
	public function baseFor(FlowRun $run, bool $resuming): array {
		$context = ($run->getContext() ?? []);

		$context['runUuid'] = $run->getUuid();
		$context['resuming'] = $resuming;
		$context['triggeredBy'] = ($context['triggeredBy'] ?? $run->getTriggeredBy());

		// Assignment, not coalesce: the run wins over anything the stored context
		// carries. See the docblock — a context-supplied acting identity would be
		// an authoring-time privilege escalation.
		$context[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY] = $run->getRunAs();
		// Same rule as runAs: from the run, never the stored context, so a
		// step handing it to the broker as `actingUserId` cannot be steered.
		$context[FlowCredentialIdentity::CONTEXT_KEY] = ($run->getCredentialIdentity() ?? $run->getRunAs());
		$context[FlowRunServiceInterface::FLOW_ID_CONTEXT_KEY] = $run->getFlowId();

		return $context;
	}//end baseFor()

	/**
	 * Assemble the context a walk's steps are handed.
	 *
	 * Three things travel as OBJECTS rather than values, for one shared reason:
	 * `IFlowNode::execute()` takes `$context` by value, so a plain array could
	 * only ever be read. A handle survives the copy and buys every node write
	 * access without changing the signature any node implements.
	 *
	 * They answer different questions, and conflating them is the trap:
	 *
	 * - the TOKEN is what the run carries — a correlation id, a resolved
	 *   reference. Belongs to the run and dies with it.
	 * - the RESUME STATE is how far each node got. Belongs to the node, and only
	 *   between a suspension and the resume that answers it.
	 * - the GUARD is the run's liveness signal and deadline. Also handed to the
	 *   dispatcher, which checkpoints between steps — but between-steps is not
	 *   enough alone, because a single step that runs past the threshold gets
	 *   the run failed underneath it. A node working in pages checkpoints
	 *   itself; one that returns quickly never needs to.
	 *
	 * The context reports a fresh walk (`resuming` false); a caller that
	 * resumes a suspended run sets `resuming` itself.
	 *
	 * @param FlowRun      $run   The run being executed.
	 * @param FlowRunGuard $guard The run's liveness handle.
	 *
	 * @return array The node context.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-must-be-able-to-resume-from-where-it-stopped
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowToken::fromArray and
	 * FlowResumeState::fromArray are stateless rehydrators for value objects;
	 * injecting a factory to call them would add a dependency without removing
	 * any coupling. Carried over from executePass(), which held the same suppression
	 * for the same two calls before they moved here.
	 */
	public function forNode(FlowRun $run, FlowRunGuard $guard): array {
		$context = $this->baseFor(run: $run, resuming: false);

		$context[FlowToken::CONTEXT_KEY] = FlowToken::fromArray(($context[FlowToken::CONTEXT_KEY] ?? null));
		$context[FlowResumeState::CONTEXT_KEY] = FlowResumeState::fromArray(($context[FlowResumeState::CONTEXT_KEY] ?? null));
		$context[FlowRunGuard::CONTEXT_KEY] = $guard;
		$context[FlowStepReport::CONTEXT_KEY] = new FlowStepReport();

		// ATTRIBUTION. Read BEFORE the walk: the audit rows are written during
		// it, so the base has to be predicted. See {@see FlowStepHistory}.
		$context[FlowRunContextInterface::CONTEXT_RUN] = (string)$run->getUuid();
		$context[FlowRunContextInterface::CONTEXT_BASE] = $this->history->baseFor(runUuid: (string)$run->getUuid());

		$this->state->attach(run: $run, context: $context);

		return $context;
	}//end forNode()
}//end class
