<?php

/**
 * OpenRegister FlowEngine — Failed step log and outcome
 *
 * Logs a failed step with its onError policy and turns that policy into the
 * single-stream walk's outcome, for {@see FlowEngine}.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Logs a failed step and reads its onError policy.
 *
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */
class FlowStepFailureLog {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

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
	public function policy(FlowWalkHop|FlowStreamHop $hop, Throwable $error): string {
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
	}//end policy()

	/**
	 * Decide what a failed step does, per its `onError` policy.
	 *
	 * Returns the terminal run result when the policy ends the run
	 * (`dead_letter`, or `stop` — the default, which also catches an unknown
	 * policy so a typo fails safe), or null when the policy is `continue` and
	 * the walk should go on. The failure is logged either way.
	 *
	 * 🔴 THE POLICY SAYS WHETHER TO END THE RUN; IT DOES NOT SAY THE RUN ENDED
	 * WELL. `onError: stop` used to return `stopped` with no `error`, which is
	 * byte-for-byte what a deliberate Stop node returns — so a run killed by a
	 * broken step and a run an author ended on purpose were the same row. The
	 * only trace of the difference was the last entry of the JSON `log`, which
	 * no query reaches: `SELECT ... WHERE status = 'stopped'` cannot tell a
	 * healthy guard branch from a wreck. Measured on dossiq's shipped `Case
	 * behandeling` flow, where nine runs died on `status_not_found_on_case_type`
	 * and every one of them read as a clean end.
	 *
	 * So a step failure ends the run as `failed`, with the step's message on the
	 * `error` column. Both were already in the vocabulary and used elsewhere
	 * ({@see FlowRun::STATUS_FAILED}, ranked most-severe in
	 * {@see FlowRunCommit::SEVERITY}); this path simply was not reaching for
	 * them. `stopped` goes back to meaning what {@see SubFlowNode::itemsFrom()}
	 * already documents it to mean — a deliberate, successful end — which also
	 * stops a sub-flow whose step failed from handing its stale items to its
	 * parent as though it had finished.
	 *
	 * @param FlowWalkHop $hop   The failed hop; its pass already logs the failure.
	 * @param Throwable   $error The failure.
	 *
	 * @return array|null The terminal result, or null to continue the walk.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	public function outcome(FlowWalkHop $hop, Throwable $error): ?array {
		$policy = $this->policy(hop: $hop, error: $error);

		if ($policy === FlowEngine::ON_ERROR_CONTINUE) {
			return null;
		}

		$status = FlowEngine::STATUS_FAILED;
		if ($policy === FlowEngine::ON_ERROR_DEAD_LETTER) {
			$status = FlowEngine::STATUS_DEAD_LETTER;
		}

		return $hop->pass->result(status: $status) + ['error' => $error->getMessage()];
	}//end outcome()
}//end class
