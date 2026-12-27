<?php

/**
 * The OpenRegister flow engine.
 *
 * OpenRegister is the only home for a flow engine in this fleet (ADR-022,
 * ADR-065): leaf apps consume this rather than growing their own. openconnector,
 * procest and openbuild are consumers, not owners.
 *
 * The execution core is symfony/workflow — a Petri net, chosen because it is a
 * superset of both flow models this fleet already has (ADR-065). What Symfony
 * does NOT provide, and what therefore lives here, is everything that makes a
 * run real: persistence of the marking, a run lifecycle, an append-only trace,
 * and a per-step error policy. Those are ported from openconnector's
 * FlowRunnerService, which had them right.
 *
 * This class is deliberately ignorant of what a step *does*. Side effects are
 * dispatched through a FlowStepDispatcher supplied by the caller, so the engine
 * can be unit-tested without a Nextcloud container and so a consuming app can
 * contribute its own step types without touching the engine.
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

use InvalidArgumentException;
use OCA\OpenRegister\Db\FlowRun;
use Psr\Log\LoggerInterface;
use Symfony\Component\Workflow\Workflow;
use Throwable;

/**
 * Runs a stored flow document to completion, or until it can go no further.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength) Two walks live here on purpose: the single
 * in-memory stream every unit test and the flow tester use, and the persisted stream walk a
 * worker pass uses. Sharing the hop body between them would make the first depend on the second.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One labelled branch per way a hop can end,
 * in each walk; PHPMD sums them into the class total.
 *
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */
class FlowEngine {

	/**
	 * Run states, ported from openconnector's flow_run lifecycle.
	 */
	public const STATUS_COMPLETED = 'completed';

	public const STATUS_STOPPED = 'stopped';

	public const STATUS_DEAD_LETTER = 'dead_letter';

	public const STATUS_FAILED = 'failed';

	/**
	 * The run has enabled work nobody took this pass — a claim was refused, or
	 * a join became enabled by the last commit — and the next pass drains it.
	 * Only produced by the stream walk; a single in-memory stream never
	 * contends with anyone.
	 */
	public const STATUS_QUEUED = 'queued';

	/**
	 * How many items of a step's input and output the run log keeps.
	 *
	 * Small on purpose. The log answers "what shape was this, and did it look
	 * right" — a question the first few items settle — not "give me the data",
	 * which is what the objects themselves are for. A larger window would put a
	 * synchronisation's whole payload into a record kept for months.
	 *
	 * @var integer
	 */
	public const LOG_ITEM_SAMPLE = 5;

	/**
	 * The run stopped mid-graph and will be resumed.
	 *
	 * Distinct from `stopped`, which is terminal. A suspended run keeps its
	 * marking and its items, and the marking is exactly what makes resuming
	 * cheap: the run picks up where it was instead of replaying side effects
	 * it already performed.
	 */
	public const STATUS_SUSPENDED = 'suspended';

	/**
	 * Per-step error policies, ported from openconnector's `onError`.
	 */
	public const ON_ERROR_STOP = FlowErrorPolicy::STOP;

	public const ON_ERROR_CONTINUE = FlowErrorPolicy::CONTINUE;

	public const ON_ERROR_DEAD_LETTER = FlowErrorPolicy::DEAD_LETTER;

	/**
	 * Hard ceiling on transitions fired in one run.
	 *
	 * A Petri net expresses loops, so a user-drawn cycle can run forever. This is
	 * a backstop against a graph that never settles, not a business rule: hitting
	 * it is a failure, reported as one, not a silent truncation.
	 */
	public const MAX_TRANSITIONS = 1000;

	/**
	 * Plans each hop and moves its token and items.
	 *
	 * @var FlowHopRouting
	 */
	private readonly FlowHopRouting $routing;

	/**
	 * The oversight check, the failure log and the transition ceiling of a hop.
	 *
	 * @var FlowHopGuards
	 */
	private readonly FlowHopGuards $guards;

	/**
	 * Picks which enabled transition fires next.
	 *
	 * @var FlowTransitionChoice
	 */
	private readonly FlowTransitionChoice $choice;

	/**
	 * Frames, checks and dispatches a hop's step.
	 *
	 * @var FlowHopDispatch
	 */
	private readonly FlowHopDispatch $steps;

	/**
	 * The stream walk a worker pass uses.
	 *
	 * @var FlowStreamPassWalker
	 */
	private readonly FlowStreamPassWalker $streamWalk;




	/**
	 * Constructor.
	 *
	 * $services comes after $oversight, and is defaulted: unit tests construct
	 * the engine positionally and one passes the oversight registry third.
	 *
	 * @param FlowDefinitionBuilder $builder The document -> Petri-net translator.
	 * @param LoggerInterface $logger The logger.
	 * @param FlowOversightRegistry|null $oversight The pre-hop gate. Nullable so the
	 *                                              engine stays unit-testable without a
	 *                                              container; absent, nothing objects,
	 *                                              exactly as an empty registry does.
	 * @param FlowEngineServices $services The router, the item placement, the
	 *                                     optional attribution stack and the
	 *                                     optional mootness hook.
	 */
	public function __construct(
		private readonly FlowDefinitionBuilder $builder,
		private readonly LoggerInterface $logger,
		private readonly ?FlowOversightRegistry $oversight = null,
		private readonly FlowEngineServices $services=new FlowEngineServices(),
	) {
		$this->routing = new FlowHopRouting(services: $services);
		$this->guards  = new FlowHopGuards(logger: $logger, oversight: $oversight);
		$this->choice  = new FlowTransitionChoice(services: $services);
		$this->steps   = new FlowHopDispatch(services: $services, guards: $this->guards);
		$this->streamWalk = new FlowStreamPassWalker(
			services: $services,
			routing: $this->routing,
			guards: $this->guards,
			choice: $this->choice,
			steps: $this->steps
		);
	}//end __construct()

	/**
	 * Run a flow document.
	 *
	 * Fires enabled transitions until none remain. Where several are enabled at
	 * once the first is taken, so ordering is the author's (declaration order),
	 * not ours — a genuinely concurrent net is expressed as a split, not as a
	 * race between edges.
	 *
	 * The data channel is an item LIST ({@see FlowItems}), threaded from step to
	 * step. `$subject` is not that data: it carries the Petri-net marking and
	 * names what the run is about. A run with no explicit seed starts from one
	 * item built out of the subject, so a flow that never fans out behaves
	 * exactly like the single-object model this replaces.
	 *
	 * `$startAt` runs the flow from a chosen node instead of its start — n8n's
	 * "run from here". The seed items land on that node, and the steps before it
	 * do not run; an author pins their output ({@see FlowItemPlacement::pinnedItems()}) and
	 * re-runs only the part being worked on. It is the initial place overridden,
	 * so a resume — whose marking is already mid-graph and comes from the store —
	 * is unaffected.
	 *
	 * The flow, the marking store, the subject, the dispatcher, the run-level
	 * context and the per-run stream collaborator travel together in
	 * `$start` ({@see FlowRunStart}); a null stream collaborator walks a single
	 * in-memory stream exactly as before — a flow with one stream IS the run.
	 *
	 * @param FlowRunStart       $start  The flow, its collaborators, the context and the streams.
	 * @param FlowRunOrigin|null $origin Seed items (default: one item from the subject) and the node to start
	 *                                   from (default: the flow's own start).
	 *
	 * @return array The run result: `{status, log: [], context: [], items: []}`.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function run(FlowRunStart $start, ?FlowRunOrigin $origin=null): array {
		$begun = $start->startingAt(node: $origin?->startAt);
		$begun->items = ($origin->items ?? FlowItems::fromSubject(subject: $start->subject));

		return $this->startRun(start: $begun);
	}//end run()

	/**
	 * Build the workflow of a run and walk it.
	 *
	 * @param FlowRunStart $start What the run starts from.
	 *
	 * @return array The run result.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	private function startRun(FlowRunStart $start): array {
		try {
			$definition = $this->builder->build(flow: $start->flow);
		} catch (InvalidArgumentException $e) {
			return $this->refuseMalformedFlow(start: $start, error: $e);
		}

		$workflow = new Workflow(definition: $definition, markingStore: $start->store, name: (string)($start->flow['id'] ?? 'flow'));
		$start->placeItems = $this->services->placement->seedRun(start: $start, workflow: $workflow);

		if ($start->streams !== null) {
			return $this->streamWalk->walkStreams(pass: $start->streamPass(workflow: $workflow, streams: $start->streams));
		}

		return $this->walkSingle(pass: $start->walkPass(workflow: $workflow));
	}//end startRun()

	/**
	 * A malformed document is the author's error and must be visible.
	 *
	 * Unlike x-openregister-flows, this engine does not swallow.
	 *
	 * @param FlowRunStart             $start What the run starts from.
	 * @param InvalidArgumentException $error What the builder refused.
	 *
	 * @return array The failed run result.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	private function refuseMalformedFlow(FlowRunStart $start, InvalidArgumentException $error): array {
		$this->logger->warning(
			message: '[FlowEngine] Refusing to run a malformed flow',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error->getMessage()]
		);

		return $start->refused(error: $error->getMessage());
	}//end refuseMalformedFlow()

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
	private function walkSingle(FlowWalkPass $pass): array {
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
			return $pass->result(status: self::STATUS_COMPLETED);
		}

		$pass->fired++;
		if ($pass->fired > self::MAX_TRANSITIONS) {
			return $pass->result(status: self::STATUS_FAILED) + ['error' => $this->guards->ceilingReached(pass: $pass)];
		}

		$transition = $this->choice->selectTransition(enabled: $enabled, pass: $pass);
		if ($transition === null) {
			return $pass->result(status: self::STATUS_COMPLETED);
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
		$plan = $this->routing->plan(transition: $transition, pass: $pass);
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
		$pinned = $this->services->placement->pinnedItems(pass: $hop->pass, transitionName: $hop->name());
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
		$this->steps->enterHop(hop: $hop);

		try {
			$hop->pass->log[] = $this->steps->dispatchStep(hop: $hop);
		} catch (FlowStop $stop) {
			return $hop->stopped(stop: $stop);
		} catch (FlowSuspension $suspension) {
			return $hop->suspended(suspension: $suspension);
		} catch (Throwable $e) {
			return $this->failedSingleHop(hop: $hop, error: $e);
		} finally {
			$this->steps->leaveHop();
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
		$failure = FlowStepFailure::of(hop: $hop, error: $error, state: FlowHopAttempts::attemptState(hop: $hop));
		$pass->log[] = $failure->entry;
		if ($failure->outcome === FlowStepFailure::RETRYING && $failure->suspension !== null) {
			return $hop->suspended(suspension: $failure->suspension);
		}

		if ($failure->outcome === FlowStepFailure::BRANCHED) {
			$this->guards->logStepFailure(hop: $hop, error: $error);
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
		$advance = $this->routing->advance(hop: $hop);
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
		$policy = $this->guards->logStepFailure(hop: $hop, error: $error);

		if ($policy === self::ON_ERROR_CONTINUE) {
			return null;
		}

		$status = self::STATUS_FAILED;
		if ($policy === self::ON_ERROR_DEAD_LETTER) {
			$status = self::STATUS_DEAD_LETTER;
		}

		return $hop->pass->result(status: $status) + ['error' => $error->getMessage()];
	}//end outcomeForFailedStep()

}//end class
