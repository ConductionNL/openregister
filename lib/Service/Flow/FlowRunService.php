<?php

/**
 * Starts, persists and resumes flow runs.
 *
 * `FlowEngine` walks a graph in memory and knows nothing about storage. This
 * service is the half that makes a run durable: it creates the row, hands the
 * engine a marking store backed by that row, writes back what the walk
 * produced, and — when a step asked to wait — leaves the run resumable instead
 * of finished.
 *
 * Keeping the two apart is deliberate. The engine stays unit-testable without
 * a database, and the decision "when does a run get written" lives in exactly
 * one place rather than being sprinkled through the walk.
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

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunStep;
use OCA\OpenRegister\Exception\FlowRunExpired;
use OCA\OpenRegister\Service\Delegation\DelegationRefused;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The durable half of flow execution.
 *
 * @spec openspec/specs/flow-engine/spec.md
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength) The run lifecycle — queue, execute, resume,
 * signal, persist — plus the stream walk's wiring and the in-request advance; each is one
 * entry into the same engine and belongs beside the others.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) 50 against 50, and the
 * one branch is the version-pin refusal in advanceBranch(): the same rule
 * execute() enforces, applied to the completion path so a week-old task
 * continues the graph its run was pinned to.
 * @SuppressWarnings(PHPMD.TooManyMethods) 28 against 25, from or-flow-run-node's
 * executeNode() and its four small private helpers (stepById, failMissingNode,
 * completeNodeRun, failSuspendedNode, failThrownNode). Each was split OUT of
 * executeNode() specifically to bring ITS OWN complexity and length back under
 * threshold — collapsing them again would trade one flagged metric for
 * another on the very method this split was made to fix, and folding them
 * into unrelated existing methods would hide one code path inside another
 * that has nothing to do with it.
 */
class FlowRunService implements FlowRunServiceInterface {
	/**
	 * Minutes a running run must go untouched before cancel treats its process as gone;
	 * the worker's stale reaper reads the same setting.
	 */
	private const DEFAULT_STALE_MINUTES = 15;

	/**
	 * The notification a flow's owner gets when its schedule is switched off;
	 * equal to FlowSubjectRenderer::SUBJECT_SCHEDULE_DISABLED (pinned by a test).
	 *
	 * @var string
	 */
	public const SUBJECT_SCHEDULE_DISABLED = FlowUnattributedRecorder::SUBJECT_SCHEDULE_DISABLED;

	/**
	 * The acting-identity scope handed to every dispatcher this service builds.
	 *
	 * Resolved lazily from the container and cached — see {@see identityScope()}.
	 *
	 * @var FlowRunAsScope|null
	 */
	private ?FlowRunAsScope $runAsScope = null;

	/**
	 * Whether the lazy resolution above has been attempted.
	 *
	 * A separate flag because null is ALSO a valid outcome: a harness container
	 * that cannot build the scope answers null once rather than being asked on
	 * every step.
	 *
	 * @var boolean
	 */
	private bool $runAsScopeResolved = false;

	/**
	 * Constructor.
	 *
	 * @param FlowRunStores       $stores    The run rows, flow state, step history and stream persistence.
	 *                                       A test-built service leaves the optional ones null; history is
	 *                                       then simply not recorded and the run walks one in-memory stream.
	 * @param FlowRunWalkServices $walk      The engine, the step types, the runtime ceiling and the hop audit.
	 * @param LoggerInterface     $logger    The logger.
	 * @param ContainerInterface  $container Lazily resolves OrganisationService.
	 */
	public function __construct(
		private readonly FlowRunStores $stores,
		private readonly FlowRunWalkServices $walk,
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The dispatchers and the walk's start, with this service's acting-identity scope.
	 *
	 * @return FlowRunStartBuilder The builder.
	 */
	private function starts(): FlowRunStartBuilder {
		return new FlowRunStartBuilder(registry: $this->walk->registry, scope: $this->identityScope());
	}//end starts()

	/**
	 * The run's status writes.
	 *
	 * @return FlowRunRowWriter The writer.
	 */
	private function rows(): FlowRunRowWriter {
		return new FlowRunRowWriter(mapper: $this->stores->mapper);
	}//end rows()

	/**
	 * The flow's own state table, bound to the run context.
	 *
	 * Made on demand rather than injected: the binding needs nothing this
	 * service was not already given, and holds no state of its own.
	 *
	 * @return FlowStateBinding The binding.
	 */
	private function flowState(): FlowStateBinding {
		return new FlowStateBinding(stateMapper: $this->stores->stateMapper, logger: $this->logger);
	}//end flowState()

	/**
	 * The run's step history — its numbering, and its recording.
	 *
	 * Made on demand rather than injected: it holds no state beyond the
	 * collaborators this service already has.
	 *
	 * @return FlowStepHistory The history recorder.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	private function stepHistory(): FlowStepHistory {
		return new FlowStepHistory(steps: $this->stores->steps, logger: $this->logger, hopAudit: $this->walk->hopAudit);
	}//end stepHistory()

	/**
	 * The write-back of a walk's result onto its run and flow.
	 *
	 * Made on demand rather than injected: it needs nothing this service was not
	 * already given, and holds no state of its own.
	 *
	 * @return FlowRunResultWriter The writer.
	 */
	private function resultWriter(): FlowRunResultWriter {
		return new FlowRunResultWriter(stores: $this->stores, history: $this->stepHistory(), logger: $this->logger, container: $this->container);
	}//end resultWriter()

	/**
	 * Which published step a direct-invoke run names, and the caller's config it accepts.
	 *
	 * @return FlowNodeCallerConfig The lookup.
	 */
	private function callerConfig(): FlowNodeCallerConfig {
		return new FlowNodeCallerConfig(registry: $this->walk->registry, logger: $this->logger);
	}//end callerConfig()

	/**
	 * Builds each pass's run guard, with the flow's runtime ceiling.
	 *
	 * @return FlowRunGuardFactory The factory.
	 */
	private function guards(): FlowRunGuardFactory {
		return new FlowRunGuardFactory(mapper: $this->stores->mapper, logger: $this->logger, appConfig: $this->walk->appConfig);
	}//end guards()

	/**
	 * Builds the context a node is dispatched with.
	 *
	 * @return FlowNodeContext The builder.
	 */
	private function nodeContext(): FlowNodeContext {
		return new FlowNodeContext(history: $this->stepHistory(), state: $this->flowState());
	}//end nodeContext()

	/**
	 * The stream walk for this pass, or null when the service was built without stream persistence.
	 *
	 * @param FlowRunPass            $pass    The pass.
	 * @param FlowStreamAdvance|null $advance The branch advance, when this pass advances one stream.
	 *
	 * @return FlowStreamWalk|null The walk.
	 */
	private function streamWalkFor(FlowRunPass $pass, ?FlowStreamAdvance $advance): ?FlowStreamWalk {
		return (new FlowStreamWalkFactory(streams: $this->stores->streams))->walkFor(pass: $pass, advance: $advance);
	}//end streamWalkFor()

	/**
	 * Release the claims a failed walk still holds, so a pass that died inside
	 * the engine does not leave its branches locked until the reaper's cutoff.
	 * Best-effort: the run is being failed anyway, and the reaper remains the
	 * backstop for a release that itself fails.
	 *
	 * @param FlowStreamWalk|null $walk The walk, when there was one.
	 *
	 * @return void
	 */
	private function releaseWalk(?FlowStreamWalk $walk): void {
		if ($walk === null) {
			return;
		}

		try {
			$walk->finalize(enabled: false, forcedTerminal: FlowRun::STATUS_FAILED);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowRunService] Could not release a failed walk\'s claims; the reaper will',
				context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $walk->run()->getUuid(), 'error' => $e->getMessage()]
			);
		}
	}//end releaseWalk()

	/**
	 * Advance ONE stream of a run in the calling request, within a budget.
	 *
	 * ADR-098 D9's advance budget follows the token: completing a task on one
	 * branch may advance THAT branch — taking claims exactly as a worker does,
	 * bounded by the ceiling, per-firing oversight and the runtime budget —
	 * while its siblings are untouched. A sibling's claim ends the advance
	 * and returns the run as it stands; the queue does the rest.
	 *
	 * `$budget` is `0` (nothing; the run is left queued), a count, or `"all"`
	 * (bounded by the same three things a worker is).
	 *
	 * @param FlowRunPass       $pass    The run, already resolved and pinned, its flow document and subject.
	 * @param FlowStreamAdvance $advance The completing branch and its budget.
	 *
	 * @return FlowRun The run as it stands after the advance.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-completions-advance-budget-must-apply-to-the-completing-branch
	 */
	#[\Override]
	public function advanceBranch(FlowRunPass $pass, FlowStreamAdvance $advance): FlowRun {
		if ($advance->firings() === 0) {
			return $this->rows()->requeue(run: $pass->run);
		}

		// 🔴 THE RUN'S PIN OUTRANKS THE CALLER'S DOCUMENT, here as in execute():
		// a completion that lands a week after the run started must continue
		// the graph the run was pinned to, not the one its author has since
		// edited. An unpinned (draft test) run passes its document through.
		$pinned = $this->pinned(pass: $pass);
		if ($pinned === null) {
			return $this->rows()->failUnresolvableVersion(run: $pass->run);
		}

		// Resume-after-human-answer must see the subject as it stands: the
		// answer the task asked for landed on the OBJECT, and the stored items
		// still hold the trigger-time snapshot of it.
		(new FlowRunSubjectRefresh())->refresh(run: $pass->run, subject: $pass->subject);

		return $this->advancePinnedBranch(pinned: $pinned, advance: $advance);
	}//end advanceBranch()

	/**
	 * Walk the completing branch of a pinned run, or leave the whole run queued when
	 * there is no stream layer to scope the walk to.
	 *
	 * @param FlowRunPass       $pinned  The run and the graph it is pinned to.
	 * @param FlowStreamAdvance $advance The completing branch and its budget.
	 *
	 * @return FlowRun The advanced or requeued run.
	 */
	private function advancePinnedBranch(FlowRunPass $pinned, FlowStreamAdvance $advance): FlowRun {
		$walk = $this->streamWalkFor(pass: $pinned, advance: $advance);
		if ($walk === null) {
			// Without the stream layer there is no branch to scope to; the
			// queue advances the whole run on its next pass.
			return $this->rows()->requeue(run: $pinned->run);
		}

		return $this->advanceWalk(pinned: $pinned, walk: $walk);
	}//end advancePinnedBranch()

	/**
	 * Walk the completing branch of a running run from its stored items and persist the result.
	 *
	 * @param FlowRunPass    $pinned The run, its pinned flow document and subject.
	 * @param FlowStreamWalk $walk   The stream walk scoped to the completing branch.
	 *
	 * @return FlowRun The run as it stands after the advance.
	 */
	private function advanceWalk(FlowRunPass $pinned, FlowStreamWalk $walk): FlowRun {
		$run = $pinned->run;
		$this->rows()->setRunning(run: $run);

		$start = $this->contextualStart(pass: $pinned, resuming: true);
		$result = $this->walk->engine->run(
			start: $start->withStreams(streams: $walk),
			origin: new FlowRunOrigin(items: ($run->getItems() ?? []))
		);

		return $this->resultWriter()->persist(run: $run, result: $result);
	}//end advanceWalk()

	/**
	 * The engine's starting point for a pass with the run's node context attached.
	 *
	 * @param FlowRunPass $pass     The run, its pinned flow document and subject.
	 * @param bool        $resuming Whether the run resumes rather than starts.
	 *
	 * @return FlowRunStart The start, before its streams are attached.
	 */
	private function contextualStart(FlowRunPass $pass, bool $resuming): FlowRunStart {
		$guard = $this->guards()->guardFor(run: $pass->run, flow: $pass->flow);
		$context = $this->nodeContext()->forNode(run: $pass->run, guard: $guard);
		$context['resuming'] = $resuming;

		return $this->starts()->startFor(pass: $pass, guard: $guard)->withContext(context: $context);
	}//end contextualStart()

	/**
	 * The pass over the graph the run is pinned to, or null when that version cannot be resolved.
	 *
	 * An unpinned (draft test) run passes the caller's document through.
	 *
	 * @param FlowRunPass $pass The run and the caller's (live) flow document.
	 *
	 * @return FlowRunPass|null The pinned pass.
	 */
	private function pinned(FlowRunPass $pass): ?FlowRunPass {
		$flow = (new FlowPublishedGraph($this->container))->overlayOnto(run: $pass->run, live: $pass->flow);
		if ($flow === null) {
			return null;
		}

		return $pass->withFlow(flow: $flow);
	}//end pinned()

	/**
	 * The acting-identity scope for the dispatchers this service builds.
	 *
	 * Resolved from the container rather than the constructor so adding it
	 * breaks no existing construction site, and LAZILY because most of what
	 * this service does (queueing, listing, signalling) never dispatches a
	 * node. A container that cannot build one — the unit harness — answers
	 * null, and the dispatcher then runs nodes bare, which is the harness's
	 * existing contract; every production container can build it.
	 *
	 * @return FlowRunAsScope|null The scope, or null when the container cannot build one.
	 *
	 * @spec openspec/specs/flow-engine-consumer-seams/spec.md#requirement-a-contributed-node-executes-under-the-runs-acting-identity
	 */
	private function identityScope(): ?FlowRunAsScope {
		if ($this->runAsScopeResolved === true) {
			return $this->runAsScope;
		}

		$this->runAsScopeResolved = true;

		try {
			$scope = $this->container->get(FlowRunAsScope::class);
			if ($scope instanceof FlowRunAsScope === true) {
				$this->runAsScope = $scope;
			}
		} catch (Throwable $e) {
			$this->runAsScope = null;
		}

		return $this->runAsScope;
	}//end identityScope()

	/**
	 * Queue a run without executing it.
	 *
	 * This is what a trigger calls. A Nextcloud Flow rule, an object event or a
	 * file write runs inside the dispatch of the thing that caused it, and an
	 * arbitrary graph must not sit on that critical path — so the trigger only
	 * records the intent and returns.
	 *
	 * @param string              $flowId  The flow to run.
	 * @param FlowRunQueueOptions $options The subject, the trigger, run-level metadata and the user who caused it.
	 *
	 * @return FlowRun The queued run.
	 *
	 * @throws FlowLifecycleRefused When the flow has no sound published version (trigger other than `test`).
	 * @throws FlowDeadEnd          When a node has no outgoing edge and does not end the flow.
	 * @throws FlowUnattributed     When nothing names the identity the run would execute as.
	 * @throws DelegationRefused    When the trigger asserts a delegation that is no longer live.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 * @spec openspec/specs/delegated-identity/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `FlowCredentialIdentity::resolve()` is a named constructor.
	 */
	#[\Override]
	public function queueRun(string $flowId, FlowRunQueueOptions $options): FlowRun {
		$queuer = new FlowRunQueuer(runs: $this->stores->mapper, container: $this->container, logger: $this->logger);

		return $queuer->queue(flowId: $flowId, options: $options);
	}//end queueRun()

	/**
	 * Whether a flow already has a run that has not finished.
	 *
	 * Exposed for the SCHEDULER, which must not start tick N+1 of a flow while
	 * tick N is still going: a scheduled flow can outlive its own interval, and
	 * two concurrent runs of one flow race on whatever that flow is
	 * bookkeeping. See FlowRunMapper::hasActiveRun() for why "not finished"
	 * includes `suspended` and `queued`, not just `running`.
	 *
	 * @param string $flowId The flow's uuid.
	 *
	 * @return boolean True when a non-terminal run exists for this flow.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function hasActiveRun(string $flowId): bool {
		return $this->stores->mapper->hasActiveRun(flowId: $flowId);
	}//end hasActiveRun()

	/**
	 * Cancel a queued or suspended run, or a running run whose process is gone.
	 *
	 * Gone means untouched for the instance's `flow_run_stale_minutes` (15 by default).
	 *
	 * @param FlowRun $run         The run.
	 * @param string  $cancelledBy Who cancels it.
	 *
	 * @return FlowRun|null The stopped run, or null when it is still running or finished.
	 *
	 * @spec openspec/changes/flow-run-list-and-gone-runs/specs/flow-stale-runs/spec.md
	 */
	#[\Override]
	public function cancel(FlowRun $run, string $cancelledBy): ?FlowRun {
		$goneMinutes = self::DEFAULT_STALE_MINUTES;
		if ($this->walk->appConfig !== null) {
			$goneMinutes = (int)$this->walk->appConfig->getValueString('openregister', 'flow_run_stale_minutes', (string)self::DEFAULT_STALE_MINUTES);
		}

		return (new FlowRunCancellation(mapper: $this->stores->mapper, goneMinutes: $goneMinutes))->cancel(run: $run, actor: $cancelledBy);
	}//end cancel()

	/**
	 * Queue a fresh run that repeats a finished one.
	 *
	 * Retry NEVER re-executes the old run — that would repeat every side effect
	 * it already performed. It creates a NEW queued run against the same flow,
	 * subject and trigger, so the worker executes it from the start. The
	 * original is left exactly as it ended, as the record of what happened.
	 *
	 * Only a terminal run can be retried: a queued or running one is already on
	 * its way, and a suspended one resumes rather than restarts.
	 *
	 * The new run acts as `$retriedBy` when given: a retry is a new start by
	 * that person, never a way to act with the original trigger's rights.
	 *
	 * @param FlowRun     $run       The run to repeat.
	 * @param string|null $retriedBy The uid retrying it; null keeps the original's `triggeredBy`.
	 *
	 * @return FlowRun|null The new queued run, or null when the source is not terminal.
	 *
	 * @spec openspec/specs/flow-tooling/spec.md
	 */
	#[\Override]
	public function retry(FlowRun $run, ?string $retriedBy = null): ?FlowRun {
		if ($run->isTerminal() === false) {
			return null;
		}

		return $this->queueRun(flowId: (string)$run->getFlowId(), options: $this->retryOptions(run: $run, retriedBy: $retriedBy));
	}//end retry()

	/**
	 * The queue options that repeat a finished run: its subject and context, as a retry.
	 *
	 * @param FlowRun     $run       The run to repeat.
	 * @param string|null $retriedBy The uid retrying it; null keeps the original's `triggeredBy`.
	 *
	 * @return FlowRunQueueOptions The options.
	 */
	private function retryOptions(FlowRun $run, ?string $retriedBy): FlowRunQueueOptions {
		return new FlowRunQueueOptions(
			subject: [
				'uuid' => $run->getSubjectUuid(),
				'register' => $run->getSubjectRegister(),
				'schema' => $run->getSubjectSchema(),
			],
			trigger: 'retry',
			context: ($run->getContext() ?? []),
			user: ($retriedBy ?? $run->getTriggeredBy())
		);
	}//end retryOptions()

	/**
	 * Deliver the external signal a suspended run is waiting for.
	 *
	 * 🔴 The unguarded primitive, for trusted engine-internal delivery only; see
	 * {@see FlowRunSignalInbox::deliver()} for the merge and conflict rules, and
	 * {@see FlowRunSignalService::signalAs()} for the guarded seam everything
	 * outside the engine uses.
	 *
	 * @param FlowRun $run     The suspended run to wake.
	 * @param array   $payload What the signaller wants the run to know.
	 *
	 * @return FlowRun|null The updated run, or null when it was not suspended.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-run-suspended-on-an-external-signal-must-be-reachable
	 */
	#[\Override]
	public function signal(FlowRun $run, array $payload = []): ?FlowRun {
		return (new FlowRunSignalInbox(mapper: $this->stores->mapper, logger: $this->logger))->deliver(run: $run, payload: $payload);
	}//end signal()

	/**
	 * Execute (or continue) a run to its next stopping point.
	 *
	 * Called by the queue worker, never by a trigger. Returns the run in
	 * whatever state the walk left it: terminal, or suspended and resumable.
	 *
	 * @param FlowRunPass   $pass   The run, the caller's flow document and the subject.
	 * @param FlowRunOrigin $origin The seed items and start node; ignored when resuming.
	 *
	 * @return FlowRun The updated run.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowToken::fromArray is a stateless
	 * rehydrator for a value object; injecting a factory to call it would add a
	 * dependency without removing any coupling.
	 */
	#[\Override]
	public function executePass(FlowRunPass $pass, FlowRunOrigin $origin): FlowRun {
		if ($pass->run->isTerminal() === true) {
			// Re-executing a finished run would repeat every side effect it
			// already performed. Retry creates a NEW run instead.
			return $pass->run;
		}

		// 🔴 THE RUN'S PIN OUTRANKS THE CALLER'S DOCUMENT. Four call sites hand
		// a flow document in, and three of them resolved it LIVE — a pinned run
		// reached the engine and then walked the current graph anyway, which is
		// the exact defect versioning exists to remove. Enforcing it HERE covers
		// all four, so the next caller inherits the rule instead of becoming the
		// fifth exception.
		$pinned = $this->pinned(pass: $pass);
		if ($pinned === null) {
			return $this->rows()->failUnresolvableVersion(run: $pass->run);
		}

		return $this->walk(pass: $pinned, origin: $origin);
	}//end executePass()

	/**
	 * Walk a marked-running run through the engine and persist what it reached.
	 *
	 * @param FlowRunPass   $pass   The run, already marked running, its pinned flow document and subject.
	 * @param FlowRunOrigin $origin The caller's seed items and start node for a fresh run.
	 *
	 * @return FlowRun The persisted run.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	private function walk(FlowRunPass $pass, FlowRunOrigin $origin): FlowRun {
		$run = $pass->run;
		$resuming = $this->markRunning(run: $run, subject: $pass->subject);

		if ($resuming === true) {
			// On resume the stored items win: they are what the run was
			// carrying when it paused. Re-seeding from the subject would throw
			// away everything the earlier steps produced. A start node is a
			// fresh-run concern too — the marking already holds where to resume.
			$origin = new FlowRunOrigin(items: ($run->getItems() ?? []), startAt: null);
		}

		$begin = $this->contextualStart(pass: $pass, resuming: $resuming);
		$walk = $this->streamWalkFor(pass: $pass, advance: null);

		try {
			$result = $this->walk->engine->run(start: $begin->withStreams(streams: $walk), origin: $origin);
		} catch (Throwable $e) {

			$this->releaseWalk(walk: $walk);
			return $this->failWalk(run: $run, error: $e);
		}//end try

		return $this->resultWriter()->persist(run: $run, result: $result);
	}//end walk()

	/**
	 * Fail a run whose walk threw: a run that stopped at its runtime ceiling is
	 * logged as a warning, anything else as an error.
	 *
	 * The caller has already released the walk's claims.
	 *
	 * @param FlowRun   $run   The run.
	 * @param Throwable $error What the walk threw.
	 *
	 * @return FlowRun The failed run.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	private function failWalk(FlowRun $run, Throwable $error): FlowRun {
		if ($error instanceof FlowRunExpired) {
			// The run stopped ITSELF at a checkpoint, having used its budget.
			// Recorded as a first-class outcome rather than folded into the crash
			// path below: nothing went wrong with the work, and the message has to
			// say so or every timed-out import reads as a broken flow.
			$this->logExpired(run: $run, error: $error);

			return $this->rows()->failWith(run: $run, error: $error);
		}

		// The engine itself failing (rather than a step) is not something
		// the run should be left `running` for — that status would make it
		// look claimed by a worker forever.
		$this->logger->error(
			message: '[FlowRunService] Flow run failed outside the walk',
			context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $run->getUuid(), 'error' => $error->getMessage()]
		);

		return $this->rows()->failWith(run: $run, error: $error);
	}//end failWalk()

	/**
	 * Log a run that stopped at its runtime ceiling, as a warning.
	 *
	 * @param FlowRun        $run   The run.
	 * @param FlowRunExpired $error The expiry.
	 *
	 * @return void
	 */
	private function logExpired(FlowRun $run, FlowRunExpired $error): void {
		$this->logger->warning(
			message: '[FlowRunService] Flow run stopped at its runtime ceiling',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'run' => $run->getUuid(),
				'flow' => $run->getFlowId(),
				'error' => $error->getMessage(),
			]
		);
	}//end logExpired()

	/**
	 * Mark a run as running, refreshing the subject's fields on a resumed run's items.
	 *
	 * Stored items win on resume, but the subject's own fields on them are a
	 * trigger-time snapshot: see refreshSubjectItems().
	 *
	 * @param FlowRun $run The run.
	 * @param object $subject The flow's subject.
	 *
	 * @return bool True when the run resumes from a suspension.
	 */
	private function markRunning(FlowRun $run, object $subject): bool {
		$resuming = ($run->getStatus() === FlowRun::STATUS_SUSPENDED);
		if ($resuming === true) {
			(new FlowRunSubjectRefresh())->refresh(run: $run, subject: $subject);
		}

		$this->rows()->setRunning(run: $run);

		return $resuming;
	}//end markRunning()

	/**
	 * Run exactly ONE named node of a queued run's published graph, and stop.
	 *
	 * The mode or-flow-run-node's tasks.md asked for, distinct from
	 * {@see executePass()}'s `startAt`: `startAt` still walks the WHOLE graph
	 * onward from a chosen node, following every real edge, join and loop it
	 * meets. This does not walk at all — it dispatches the one named step
	 * directly through {@see RegistryStepDispatcher}, exactly the way
	 * {@see FlowEngine} would for that one hop, and records the result. There
	 * is deliberately no engine-level graph traversal here: a node invoked
	 * this way is being asked to do its own work in isolation, not to hand
	 * off to whatever it happens to point at in its authoring graph — routing
	 * output onward would silently run MORE of the flow than the caller was
	 * authorized (RN-1) to run.
	 *
	 * The queued run this expects came from {@see queueRun()} with
	 * `trigger: self::TRIGGER_DIRECT_NODE`, so it already carries a resolved
	 * attribution and a version pin exactly like any other dispatch — a
	 * direct-invoked node still needs to know WHOSE rights it writes with and
	 * WHICH published graph it belongs to.
	 *
	 * The node to run is the one the run was queued for, named in its context
	 * under {@see FlowRunServiceInterface::NODE_ID_CONTEXT_KEY}.
	 *
	 * @param FlowRunPass          $pass   The queued run, its flow document (used only to resolve the pin) and subject.
	 * @param array<string, mixed> $config The caller's config, overlaid on the published step's config.
	 *
	 * @return FlowRun The updated run.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md#requirement-a-node-type-opts-in-to-direct-invocation
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems::fromSubject/normalise are
	 * stateless value normalisers, the same ones execute() calls under the same
	 * suppression reasoning already given there: injecting a factory to call
	 * them would add a dependency without removing any coupling.
	 */
	#[\Override]
	public function runNode(FlowRunPass $pass, array $config=[]): FlowRun {
		$run = $pass->run;
		if ($run->getStatus() !== FlowRun::STATUS_QUEUED) {
			// Parked awaiting delegated-identity consent, or otherwise not
			// ready to proceed — the same "do not double-act" rule execute()
			// applies via isTerminal(), generalised: a run that queue() did not
			// hand back QUEUED is not this method's to advance.
			return $run;
		}

		$pinned = $this->pinned(pass: $pass);
		if ($pinned === null) {
			return $this->rows()->failUnresolvableVersion(run: $run);
		}

		return $this->runPinnedNode(pinned: $pinned, config: $config);
	}//end runNode()

	/**
	 * Run the one published step a queued, pinned run names, with the caller's config overlaid.
	 *
	 * @param FlowRunPass          $pinned The queued run and the graph it is pinned to.
	 * @param array<string, mixed> $config The caller's config.
	 *
	 * @return FlowRun The saved run.
	 */
	private function runPinnedNode(FlowRunPass $pinned, array $config): FlowRun {
		$run = $pinned->run;
		$nodeId = $this->nodeIdOf(run: $run);
		$step = $this->callerConfig()->stepById(pinned: $pinned->flow, nodeId: $nodeId);
		if ($step === null) {
			return $this->rows()->failMissingNode(run: $run, nodeId: $nodeId);
		}

		$this->rows()->setRunning(run: $run);
		$this->invokeNode(pinned: $pinned, step: $this->callerConfig()->withCallerConfig(step: $step, config: $config));

		return $this->rows()->save(run: $run);
	}//end runPinnedNode()

	/**
	 * The node a direct-invoke run targets, from its context.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return string The node id, or '' when the context names none.
	 */
	private function nodeIdOf(FlowRun $run): string {
		return (string)(($run->getContext() ?? [])[self::NODE_ID_CONTEXT_KEY] ?? '');
	}//end nodeIdOf()

	/**
	 * Dispatch one node of a direct-invoke run on the subject and record its outcome on the run.
	 *
	 * @param FlowRunPass $pinned The run, its pinned flow document and subject.
	 * @param array       $step   The node, with the caller's config applied.
	 *
	 * @return void
	 */
	private function invokeNode(FlowRunPass $pinned, array $step): void {
		$run = $pinned->run;
		$guard = $this->guards()->guardFor(run: $run, flow: $pinned->flow);
		$invoker = new FlowDirectNodeCall(dispatchers: $this->starts(), history: $this->stepHistory(), logger: $this->logger);
		$context = $this->nodeContext()->forNode(run: $run, guard: $guard);
		$invoker->invoke(run: $run, subject: $pinned->subject, step: $step, guard: $guard, context: $context);
	}//end invokeNode()

	/**
	 * The items a run starts from, read from a seed exactly as a caller sent it.
	 *
	 * @param mixed $value The seed as sent.
	 *
	 * @return array<int, array<string, mixed>> The well-formed items.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Moved here with the call from FlowTestRunController:
	 * FlowItems::normalise is a pure value-normaliser with no state to inject.
	 *
	 * @spec openspec/specs/flow-partial-run/spec.md
	 */
	#[\Override]
	public function seedItemsFrom(mixed $value): array {
		return FlowItems::normalise(value: $value);
	}//end seedItemsFrom()
}//end class
