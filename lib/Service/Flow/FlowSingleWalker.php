<?php

/**
 * The single in-memory walk of a flow run: fire enabled transitions until none remains.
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

use OCA\OpenRegister\Db\FlowRun;
use Throwable;

/**
 * The single in-memory walk of a flow run, the walk every unit test and the flow tester use.
 *
 * Moved out of FlowEngine so the engine only sets a run up and hands it to this walk or to
 * FlowStreamPassWalker. A step runs through the same FlowHopDispatch on both walks.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class FlowSingleWalker {

	/**
	 * Constructor.
	 *
	 * @param FlowWalkParts $parts The services, routing, guards, transition choice and step dispatch the walks share.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function __construct(
		private readonly FlowWalkParts $parts,
	) {
	}//end __construct()

	/**
	 * Walk a single in-memory stream: fire enabled transitions until none
	 * remains or a hop ends the run.
	 *
	 * @param FlowWalkPass $pass The pass.
	 *
	 * @return array The run result.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	public function walkSingle(FlowWalkPass $pass): array {
		while (true) {
			$hop = $this->nextSingleHop(pass: $pass);
			if (is_array($hop) === true) {
				return $hop;
			}

			$result = $this->runSingleHop(hop: $hop);
			if ($result !== null) {
				return $result;
			}
		}
	}//end walkSingle()

	/**
	 * Pick the next transition to fire, or end the run.
	 *
	 * With no enabled transition the run reached a final marking, or a join
	 * waits on a branch that never arrives: both complete the run. Where
	 * several are enabled the first whose edge condition holds wins, and an
	 * edge with no condition only wins when no conditioned sibling matches.
	 * When none can fire (a Switch with no matching case and no default) the
	 * run completes rather than spinning until the ceiling.
	 *
	 * @param FlowWalkPass $pass The pass.
	 *
	 * @return FlowWalkHop|array The hop to fire, or the run result.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	private function nextSingleHop(FlowWalkPass $pass): FlowWalkHop|array {
		$enabled = $pass->workflow->getEnabledTransitions(subject: $pass->subject);
		if (empty($enabled) === true) {
			return $pass->result(status: FlowEngine::STATUS_COMPLETED);
		}

		$pass->fired++;
		if ($this->parts->guards->walkLimit(pass: $pass)->exceededBy(executions: $pass->fired) === true) {
			return $pass->result(status: FlowEngine::STATUS_FAILED) + ['error' => $this->parts->guards->ceilingReached(pass: $pass)];
		}

		$transition = $this->parts->choice->selectTransition(enabled: $enabled, pass: $pass);
		if ($transition === null) {
			return $pass->result(status: FlowEngine::STATUS_COMPLETED);
		}

		return $this->singleHop(pass: $pass, transition: $transition);
	}//end nextSingleHop()

	/**
	 * The hop of a chosen transition; a join reads every branch's items, in the froms' declared order.
	 *
	 * @param FlowWalkPass $pass       The pass.
	 * @param object       $transition The chosen transition.
	 *
	 * @return FlowWalkHop The hop to fire.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	private function singleHop(FlowWalkPass $pass, object $transition): FlowWalkHop {
		$plan = $this->parts->routing->plan(transition: $transition, pass: $pass);
		$pass->items = $plan->itemsIn;

		return new FlowWalkHop(pass: $pass, plan: $plan);
	}//end singleHop()

	/**
	 * Fire one hop of the single-stream walk.
	 *
	 * A pinned step's stored output is used verbatim and the step is not
	 * dispatched, so it can neither stop, suspend nor fail. Otherwise the hop
	 * is attributed to this run and node, oversight may veto it as a stop, and
	 * the step is dispatched. The attribution frame is popped in `finally`
	 * because every other exit from the hop is a return: a frame left standing
	 * would file a later run's writes under this one.
	 *
	 * @param FlowWalkHop $hop The hop.
	 *
	 * @return array|null The run result when the hop ends the run, null to walk on.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	private function runSingleHop(FlowWalkHop $hop): array|null {
		if ($this->usePinned(hop: $hop) === false) {
			$outcome = $this->dispatchSingleHop(hop: $hop);
			if ($outcome !== null) {
				return $outcome;
			}
		}

		$this->advanceSingle(hop: $hop);
		return null;
	}//end runSingleHop()

	/**
	 * Take a pinned step's stored output as the hop's items, when the step is pinned.
	 *
	 * @param FlowWalkHop $hop The hop.
	 *
	 * @return bool True when the step was pinned and its output used; it is then not dispatched.
	 */
	private function usePinned(FlowWalkHop $hop): bool {
		$pinned = $this->parts->services->placement->pinnedItems(pass: $hop->pass, transitionName: $hop->name());
		if ($pinned === null) {
			return false;
		}

		$hop->pass->items = $pinned;
		$hop->pass->log[] = $hop->pinnedEntry();
		return true;
	}//end usePinned()

	/**
	 * Attribute, check oversight for and dispatch one unpinned hop.
	 *
	 * @param FlowWalkHop $hop The hop.
	 *
	 * @return array|null The run result when the hop ends the run, null when the walk advances.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	private function dispatchSingleHop(FlowWalkHop $hop): array|null {
		$this->parts->steps->enterHop(hop: $hop);

		try {
			$hop->pass->log[] = $this->parts->steps->dispatchStep(hop: $hop);
		} catch (FlowStop $stop) {
			return $hop->stopped(stop: $stop);
		} catch (FlowSuspension $suspension) {
			return $hop->suspended(suspension: $suspension);
		} catch (Throwable $e) {
			return $this->failedSingleHop(hop: $hop, error: $e);
		} finally {
			$this->parts->steps->leaveHop();
		}//end try

		return null;
	}//end dispatchSingleHop()

	/**
	 * A failed step on the single-stream walk: retry it later, branch its items, or apply its policy.
	 *
	 * A retry suspends the run on this transition, so the walk resumes on the
	 * same step with the same items once the delay has passed. A branch hands
	 * the failed items to the `error` output and returns null, so the caller
	 * advances the token as for a completed step.
	 *
	 * @param FlowWalkHop $hop   The failed hop.
	 * @param Throwable   $error The failure.
	 *
	 * @return array|null The run result when the hop ends or suspends the run, null to walk on.
	 *
	 * @spec openspec/changes/flow-error-branch-and-step-retry/specs/flow-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject. FlowStepFailure
	 * is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function failedSingleHop(FlowWalkHop $hop, Throwable $error): array|null {
		$pass = $hop->pass;
		$failure = FlowStepFailure::of(hop: $hop, failed: ['error' => $error, 'state' => FlowHopAttempts::attemptState(hop: $hop)]);
		$pass->log[] = $failure->entry;
		if ($failure->outcome === FlowStepFailure::RETRYING && $failure->suspension !== null) {
			return $hop->suspended(suspension: $failure->suspension);
		}

		if ($failure->outcome === FlowStepFailure::BRANCHED) {
			$this->parts->guards->logStepFailure(hop: $hop, error: $error);
			$pass->items = FlowItems::normalise(value: $failure->items);
			return null;
		}

		return $this->outcomeForFailedStep(hop: $hop, error: $error);
	}//end failedSingleHop()

	/**
	 * Move the token and the items past a fired hop.
	 *
	 * Exit-id tags resolve to their places first, so the exit choice and the
	 * per-place delivery read the same name. The marking advances even after a
	 * failed `continue` step, and the tokens Symfony deposited on exits the
	 * choice did not take are withdrawn.
	 *
	 * @param FlowWalkHop $hop The fired hop.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	private function advanceSingle(FlowWalkHop $hop): void {
		$advance = $this->parts->routing->advance(hop: $hop);
		$hop->pass->items = $advance->items;
		$hop->pass->placeItems = $advance->placeItems;
	}//end advanceSingle()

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
	private function outcomeForFailedStep(FlowWalkHop $hop, Throwable $error): ?array {
		$policy = $this->parts->guards->logStepFailure(hop: $hop, error: $error);

		if ($policy === FlowEngine::ON_ERROR_CONTINUE) {
			return null;
		}

		$status = FlowEngine::STATUS_FAILED;
		if ($policy === FlowEngine::ON_ERROR_DEAD_LETTER) {
			$status = FlowEngine::STATUS_DEAD_LETTER;
		}

		return $hop->pass->result(status: $status) + ['error' => $error->getMessage()];
	}//end outcomeForFailedStep()
}//end class
