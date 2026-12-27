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

use OCA\OpenRegister\Db\FlowRun;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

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
	 * The notification a flow's owner gets when its schedule is switched off;
	 * equal to FlowSubjectRenderer::SUBJECT_SCHEDULE_DISABLED and to
	 * FlowUnattributedRecorder's (both pinned by tests).
	 *
	 * @var string
	 */
	public const SUBJECT_SCHEDULE_DISABLED = 'flow_schedule_disabled';

	/**
	 * The service's parts, once made; see {@see kit()}.
	 *
	 * @var FlowRunKit|null
	 */
	private ?FlowRunKit $kit = null;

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
	 * The service's parts: records, dispatch and graph.
	 *
	 * @return FlowRunKit The kit.
	 */
	private function kit(): FlowRunKit {
		if ($this->kit === null) {
			$this->kit = new FlowRunKit(stores: $this->stores, walk: $this->walk, logger: $this->logger, container: $this->container);
		}

		return $this->kit;
	}//end kit()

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
			return $this->kit()->records()->rows()->requeue(run: $pass->run);
		}

		// 🔴 THE RUN'S PIN OUTRANKS THE CALLER'S DOCUMENT, here as in execute():
		// a completion that lands a week after the run started must continue
		// the graph the run was pinned to, not the one its author has since
		// edited. An unpinned (draft test) run passes its document through.
		$pinned = $this->kit()->graph()->pinned(pass: $pass);
		if ($pinned === null) {
			return $this->kit()->records()->rows()->failUnresolvableVersion(run: $pass->run);
		}

		// Resume-after-human-answer must see the subject as it stands: the
		// answer the task asked for landed on the OBJECT, and the stored items
		// still hold the trigger-time snapshot of it.
		$this->kit()->graph()->refreshSubject(run: $pass->run, subject: $pass->subject);

		return $this->advancePinnedBranch(pinned: $pinned, advance: $advance);
	}//end advanceBranch()

	/**
	 * Walk the completing branch of a pinned run from its stored items and persist the result,
	 * or leave the whole run queued when there is no stream layer to scope the walk to.
	 *
	 * @param FlowRunPass       $pinned  The run and the graph it is pinned to.
	 * @param FlowStreamAdvance $advance The completing branch and its budget.
	 *
	 * @return FlowRun The advanced or requeued run.
	 */
	private function advancePinnedBranch(FlowRunPass $pinned, FlowStreamAdvance $advance): FlowRun {
		$walk = $this->kit()->graph()->streamWalkFor(pass: $pinned, advance: $advance);
		if ($walk === null) {
			// Without the stream layer there is no branch to scope to; the
			// queue advances the whole run on its next pass.
			return $this->kit()->records()->rows()->requeue(run: $pinned->run);
		}

		$run = $pinned->run;
		$this->kit()->records()->rows()->setRunning(run: $run);

		$start = $this->kit()->startParts()->contextualStart(pass: $pinned, resuming: true);
		$result = $this->walk->engine->run(
			start: $start->withStreams(streams: $walk),
			origin: new FlowRunOrigin(items: ($run->getItems() ?? []))
		);

		return $this->kit()->records()->resultWriter()->persist(run: $run, result: $result);
	}//end advancePinnedBranch()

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
	 * Throws what FlowRunServiceInterface::queueRun() declares: a lifecycle refusal when the flow
	 * has no sound published version, a dead end, an unattributed run, or a refused delegation.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	#[\Override]
	public function queueRun(string $flowId, FlowRunQueueOptions $options): FlowRun {
		return $this->kit()->records()->queuer()->queue(flowId: $flowId, options: $options);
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
		return $this->kit()->records()->cancellation()->cancel(run: $run, actor: $cancelledBy);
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
		return $this->kit()->signals()->deliver(run: $run, payload: $payload);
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
		$pinned = $this->kit()->graph()->pinned(pass: $pass);
		if ($pinned === null) {
			return $this->kit()->records()->rows()->failUnresolvableVersion(run: $pass->run);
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

		$begin = $this->kit()->startParts()->contextualStart(pass: $pass, resuming: $resuming);
		$walk = $this->kit()->graph()->streamWalkFor(pass: $pass, advance: null);

		return $this->kit()->walkAttempt()->walk(run: $run, start: $begin, origin: $origin, walk: $walk);
	}//end walk()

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
			$this->kit()->graph()->refreshSubject(run: $run, subject: $subject);
		}

		$this->kit()->records()->rows()->setRunning(run: $run);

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

		$pinned = $this->kit()->graph()->pinned(pass: $pass);
		if ($pinned === null) {
			return $this->kit()->records()->rows()->failUnresolvableVersion(run: $run);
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
		$step = $this->kit()->callerConfig()->stepById(pinned: $pinned->flow, nodeId: $nodeId);
		if ($step === null) {
			return $this->kit()->records()->rows()->failMissingNode(run: $run, nodeId: $nodeId);
		}

		$this->kit()->records()->rows()->setRunning(run: $run);
		$this->invokeNode(pinned: $pinned, step: $this->kit()->callerConfig()->withCallerConfig(step: $step, config: $config));

		return $this->kit()->records()->rows()->save(run: $run);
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
		$guard = $this->kit()->records()->guards()->guardFor(run: $run, flow: $pinned->flow);
		$context = $this->kit()->startParts()->nodeContext()->forNode(run: $run, guard: $guard);
		$this->kit()->startParts()->directNodeCall()->invoke(run: $run, subject: $pinned->subject, step: $step, guard: $guard, context: $context);
	}//end invokeNode()

	/**
	 * The items a run starts from, read from a seed exactly as a caller sent it.
	 *
	 * @param mixed $value The seed as sent.
	 *
	 * @return array<int, array<string, mixed>> The well-formed items.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Moved here with the call from FlowTestRunController; FlowRunKit::seedItems wraps
	 * FlowItems::normalise, a pure value-normaliser with no state to inject, and needs no instance.
	 *
	 * @spec openspec/specs/flow-partial-run/spec.md
	 */
	#[\Override]
	public function seedItemsFrom(mixed $value): array {
		return FlowRunKit::seedItems(value: $value);
	}//end seedItemsFrom()
}//end class
