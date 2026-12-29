<?php

/**
 * Opens a hop's attribution frame and asks oversight whether the hop may run.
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
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * What happens before every hop of either walk: the attribution frame and the oversight check.
 *
 * Moved out of FlowEngine, which both walks share it with, so the engine stays
 * under phpmd's method limit.
 *
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */
final class FlowHopGuard {
	/**
	 * Set up the guard.
	 *
	 * @param FlowEngineServices $services The engine services; their run context takes the frames.
	 * @param ?FlowOversightRegistry $oversight The pre-hop gate; absent, nothing objects.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	public function __construct(
		private readonly FlowEngineServices $services,
		private readonly ?FlowOversightRegistry $oversight,
	) {
	}//end __construct()

	/**
	 * Open an attribution frame for the hop about to run.
	 *
	 * Split out of run() so the walk reads as the walk. The arithmetic is the
	 * part worth keeping together: the step number is the run's sequence BASE
	 * plus this hop's index in the segment log, and `recordSteps()` numbers the
	 * same entries from the same base in the same order — so an attributed audit
	 * row and its FlowRunStep row carry the same number. Deriving it from a
	 * dispatch counter instead desynchronises the moment a step is PINNED, since
	 * a pin logs an entry without ever reaching the dispatcher.
	 *
	 * @param FlowWalkHop|FlowStreamHop $hop The hop about to run; its index is the length of the pass's log.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function enter(FlowWalkHop|FlowStreamHop $hop): void {
		$context = $hop->pass->context;
		$this->services->runContext?->push(
			frame: new FlowRunFrame(
				runUuid: ($context[FlowRunContext::CONTEXT_RUN] ?? null),
				nodeId: $hop->name(),
				sequence: ((int)($context[FlowRunContext::CONTEXT_BASE] ?? 0) + count($hop->pass->log))
			)
		);
	}//end enter()

	/**
	 * Ask the oversight checks whether the next hop may run, and stop the run
	 * when one refuses.
	 *
	 * Consulted BEFORE EACH HOP rather than once per run: a flow that suspends
	 * on a wait node and resumes an hour later, or one walking a long graph,
	 * would otherwise sail straight past a kill switch thrown mid-run — which
	 * is the case the switch exists for.
	 *
	 * NO registry CONSENTS, exactly as an empty registry does. The two are the
	 * same statement — nothing objects — and treating the absent one as a
	 * refusal would make the engine unrunnable wherever it is constructed
	 * without a container, which includes every unit test of the walk itself.
	 *
	 * The fail-closed property that actually matters lives one level down, in
	 * `FlowOversightRegistry::firstRefusal()`: a check that THROWS is a veto,
	 * never consent. That is the case where something was supposed to have an
	 * opinion and could not form one. "Nobody registered an opinion" is not
	 * that case.
	 *
	 * Nothing switches this off: not a flow, not the run's context, not an
	 * instance setting. It is what stops a running flow when the kill switch is
	 * thrown, so an exemption would be a way past it.
	 *
	 * A refusal is raised as a FlowStop, so a veto ends the run the way an
	 * author's Stop step does, with the refusing check's id on it.
	 *
	 * @param FlowWalkHop|FlowStreamHop $hop The hop about to run.
	 *
	 * @return void
	 *
	 * @throws FlowStop When a check refuses the hop.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-oversight/spec.md
	 */
	public function allow(FlowWalkHop|FlowStreamHop $hop): void {
		$refusal = $this->refusal(hop: $hop);
		if ($refusal === null) {
			return;
		}

		// Both keys are guaranteed by firstRefusal()'s return type.
		throw new FlowStop(
			reason: $refusal['reason'],
			checkId: $refusal['checkId']
		);
	}//end allow()

	/**
	 * The first oversight check that refuses the hop, or null when none does or there is no oversight.
	 *
	 * @param FlowWalkHop|FlowStreamHop $hop The hop about to run.
	 *
	 * @return array{reason: string, checkId: string}|null
	 */
	private function refusal(FlowWalkHop|FlowStreamHop $hop): ?array {
		if ($this->oversight === null) {
			return null;
		}

		return $this->oversight->firstRefusal(
			context: array_merge(
				$hop->pass->context,
				['transition' => $hop->name(), 'nodeType' => $hop->stepType()]
			)
		);
	}//end refusal()
}//end class
