<?php

/**
 * The checks a flow hop runs around a step: oversight, failure log, transition ceiling.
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
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The checks a flow hop runs around a step: oversight, failure log, transition ceiling.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class FlowHopGuards {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface           $logger    Logger.
	 * @param FlowOversightRegistry|null $oversight Checks that may refuse a step.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?FlowOversightRegistry $oversight=null,
	) {
	}//end __construct()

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
	public function assertOversightAllows(FlowWalkHop|FlowStreamHop $hop): void {
		$refusal = $this->oversightRefusal(hop: $hop);
		if ($refusal === null) {
			return;
		}

		// Both keys are guaranteed by firstRefusal()'s return type.
		throw new FlowStop(
			reason: $refusal['reason'],
			checkId: $refusal['checkId']
		);
	}//end assertOversightAllows()

	/**
	 * The first oversight check that refuses the hop, or null when none does or there is no oversight.
	 *
	 * @param FlowWalkHop|FlowStreamHop $hop The hop about to run.
	 *
	 * @return array{reason: string, checkId: string}|null
	 */
	private function oversightRefusal(FlowWalkHop|FlowStreamHop $hop): ?array {
		if ($this->oversight === null) {
			return null;
		}

		return $this->oversight->firstRefusal(
			context: array_merge(
				$hop->pass->context,
				['transition' => $hop->name(), 'nodeType' => $hop->stepType()]
			)
		);
	}//end oversightRefusal()

	/**
	 * Log a failed step with its onError policy, and return that policy.
	 *
	 * @param FlowWalkHop|FlowStreamHop $hop   The failed hop.
	 * @param Throwable                 $error The failure.
	 *
	 * @return string The step's onError policy through {@see FlowErrorPolicy::for()}; `stop` when it declares none or an unknown one.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowErrorPolicy is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function logStepFailure(FlowWalkHop|FlowStreamHop $hop, Throwable $error): string {
		// One reading of the policy for both walks and the worker; an unknown
		// policy reads as `stop`, while the log still shows what was written.
		$policy = FlowErrorPolicy::for(step: $hop->step);
		$this->logger->warning(
			message: '[FlowEngine] Flow step failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'flow' => ($hop->pass->flow['id'] ?? null),
				'transition' => $hop->name(),
				'policy' => FlowErrorPolicy::declared(step: $hop->step),
				'error' => $error->getMessage(),
			]
		);

		return $policy;
	}//end logStepFailure()

	/**
	 * The walk limit of the pass's run: the flow's own `limits.maxNodes`, or else the engine's transition ceiling.
	 *
	 * @param FlowWalkPass|FlowStreamPass $pass The pass.
	 *
	 * @return FlowWalkLimit The limit.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function walkLimit(FlowWalkPass|FlowStreamPass $pass): FlowWalkLimit {
		return new FlowWalkLimit(flow: $pass->flow, engineCeiling: FlowEngine::MAX_TRANSITIONS);
	}//end walkLimit()

	/**
	 * Report that a run reached its walk limit: the flow's own `limits.maxNodes`,
	 * or else the engine's transition ceiling.
	 *
	 * @param FlowWalkPass|FlowStreamPass $pass The pass.
	 *
	 * @return string The run's error.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	public function ceilingReached(FlowWalkPass|FlowStreamPass $pass): string {
		$limit = $this->walkLimit(pass: $pass);
		$this->logger->warning(
			message: '[FlowEngine] Flow exceeded the transition ceiling; aborting',
			context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => ($pass->flow['id'] ?? null), 'ceiling' => $limit->ceiling]
		);

		return $limit->error();
	}//end ceilingReached()
}//end class
