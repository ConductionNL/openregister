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

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunStep;
use OCA\OpenRegister\Exception\FlowRunExpired;
use OCA\OpenRegister\Service\Delegation\DelegationRefused;
use OCA\OpenRegister\Service\Delegation\DelegationService;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets;
use OCP\Notification\IManager as INotificationManager;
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
	 * How long one run may take, in minutes, when nothing overrides it.
	 *
	 * An hour is far above any flow that is working normally and far below
	 * "forever", which is what the ceiling was before: a run had no time limit
	 * at all, and the only thing that ever stopped a long one was the stale
	 * reaper mistaking it for dead — which did not stop it, it only relabelled
	 * it while it kept running.
	 *
	 * @var integer
	 */
	private const DEFAULT_MAX_RUNTIME_MINUTES = 60;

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
	public const SUBJECT_SCHEDULE_DISABLED = 'flow_schedule_disabled';

	/**
	 * The terminal statuses a flow records as its last run.
	 *
	 * @var string[]
	 */
	private const LAST_RUN_STATUSES = [
		FlowRun::STATUS_COMPLETED,
		FlowRun::STATUS_STOPPED,
		FlowRun::STATUS_FAILED,
		FlowRun::STATUS_DEAD_LETTER,
	];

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
	 * The stream collaborator for a persisted run, or null when the three
	 * parts are not wired (a test-constructed service) — the engine then
	 * walks a single in-memory stream exactly as before.
	 *
	 * @param FlowRunPass            $pass    The run about to be walked and its resolved flow document (for a per-flow stream cap).
	 * @param FlowStreamAdvance|null $advance The one stream an in-request advance is restricted to, and its budget; null for the whole run, unbounded.
	 *
	 * @return FlowStreamWalk|null The collaborator.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	private function streamWalkFor(FlowRunPass $pass, ?FlowStreamAdvance $advance): ?FlowStreamWalk {
		$streams = $this->stores->streams;
		if ($this->hasStreamParts(streams: $streams) === false) {
			return null;
		}

		return new FlowStreamWalk(
			run: $pass->run,
			parts: new FlowStreamWalkParts(claims: $streams->claims, commit: $streams->commit, streamMapper: $streams->streamMapper),
			limits: $this->streamLimits(pass: $pass, advance: $advance)
		);
	}//end streamWalkFor()

	/**
	 * The limits of one stream walk: a fresh claim owner, the flow's stream cap and,
	 * for an in-request advance, the one stream and its budget.
	 *
	 * @param FlowRunPass            $pass    The run and its resolved flow document.
	 * @param FlowStreamAdvance|null $advance The stream an advance is restricted to; null for the whole run.
	 *
	 * @return FlowStreamWalkLimits The limits.
	 */
	private function streamLimits(FlowRunPass $pass, ?FlowStreamAdvance $advance): FlowStreamWalkLimits {
		return new FlowStreamWalkLimits(
			owner: (new FlowPassOwnerToken())->mint(),
			runCap: $this->streamCap(flow: $pass->flow),
			onlyStream: $advance?->streamId,
			budget: $advance?->firings()
		);
	}//end streamLimits()

	/**
	 * Whether every collaborator a stream walk needs was wired.
	 *
	 * @param FlowRunStreamStores $streams The stream rows, the place claims and the commit.
	 *
	 * @return bool True when the stream mapper, the place claims and the commit are present.
	 *
	 * @phpstan-assert-if-true !null $streams->streamMapper
	 * @phpstan-assert-if-true !null $streams->claims
	 * @phpstan-assert-if-true !null $streams->commit
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	private function hasStreamParts(FlowRunStreamStores $streams): bool {
		return $streams->streamMapper !== null && $streams->claims !== null && $streams->commit !== null;
	}//end hasStreamParts()

	/**
	 * The run-wide stream cap the flow declares under `limits.streams`, or null.
	 *
	 * @param array<string, mixed> $flow The flow document.
	 *
	 * @return int|null The cap.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	private function streamCap(array $flow): ?int {
		$limits = (array)($flow['limits'] ?? []);
		if (array_key_exists('streams', $limits) === true) {
			return (int)$limits['streams'];
		}

		return null;
	}//end streamCap()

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
			return $this->requeue(run: $pass->run);
		}

		// 🔴 THE RUN'S PIN OUTRANKS THE CALLER'S DOCUMENT, here as in execute():
		// a completion that lands a week after the run started must continue
		// the graph the run was pinned to, not the one its author has since
		// edited. An unpinned (draft test) run passes its document through.
		$pinned = $this->pinned(pass: $pass);
		if ($pinned === null) {
			return $this->failUnresolvableVersion(run: $pass->run);
		}

		// Resume-after-human-answer must see the subject as it stands: the
		// answer the task asked for landed on the OBJECT, and the stored items
		// still hold the trigger-time snapshot of it.
		$this->refreshSubjectItems(run: $pass->run, subject: $pass->subject);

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
			return $this->requeue(run: $pinned->run);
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
		$this->setRunning(run: $run);

		$start = $this->contextualStart(pass: $pinned, resuming: true);
		$result = $this->walk->engine->run(
			start: $start->withStreams(streams: $walk),
			origin: new FlowRunOrigin(items: ($run->getItems() ?? []))
		);

		return $this->persistResult(run: $run, result: $result);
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
		$guard = $this->guardFor(run: $pass->run, flow: $pass->flow);
		$context = $this->nodeContextFor(run: $pass->run, guard: $guard);
		$context['resuming'] = $resuming;
		(new FlowRunEvents())->seed(context: $context, flow: $pass->flow);

		return $this->startFor(pass: $pass, guard: $guard)->withContext(context: $context);
	}//end contextualStart()


	/**
	 * Leave a run queued, so the worker advances it on its next pass.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return FlowRun The updated run.
	 */
	private function requeue(FlowRun $run): FlowRun {
		$run->setStatus(FlowRun::STATUS_QUEUED);
		$run->setUpdated(new DateTime());

		return $this->stores->mapper->update($run);
	}//end requeue()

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
	 * The engine's starting point for a pass, dispatching through the run's guard.
	 *
	 * A run queued in dry-run mode dispatches through {@see PreviewStepDispatcher},
	 * which performs the reading steps through the same guarded dispatcher and
	 * simulates the writers.
	 *
	 * @param FlowRunPass  $pass  The run, its pinned flow document and subject.
	 * @param FlowRunGuard $guard The run's liveness handle.
	 *
	 * @return FlowRunStart The start, before its context and streams are attached.
	 */
	private function startFor(FlowRunPass $pass, FlowRunGuard $guard): FlowRunStart {
		$dispatcher = new RegistryStepDispatcher(registry: $this->walk->registry, guard: $guard, scope: $this->identityScope());
		if ((new FlowRunMode())->of(context: $pass->run->getContext()) === FlowRunMode::DRY_RUN) {
			$dispatcher = new PreviewStepDispatcher(registry: $this->walk->registry, performer: $dispatcher);
		}

		return new FlowRunStart(
			flow: $pass->flow,
			store: new FlowRunMarkingStore(run: $pass->run),
			subject: $pass->subject,
			dispatcher: $dispatcher
		);
	}//end startFor()

	/**
	 * Make an unattributed refusal visible on the flow, and stop a dead schedule.
	 *
	 * A logged warning is not a control surface. `FlowDeadEnd` already learned
	 * this: it writes status and status_message onto the flow so the author sees
	 * why without reading logs, and this follows the same path for the same
	 * reason.
	 *
	 * 🔴 A SCHEDULE is additionally DISABLED, and that asymmetry is deliberate.
	 * Every other trigger is driven by something that will notice — a person
	 * clicking, an event with a caller, a parent run that gets an exception. A
	 * schedule retries every tick forever with nobody watching, so leaving it
	 * enabled means it stays "on" in the UI while firing nothing, indefinitely.
	 * A schedule that quietly stops working is an instrument that lies; one that
	 * is switched off with a reason attached is a fault someone can act on.
	 *
	 * Best-effort by construction. A failure to record the refusal must not
	 * replace it — the caller still gets `FlowUnattributed`, which is the part
	 * that actually prevents the run.
	 *
	 * @param FlowUnattributed $refusal The refusal: the flow that could not be attributed, what started
	 *                                  the run, and the message that is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	private function recordUnattributed(FlowUnattributed $refusal): void {
		$flowId = $refusal->getFlowId();
		try {
			$this->markFlowUnattributed(refusal: $refusal);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowRunService] Could not record the unattributed refusal on the flow: ' . $e->getMessage(),
				context: [
					'file' => __FILE__,
					'line' => __LINE__,
					'flow' => $flowId,
				]
			);
		}//end try

	}//end recordUnattributed()

	/**
	 * Put the flow in error with the refusal's message, switch off its schedule when a
	 * schedule started the run, and tell the owner when that switched a live schedule off.
	 *
	 * @param FlowUnattributed $refusal The refusal.
	 *
	 * @return void
	 *
	 * @throws Throwable When the flow cannot be read or written.
	 */
	private function markFlowUnattributed(FlowUnattributed $refusal): void {
		$mapper = $this->container->get('OCA\OpenRegister\Db\FlowMapper');
		$flow = $mapper->findByUuid($refusal->getFlowId());

		$flow->setStatus(Flow::STATUS_ERROR);
		$flow->setStatusMessage($refusal->getMessage());

		$switchedOff = ($refusal->getTrigger() === 'schedule' && (bool) $flow->getEnabled() === true);
		if ($refusal->getTrigger() === 'schedule') {
			$flow->setEnabled(false);
		}

		$mapper->update($flow);

		if ($switchedOff === true) {
			$this->notifyScheduleSwitchedOff(flow: $flow, refusal: $refusal);
		}
	}//end markFlowUnattributed()

	/**
	 * Tell the flow's owner that its schedule was switched off, and why.
	 *
	 * Only on the tick that switches it off: the flow is disabled from then on,
	 * so this is sent once, not on every tick. A flow without an owner has
	 * nobody to tell; its status message is the record.
	 *
	 * Best-effort, like the recording it follows: a notification that cannot be
	 * sent must not undo the disable.
	 *
	 * @param Flow             $flow    The flow whose schedule was switched off.
	 * @param FlowUnattributed $refusal The refusal, carrying the reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function notifyScheduleSwitchedOff(Flow $flow, FlowUnattributed $refusal): void {
		if ((string) $flow->getOwner() === '') {
			return;
		}

		try {
			$this->sendScheduleSwitchedOff(flow: $flow, refusal: $refusal);
		} catch (Throwable $e) {
			$this->warnScheduleNoticeFailed(refusal: $refusal, error: $e);
		}//end try
	}//end notifyScheduleSwitchedOff()

	/**
	 * Log that the owner could not be told its schedule was switched off; the switch-off stands.
	 *
	 * @param FlowUnattributed $refusal The refusal that switched the schedule off.
	 * @param Throwable        $error   Why the notification failed.
	 *
	 * @return void
	 */
	private function warnScheduleNoticeFailed(FlowUnattributed $refusal, Throwable $error): void {
		$this->logger->warning(
			message: '[FlowRunService] Could not tell the flow owner its schedule was switched off: ' . $error->getMessage(),
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'flow' => $refusal->getFlowId(),
			]
		);
	}//end warnScheduleNoticeFailed()

	/**
	 * Send the flow's owner the notification that its schedule was switched off.
	 *
	 * @param Flow             $flow    The flow whose schedule was switched off; it has an owner.
	 * @param FlowUnattributed $refusal The refusal, carrying the reason.
	 *
	 * @return void
	 */
	private function sendScheduleSwitchedOff(Flow $flow, FlowUnattributed $refusal): void {
		$manager = $this->container->get(INotificationManager::class);
		$notification = $manager->createNotification();
		$notification->setApp('openregister')
			->setUser((string) $flow->getOwner())
			->setDateTime(new DateTime())
			->setObject(type: 'flow', id: $refusal->getFlowId())
			->setSubject(
				subject: self::SUBJECT_SCHEDULE_DISABLED,
				parameters: $this->scheduleSwitchedOffParameters(flow: $flow, refusal: $refusal)
			);
		$manager->notify($notification);
	}//end sendScheduleSwitchedOff()

	/**
	 * The subject parameters of the schedule-switched-off notification.
	 *
	 * @param Flow             $flow    The flow whose schedule was switched off.
	 * @param FlowUnattributed $refusal The refusal, carrying the reason.
	 *
	 * @return array{flowId: mixed, flow: string, reason: string}
	 */
	private function scheduleSwitchedOffParameters(Flow $flow, FlowUnattributed $refusal): array {
		return [
			'flowId' => $refusal->getFlowId(),
			'flow' => $this->flowLabel(flow: $flow, refusal: $refusal),
			'reason' => $refusal->getMessage(),
		];
	}//end scheduleSwitchedOffParameters()

	/**
	 * The name a flow is called by in a notice: its own name, else its id.
	 *
	 * @param Flow             $flow    The flow.
	 * @param FlowUnattributed $refusal The refusal, carrying the flow's id.
	 *
	 * @return string The label.
	 */
	private function flowLabel(Flow $flow, FlowUnattributed $refusal): string {
		$name = (string) $flow->getName();
		if ($name === '') {
			return $refusal->getFlowId();
		}

		return $name;
	}//end flowLabel()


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
	private function baseContextFor(FlowRun $run, bool $resuming): array {
		$context = ($run->getContext() ?? []);

		$context['runUuid'] = $run->getUuid();
		$context['resuming'] = $resuming;
		$context['triggeredBy'] = ($context['triggeredBy'] ?? $run->getTriggeredBy());

		// Assignment, not coalesce: the run wins over anything the stored context
		// carries. See the docblock — a context-supplied acting identity would be
		// an authoring-time privilege escalation.
		$context[self::RUN_AS_CONTEXT_KEY] = $run->getRunAs();
		// Same rule as runAs: from the run, never the stored context, so a
		// step handing it to the broker as `actingUserId` cannot be steered.
		$context[FlowCredentialIdentity::CONTEXT_KEY] = ($run->getCredentialIdentity() ?? $run->getRunAs());
		$context[self::FLOW_ID_CONTEXT_KEY] = $run->getFlowId();

		return $context;
	}//end baseContextFor()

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
	private function nodeContextFor(FlowRun $run, FlowRunGuard $guard): array {
		$context = $this->baseContextFor(run: $run, resuming: false);

		$context[FlowToken::CONTEXT_KEY] = FlowToken::fromArray(($context[FlowToken::CONTEXT_KEY] ?? null));
		$context[FlowResumeState::CONTEXT_KEY] = FlowResumeState::fromArray(($context[FlowResumeState::CONTEXT_KEY] ?? null));
		$context[FlowRunGuard::CONTEXT_KEY] = $guard;
		$context[FlowStepReport::CONTEXT_KEY] = new FlowStepReport();

		// ATTRIBUTION. Read BEFORE the walk: the audit rows are written during
		// it, so the base has to be predicted. See {@see FlowStepHistory}.
		$context[FlowRunContext::CONTEXT_RUN] = (string)$run->getUuid();
		$context[FlowRunContext::CONTEXT_BASE] = $this->stepHistory()->baseFor(runUuid: (string)$run->getUuid());

		$this->flowState()->attach(run: $run, context: $context);

		return $context;
	}//end nodeContextFor()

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
	 * The liveness-and-deadline handle for one run of one flow.
	 *
	 * @param FlowRun $run The run being executed.
	 * @param array $flow The resolved flow document being run.
	 *
	 * @return FlowRunGuard The guard for this walk.
	 *
	 * @spec openspec/specs/flow-stale-runs/spec.md
	 */
	private function guardFor(FlowRun $run, array $flow): FlowRunGuard {
		return new FlowRunGuard(
			mapper: $this->stores->mapper,
			logger: $this->logger,
			clock: new FlowRunGuardClock(
				runUuid: (string)$run->getUuid(),
				// Monotonic seconds, as FlowRunGuardClock::now() reads them.
				startedAt: ((float) hrtime(true) / 1.0e9),
				budget: $this->runtimeBudgetSeconds(flow: $flow)
			)
		);

	}//end guardFor()

	/**
	 * Seconds one run of this flow may take before it is stopped.
	 *
	 * Three layers, most specific first: the flow's own `limits.maxRuntimeMinutes`,
	 * then the instance's `flow_max_runtime_minutes`, then an hour. A flow that
	 * legitimately runs longer says so on itself rather than forcing the ceiling
	 * up for every flow on the instance.
	 *
	 * Zero at either layer means "no ceiling", for an operator running
	 * deliberately long imports who would rather see them finish than be killed.
	 *
	 * @param array $flow The resolved flow document being run.
	 *
	 * @return integer The budget in seconds, or 0 for unlimited.
	 *
	 * @spec openspec/specs/flow-stale-runs/spec.md
	 */
	private function runtimeBudgetSeconds(array $flow): int {
		$limits = (array)($flow['limits'] ?? []);
		if (array_key_exists('maxRuntimeMinutes', $limits) === true) {
			return (max(0, (int)$limits['maxRuntimeMinutes']) * 60);
		}

		$minutes = self::DEFAULT_MAX_RUNTIME_MINUTES;
		if ($this->walk->appConfig !== null) {
			$minutes = (int)$this->walk->appConfig->getValueString(
				'openregister',
				'flow_max_runtime_minutes',
				(string)self::DEFAULT_MAX_RUNTIME_MINUTES
			);
		}

		return (max(0, $minutes) * 60);
	}//end runtimeBudgetSeconds()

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
		$trigger = $options->trigger;
		// Every dispatch path arrives here — manual, trigger, schedule, MCP,
		// the workflow-engine operation and a sub-flow call — so this is the
		// one place a refusal covers all of them. Guarding `FlowService::run()`
		// instead would leave cron-fired flows unguarded, and those are most of
		// them.
		// 🔴 WHICH GRAPH WILL THIS RUN, AND IS IT SOUND — both answered here,
		// before anything else is decided. A run that cannot name the graph it
		// will execute must not exist, and the soundness check must judge THAT
		// graph rather than the flow's editable head. Both refusals cover all
		// six dispatch paths because all six funnel through this method.
		$version = (new FlowRunVersionPin($this->container, $this->logger))
			->requirePublishedAndSound(flowId: $flowId, trigger: $trigger);

		$attribution = $this->requireAttribution(flowId: $flowId, options: $options);

		// 🔴 RE-RESOLVE, never trust the definition. The save-time check answered
		// "may this be saved", against the grants that existed then. A grant can
		// be revoked, expire, or be denied after a schedule is saved and before
		// it ever fires — and the whole point of a revocation is that the next
		// firing stops. Treating a stored trigger as standing authorization would
		// make revocation cosmetic for exactly the runs nobody is watching.
		$park = (new FlowDelegationCheck($this->container, $this->logger))->verify(
			run: new DelegatedRun(flowId: $flowId, trigger: $trigger, declaredBy: $attribution['declaredBy'], runAs: $attribution['user'])
		);

		$flow     = $this->flowFor(flowId: $flowId);
		$identity = FlowCredentialIdentity::resolve(flow: $flow, runAs: $attribution['user']);
		$row = new FlowRunRow(attribution: $attribution, version: $version?->getVersion(), credentialIdentity: $identity);
		$run = $row->build(flowId: $flowId, options: (new FlowRunDebugItems())->options(options: $options, flow: $flow));

		return $this->parkIfAwaiting(run: $this->stores->mapper->insert($run), park: $park);
	}//end queueRun()

	/**
	 * Who a run executes as and which tenant it belongs to, refusing a run that names nobody.
	 *
	 * @param string              $flowId  The flow id.
	 * @param FlowRunQueueOptions $options The dispatch options: trigger and requested user.
	 *
	 * @return array<string, mixed> The resolved attribution; its `user` is never null.
	 *
	 * @throws FlowUnattributed When nobody is named to run as.
	 */
	private function requireAttribution(string $flowId, FlowRunQueueOptions $options): array {
		// A run is only runnable if it names WHOSE RIGHTS it executes with, and
		// only listable if it names WHICH tenant it belongs to.
		//
		// This is the general form of a defect this codebase has now patched
		// five times one call site at a time (or#2158: FlowMcpToolProvider,
		// FlowRunService::executePass(), FlowRunController::test(), and
		// FlowScheduleService::fire(), which spells out that an ownerless run
		// makes every attribution-requiring node refuse — ObjectWriteNode
		// answers "this flow run has no owner"). Fixing it HERE covers all six
		// dispatch paths for the same reason the dead-end refusal lives here,
		// so the next path added inherits it instead of becoming the sixth.
		$attribution = (new FlowRunAttribution($this->container, $this->logger))
			->resolve(flowId: $flowId, user: $options->user, trigger: $options->trigger);

		// REFUSE, rather than record a run every node will reject one at a time.
		//
		// The old behaviour wrote the row and let each attribution-requiring
		// node fail separately, which surfaced as a per-node PERMISSION error
		// ("User 'Anonymous' does not have permission to…") for what is actually
		// a DISPATCH problem. That reads as "this user may not do this" when the
		// truth is "nobody was named", and the two want opposite fixes — one
		// sends you to the RBAC config, the other to the trigger.
		//
		// Refusing here also means a half-executed run cannot exist: without
		// this guard the nodes BEFORE the first object write still ran, so a
		// flow could send mail and then fail to record why.
		if ($attribution['user'] === null) {
			$this->refuseUnattributed(refusal: new FlowUnattributed(flowId: $flowId, trigger: $options->trigger, reason: ($attribution['refusal'] ?? null)));
		}

		return $attribution;
	}//end requireAttribution()

	/**
	 * The flow a run is queued for, or null when it cannot be read.
	 *
	 * Null falls back to the `runner` identity, which is today's behaviour.
	 *
	 * @param string $flowId The flow uuid.
	 *
	 * @return Flow|null
	 */
	private function flowFor(string $flowId): ?Flow {
		try {
			$flow = $this->container->get(FlowMapperInterface::class)->findByUuid($flowId);
		} catch (Throwable $e) {
			return null;
		}

		if ($flow instanceof Flow) {
			return $flow;
		}

		return null;
	}//end flowFor()

	/**
	 * Log, record on the flow, and throw the refusal of a run nothing attributes.
	 *
	 * @param FlowUnattributed $refusal The refusal, naming the flow and the trigger.
	 *
	 * @return never
	 *
	 * @throws FlowUnattributed Always: the refusal itself.
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	private function refuseUnattributed(FlowUnattributed $refusal): never {
		$this->logger->warning(
			message: '[FlowRunService] Refused to queue an unattributed run',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'flow' => $refusal->getFlowId(),
				'trigger' => $refusal->getTrigger(),
			]
		);

		$this->recordUnattributed(refusal: $refusal);

		throw $refusal;
	}//end refuseUnattributed()

	/**
	 * Park a freshly-inserted run whose delegation is still unanswered.
	 *
	 * Inserted FIRST, then parked. The row has to exist before it can carry a
	 * state, and it holding `queued` for the instant between the two is harmless:
	 * the worker reads in a separate process on a cron tick, not inside this
	 * call.
	 *
	 * Resolved through the container, like every other collaborator on this path.
	 * Not a new fail-open —
	 * {@see FlowDelegationCheck} already resolved the same service to get here.
	 *
	 * @param FlowRun    $run  The inserted run.
	 * @param array|null $park Park instructions, or null when the run may proceed.
	 *
	 * @return FlowRun The run, parked or untouched.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function parkIfAwaiting(FlowRun $run, ?array $park): FlowRun {
		if ($park === null) {
			return $run;
		}

		$parking = new FlowConsentParking(
			runs: $this->stores->mapper,
			delegation: $this->container->get(DelegationService::class),
			logger: $this->logger
		);

		return $parking->parkFor(
			run: $run,
			ask: new ConsentAsk(declaredBy: $park['principal'], runAs: $park['actingAs'], reason: $park['reason'])
		);
	}//end parkIfAwaiting()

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
	 * The missing half of {@see FlowSuspension}. That exception has always
	 * documented `resumeAt: null` as "waits for an external signal (a child run,
	 * a webhook)", and the engine has always suspended correctly on it — but
	 * nothing could ever wake such a run, because no query reads it and no
	 * endpoint existed to say the signal had arrived. The documented case was
	 * unreachable, and any run that used it stranded its flow.
	 *
	 * The run is PARKED, not advanced inline: a signal arrives on an HTTP
	 * request, and that request has to return. Setting `resume_at` to now makes
	 * the run due, so the next worker pass picks it up through the ordinary
	 * `findDue()` path rather than through a second execution route that would
	 * have to re-implement guards, fairness and error handling. The cost is
	 * latency — up to one worker pass, and the stock system cron is every five
	 * minutes — which is the right trade for an approval and the wrong one for a
	 * tight machine-to-machine handshake. Worth knowing before using it for the
	 * latter.
	 *
	 * The payload lands at `$context['signal']` and is consumed by the next
	 * walk ({@see self::persistResult()}), so a node reads the answer to ITS
	 * question rather than one left behind by an earlier suspension.
	 *
	 * 🔴 THIS IS THE UNGUARDED PRIMITIVE, for trusted engine-internal delivery
	 * only: it checks the run's STATUS and nothing about the CALLER, so calling
	 * it directly is asserting "whoever I am acting for has already been
	 * allowed to answer this". Everything outside the engine goes through
	 * {@see FlowRunSignalService::signalAs()}, which applies the
	 * recorded-assignee guard (group resolution included) and audits a refusal
	 * — the HTTP resume endpoints use that same seam, so there is exactly one
	 * guard. A consumer that calls this method instead has re-opened the gap
	 * the seam exists to close, silently: the wrong person's answer arrives
	 * correctly formatted.
	 *
	 * Signals that arrive before the run wakes are merged, not replaced: a later
	 * signal adds the keys the waiting one lacks. A key both carry with different
	 * values is a conflict between two signallers: the answer already waiting
	 * stands, the later value is refused and logged, so one signaller can never
	 * overwrite what another delivered (and the two answers are never mixed
	 * under one key).
	 *
	 * @param FlowRun $run The suspended run to wake.
	 * @param array $payload What the signaller wants the run to know.
	 *
	 * @return FlowRun|null The updated run, or null when it was not suspended.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-run-suspended-on-an-external-signal-must-be-reachable
	 */
	#[\Override]
	public function signal(FlowRun $run, array $payload = []): ?FlowRun {
		if ($run->getStatus() !== FlowRun::STATUS_SUSPENDED) {
			// A queued or running run has not asked for anything yet, and a
			// terminal one is past asking. Signalling either would either be
			// lost or would resurrect a finished run.
			return null;
		}

		$context = ($run->getContext() ?? []);
		$context[self::SIGNAL_CONTEXT_KEY] = $this->withWaitingSignal(run: $run, payload: $payload);

		$run->setContext($context);
		$run->setResumeAt(new DateTime());
		$run->setUpdated(new DateTime());

		return $this->stores->mapper->update($run);
	}//end signal()

	/**
	 * Two listeners on one event may each signal the same suspended run.
	 * The signal still waiting is kept and the new payload adds the keys it
	 * lacks. A key both set to different values is refused for the later
	 * signal (the waiting answer stands, and the conflict is logged), so the
	 * stored answer never mixes two signallers' values under one key; a
	 * consumed signal is removed by persistResult(), so nothing left over
	 * from an earlier question can reach here.
	 *
	 * @param FlowRun              $run     The suspended run.
	 * @param array<string, mixed> $payload What the new signaller wants the run to know.
	 *
	 * @return array<string, mixed> The signal to store.
	 */
	private function withWaitingSignal(FlowRun $run, array $payload): array {
		$waiting = (($run->getContext() ?? [])[self::SIGNAL_CONTEXT_KEY] ?? null);
		if (is_array($waiting) === false) {
			return $payload;
		}

		$this->warnOnConflicts(run: $run, keys: $this->conflictingKeys(waiting: $waiting, payload: $payload));

		return ($waiting + $payload);
	}//end withWaitingSignal()

	/**
	 * Log a second signal that answered an already-answered key differently; the first answer stands.
	 *
	 * @param FlowRun                $run  The run, for the conflict log.
	 * @param array<int, int|string> $keys The conflicting keys.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	private function warnOnConflicts(FlowRun $run, array $keys): void {
		if ($keys === []) {
			return;
		}

		$this->logger->warning(
			message: '[FlowRunService] A second signal on run ' . (string)$run->getUuid()
				. ' carried a different value for a key already answered; the first answer stands.',
			context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $run->getUuid(), 'keys' => $keys]
		);
	}//end warnOnConflicts()

	/**
	 * The keys a new signal answers differently from the answer already waiting.
	 *
	 * @param array<string, mixed> $waiting The answer already waiting.
	 * @param array<string, mixed> $payload The new signal.
	 *
	 * @return array<int, int|string> The conflicting keys, in payload order.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	private function conflictingKeys(array $waiting, array $payload): array {
		$conflicts = [];
		foreach ($payload as $key => $value) {
			if (array_key_exists($key, $waiting) === true && $waiting[$key] !== $value) {
				$conflicts[] = $key;
			}
		}

		return $conflicts;
	}//end conflictingKeys()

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
			return $this->failUnresolvableVersion(run: $pass->run);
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

		return $this->persistResult(run: $run, result: $result);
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

			return $this->failRun(run: $run, error: $error);
		}

		// The engine itself failing (rather than a step) is not something
		// the run should be left `running` for — that status would make it
		// look claimed by a worker forever.
		$this->logger->error(
			message: '[FlowRunService] Flow run failed outside the walk',
			context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $run->getUuid(), 'error' => $error->getMessage()]
		);

		return $this->failRun(run: $run, error: $error);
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
			$this->refreshSubjectItems(run: $run, subject: $subject);
		}

		$this->setRunning(run: $run);

		return $resuming;
	}//end markRunning()

	/**
	 * Record a run as failed with the error's message.
	 *
	 * @param FlowRun $run The run.
	 * @param Throwable $error What stopped it.
	 *
	 * @return FlowRun The updated run.
	 */
	private function failRun(FlowRun $run, Throwable $error): FlowRun {
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setError($error->getMessage());
		$run->setUpdated(new DateTime());

		return $this->stores->mapper->update($run);
	}//end failRun()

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
			return $this->failUnresolvableVersion(run: $run);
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
		$step = $this->stepById(pinned: $pinned->flow, nodeId: $nodeId);
		if ($step === null) {
			return $this->failMissingNode(run: $run, nodeId: $nodeId);
		}

		$this->setRunning(run: $run);
		$this->invokeNode(pinned: $pinned, step: $this->withCallerConfig(step: $step, config: $config));

		return $this->saveTouched(run: $run);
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
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems::fromSubject/normalise are stateless value normalisers.
	 */
	private function invokeNode(FlowRunPass $pinned, array $step): void {
		$run = $pinned->run;
		$items = FlowItems::fromSubject(subject: $pinned->subject);
		$guard = $this->guardFor(run: $run, flow: $pinned->flow);
		$context = $this->nodeContextFor(run: $run, guard: $guard);
		(new FlowRunEvents())->seed(context: $context, flow: $pinned->flow);
		$dispatcher = new RegistryStepDispatcher(registry: $this->walk->registry, guard: $guard, scope: $this->identityScope());
		$hop = new FlowNodeHop(nodeId: $this->nodeIdOf(run: $run), stepType: (string)($step['type'] ?? ''), startedAt: microtime(true));
		$call = new FlowNodeCallRun(run: $run, hop: $hop, context: $context, itemsIn: count($items));

		try {
			$output = FlowItems::normalise(value: $dispatcher->dispatch(step: $step, items: $items, context: $context));
			$this->completeNodeRun(call: $call, output: $output);
		} catch (Throwable $e) {
			$this->failNode(call: $call, error: $e);
		}
	}//end invokeNode()

	/**
	 * Mark a run running and save it.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return void
	 */
	private function setRunning(FlowRun $run): void {
		$run->setStatus(FlowRun::STATUS_RUNNING);
		$run->setUpdated(new DateTime());
		$this->stores->mapper->update($run);
	}//end setRunning()

	/**
	 * Stamp a run as updated now and save it.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return FlowRun The saved run.
	 */
	private function saveTouched(FlowRun $run): FlowRun {
		$run->setUpdated(new DateTime());

		return $this->stores->mapper->update($run);
	}//end saveTouched()

	/**
	 * Overlay the caller's config onto the published step, when the caller sent any.
	 *
	 * @param array<string, mixed> $step   The published step.
	 * @param array<string, mixed> $config The caller's config.
	 *
	 * @return array<string, mixed> The step to dispatch.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md
	 */
	private function withCallerConfig(array $step, array $config): array {
		if ($config === []) {
			return $step;
		}

		$step['config'] = array_merge(
			(array)($step['config'] ?? []),
			$this->callerConfigFor(stepType: (string)($step['type'] ?? ''), config: $config)
		);

		return $step;
	}//end withCallerConfig()

	/**
	 * Record a single-node run that did not complete: a suspension the
	 * single-node path cannot honour, or a thrown failure.
	 *
	 * @param FlowNodeCallRun $call  The run and the hop being recorded.
	 * @param Throwable       $error What the dispatch threw.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-run-node/spec.md
	 */
	private function failNode(FlowNodeCallRun $call, Throwable $error): void {
		if ($error instanceof FlowSuspension) {
			$this->failSuspendedNode(call: $call, suspension: $error);
			return;
		}

		$this->failThrownNode(call: $call, error: $error);
	}//end failNode()

	/**
	 * Find one step by id in a resolved graph's `nodes` list.
	 *
	 * @param array<string, mixed> $pinned The resolved (published) graph.
	 * @param string $nodeId The step id to find.
	 *
	 * @return array<string, mixed>|null The step, or null when no node carries that id.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md
	 */
	private function stepById(array $pinned, string $nodeId): ?array {
		foreach ((array)($pinned['nodes'] ?? []) as $candidate) {
			if ((string)($candidate['id'] ?? '') === $nodeId) {
				return $candidate;
			}
		}

		return null;
	}//end stepById()

	/**
	 * Keep only the caller's keys that the node declares it reads.
	 *
	 * The caller of a direct invocation may read the subject, which is not the
	 * same as being the flow's author: a key the node's own vocabulary
	 * ({@see IFlowNodeConfigKeys::configKeys()}, else the keys of its
	 * {@see IFlowNodeConfigForm}) does not list is one the author never meant
	 * to expose, so it never reaches the node. A node that declares neither
	 * takes nothing from the caller (fail closed): the published step's own
	 * config is all it runs with.
	 *
	 * @param string $stepType The published step's node type.
	 * @param array $config The caller's config.
	 *
	 * @return array The caller's config limited to the node's declared keys.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md#scenario-the-callers-config-reaches-the-node
	 */
	private function callerConfigFor(string $stepType, array $config): array {
		$node = $this->registeredNode(stepType: $stepType);
		if ($node === null) {
			return [];
		}

		$declared = $this->declaredConfigKeys(node: $node);
		if ($declared === null) {
			$this->logger->warning(
				message: '[FlowRunService] A direct-invoke caller sent config to a node that declares no config keys; it was ignored.',
				context: ['file' => __FILE__, 'line' => __LINE__, 'type' => $stepType, 'keys' => array_keys($config)]
			);

			return [];
		}

		return array_intersect_key($config, array_flip($declared));
	}//end callerConfigFor()

	/**
	 * The registered node of a step type, or null for a type the registry does not
	 * know: the dispatcher refuses an unknown type itself; nothing of the caller's reaches it.
	 *
	 * @param string $stepType The published step's node type.
	 *
	 * @return mixed The node, or null.
	 */
	private function registeredNode(string $stepType): mixed {
		try {
			return $this->walk->registry->get(type: $stepType);
		} catch (Throwable) {
			return null;
		}
	}//end registeredNode()

	/**
	 * The config keys a node declares, through either config interface.
	 *
	 * @param mixed $node The registered node.
	 *
	 * @return string[]|null The declared keys, or null when the node declares none.
	 */
	private function declaredConfigKeys(mixed $node): ?array {
		if ($node instanceof IFlowNodeConfigKeys) {
			return array_map(static fn ($key): string => (string)$key, $node->configKeys());
		}

		if ($node instanceof IFlowNodeConfigForm) {
			return array_map(
				static fn ($field): string => (string)(((array)$field)['key'] ?? ''),
				$node->configForm()
			);
		}

		return null;
	}//end declaredConfigKeys()

	/**
	 * Fail a run whose named node is not part of the graph it is pinned to.
	 *
	 * The node existed when the caller resolved it (moments ago, in the
	 * controller) but not in the PUBLISHED graph this run is pinned to — a
	 * race with a republish, or a caller naming a node id that lives only on
	 * the draft. Either way this is the run's problem to report, not a 500:
	 * the request was well-formed, the graph just moved.
	 *
	 * @param FlowRun $run The run to fail.
	 * @param string $nodeId The node id that could not be found.
	 *
	 * @return FlowRun The failed run.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md
	 */
	private function failMissingNode(FlowRun $run, string $nodeId): FlowRun {
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setError(sprintf(
			'Node "%s" is not part of the published graph this run is pinned to.',
			$nodeId
		));
		$run->setUpdated(new DateTime());

		return $this->stores->mapper->update($run);
	}//end failMissingNode()

	/**
	 * The log entry of a single node that completed, with the step's report when it filed one.
	 *
	 * @param FlowNodeCallRun   $call   The hop being recorded, the items in and the node context.
	 * @param array<int, mixed> $output What the node produced.
	 *
	 * @return array<string, mixed> The log entry.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md
	 */
	private function completedEntry(FlowNodeCallRun $call, array $output): array {
		$entry = $call->hop->logEntry(status: 'completed', detail: ['itemsIn' => $call->itemsIn, 'itemsOut' => count($output)]);

		$report = ($call->context[FlowStepReport::CONTEXT_KEY] ?? null);
		if ($report instanceof FlowStepReport === true) {
			$detail = $report->take();
			if ($detail !== []) {
				$entry['report'] = $detail;
			}
		}

		return $entry;
	}//end completedEntry()

	/**
	 * Record a single node that completed: its output, the completed status and its log entry.
	 *
	 * @param FlowNodeCallRun   $call   The run and the hop being recorded.
	 * @param array<int, mixed> $output What the node produced.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-run-node/spec.md
	 */
	private function completeNodeRun(FlowNodeCallRun $call, array $output): void {
		$entry = $this->completedEntry(call: $call, output: $output);
		$run = $call->run;
		$run->setItems($output);
		$run->setStatus(FlowRun::STATUS_COMPLETED);
		$run->setLog(array_merge(($run->getLog() ?? []), [$entry]));
		$this->stepHistory()->record(run: $run, entries: [$entry]);
	}//end completeNodeRun()

	/**
	 * Fail a run whose one node suspended — NOT SUPPORTED, deliberately, for
	 * now: this endpoint is a synchronous "run this and hand back the
	 * result" call — the contract the config-form-driven callers (a
	 * case-detail button) are built around. A node that suspends here has
	 * nothing to resume it: there is no graph position to wake into, only
	 * the one isolated hop this method ran. Reported as a clear failure
	 * rather than silently parking a run nothing will ever signal.
	 *
	 * @param FlowNodeCallRun $call       The run and the node that suspended, its type and start.
	 * @param FlowSuspension  $suspension What the node asked to wait for.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-run-node/spec.md
	 */
	private function failSuspendedNode(FlowNodeCallRun $call, FlowSuspension $suspension): void {
		$run = $call->run;
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setError(
			'This node suspended, which the direct-invoke endpoint does not '
			. 'support — it must complete synchronously: ' . $suspension->getMessage()
		);
		$run->setLog(array_merge(($run->getLog() ?? []), [$call->hop->logEntry(status: 'failed', detail: ['reason' => 'suspended-unsupported'])]));
	}//end failSuspendedNode()

	/**
	 * Fail a run whose one node threw.
	 *
	 * @param FlowNodeCallRun $call  The run and the node that threw, its type and start.
	 * @param Throwable       $error What the node threw.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-run-node/spec.md
	 */
	private function failThrownNode(FlowNodeCallRun $call, Throwable $error): void {
		$this->warnNodeFailed(call: $call, error: $error);

		$run = $call->run;
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setError($error->getMessage());
		$run->setLog(array_merge(($run->getLog() ?? []), [$call->hop->logEntry(status: 'failed', detail: ['error' => $error->getMessage()])]));
	}//end failThrownNode()

	/**
	 * Log a direct-invoked node that threw.
	 *
	 * @param FlowNodeCallRun $call  The run and the node that threw.
	 * @param Throwable       $error What the node threw.
	 *
	 * @return void
	 */
	private function warnNodeFailed(FlowNodeCallRun $call, Throwable $error): void {
		$this->logger->warning(
			message: '[FlowRunService] Direct-invoked node failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'run' => $call->run->getUuid(),
				'node' => $call->hop->nodeId,
				'error' => $error->getMessage(),
			]
		);
	}//end warnNodeFailed()

	/**
	 * Refresh the subject's fields on a resumed run's stored items, in place.
	 *
	 * Both stores are refreshed because both are read on resume: the flat
	 * `items` list feeds a legacy walk, and the per-place buffers are what
	 * {@see FlowItemPlacement::seedPlaceItems()} prefers — the check node that
	 * re-enters after a human answered reads ITS input place's buffer, and a
	 * refresh that missed it would leave the stale snapshot exactly where the
	 * branch decision is made.
	 *
	 * In place and before the walk's first persist, so the commit path — which
	 * re-reads the run row under its lock — sees the refreshed buffers too.
	 *
	 * A subjectless run, or one whose stored items never carried the subject,
	 * is untouched: {@see FlowSubjectItems::refreshSubjectProjection()} matches by
	 * identity and only ever touches the item that IS the subject.
	 *
	 * @param FlowRun $run The resumed run, mutated in place.
	 * @param object $subject The live subject, as the advancer just resolved it.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowSubjectItems::refreshSubjectProjection
	 * is a pure function on value shapes; a factory to call it would add a
	 * dependency to say the same thing.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	private function refreshSubjectItems(FlowRun $run, object $subject): void {
		$subjectUuid = trim((string)$run->getSubjectUuid());
		if ($subjectUuid === '') {
			return;
		}

		$live = new LiveSubject(subject: $subject, uuid: $subjectUuid);
		$run->setItems(FlowSubjectItems::refreshSubjectProjection(items: ($run->getItems() ?? []), subject: $live));

		$stored = $run->getPlaceItems();
		if (is_array($stored) === true && $stored !== []) {
			foreach ($stored as $place => $bucket) {
				$stored[$place] = FlowSubjectItems::refreshSubjectProjection(items: (array)$bucket, subject: $live);
			}

			$run->setPlaceItems($stored);
		}
	}//end refreshSubjectItems()

	/**
	 * Fail a run whose pinned version cannot be resolved.
	 *
	 * 🔴 FAIL, NEVER SUBSTITUTE. The version is gone — the flow was deleted,
	 * its app removed, or the row is absent. Promoting the run onto the newest
	 * published version would silently change what it does halfway through:
	 * its marking, its taken decisions and its log all belong to the version it
	 * started on. The message names the VERSION, which is what distinguishes it
	 * from "no app provides this flow" — the two want different fixes, and an
	 * operator has to be able to tell them apart.
	 *
	 * @param FlowRun $run The run to fail.
	 *
	 * @return FlowRun The failed run.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	private function failUnresolvableVersion(FlowRun $run): FlowRun {
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setError(sprintf(
			'Version %s of flow "%s" could not be resolved, so this run cannot continue. '
			. 'It has NOT been moved to another version.',
			(string)($run->getFlowVersion() ?? 'unknown'),
			(string)$run->getFlowId()
		));

		$this->stores->mapper->update($run);

		return $run;

	}//end failUnresolvableVersion()


	/**
	 * Write a completed walk back onto the run.
	 *
	 * @param FlowRun $run The run.
	 * @param array $result What the engine returned.
	 *
	 * @return FlowRun The updated run.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */


	/**
	 * Persist the flow's state with any copied writeOnly action input redacted.
	 *
	 * Flow state outlives the run and the request, and no key tells where an
	 * author put a value, so each value this run wrote that is a whole copy of
	 * a held secret (four or more characters) is replaced; values earlier runs
	 * stored, and the rest of the write, stand.
	 *
	 * The caller then persists the state ({@see FlowStateBinding::persist()}).
	 *
	 * @param array<string, mixed> $context   The run context, holding the state handle.
	 * @param mixed                $secretRef The run's inputsRef.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectActionSecrets is the request-scoped holder of writeOnly inputs.
	 */
	private function redactStateWrites(array $context, mixed $secretRef): void {
		$handle = ($context[FlowStateHandle::CONTEXT_KEY] ?? null);
		if ($handle instanceof FlowStateHandle && $handle->isDirty() === true) {
			// Only the values THIS run wrote, by the same whole-value rule as
			// the items: what earlier runs stored (cursors, timestamps) is
			// written back as it was loaded.
			foreach ($handle->writtenKeys() as $key) {
				$value    = $handle->get(key: $key);
				$redacted = (new ObjectActionSecrets())->redactCopies(data: $value, ref: $secretRef);
				if ($redacted !== $value) {
					$handle->set(key: $key, value: $redacted);
				}
			}
		}
	}//end redactStateWrites()

	/**
	 * The result with every writeOnly action input redacted.
	 *
	 * 🔴 A WRITEONLY ACTION INPUT NEVER REACHES STORAGE. The steps carry it in
	 * their items at `json.inputs.<name>` (the action-inputs node puts it there
	 * so later steps can read `{{inputs.pin}}`), and the log samples every
	 * step's items, so the log, the step rows, the final items and the error
	 * are redacted before the one place a walk's result is stored. By key,
	 * never by value: the context and the items carry the subject uuid and
	 * counters a resumed run reads, which a value match corrupts.
	 *
	 * @param array $result    The engine's result envelope.
	 * @param mixed $secretRef The run's inputsRef.
	 *
	 * @return array The envelope, with `log` and `items` always set.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectActionSecrets is the request-scoped holder of writeOnly inputs.
	 */
	private function withoutSecrets(array $result, mixed $secretRef): array {
		$result['log'] = (new ObjectActionSecrets())->redactLog(log: (array)($result['log'] ?? []), ref: $secretRef);
		$result['items'] = (new ObjectActionSecrets())->redactItems(items: (array)($result['items'] ?? []), ref: $secretRef);
		// Copies a later step made (`json.code` from `{{inputs.pin}}`): whole strings only.
		$result['log']   = (array)(new ObjectActionSecrets())->redactCopies(data: $result['log'], ref: $secretRef);
		$result['items'] = (array)(new ObjectActionSecrets())->redactCopies(data: $result['items'], ref: $secretRef);
		if (is_string($result['error'] ?? null) === true) {
			$result['error'] = (new ObjectActionSecrets())->redactText(text: $result['error'], ref: $secretRef);
		}

		return $result;
	}//end withoutSecrets()

	/**
	 * Write back what a walk produced.
	 *
	 * @param FlowRun $run The run to update.
	 * @param array $result The engine's result envelope.
	 *
	 * @return FlowRun The updated run.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectActionSecrets is the request-scoped holder of writeOnly inputs.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 * @spec openspec/specs/flow-heartbeat-recovery/spec.md#requirement-a-live-run-keeps-every-parked-nodes-resume-slot
	 */
	private function persistResult(FlowRun $run, array $result): FlowRun {
		$status = (string)($result['status'] ?? FlowRun::STATUS_FAILED);

		// A writeOnly action input never reaches storage ({@see self::withoutSecrets()}).
		$secretRef = $this->secretRefOf(result: $result);
		$result = $this->withoutSecrets(result: $result, secretRef: $secretRef);

		// Promote THIS segment's entries to step rows. Only the new entries —
		// `$result['log']`, not the merged log — or every resume would
		// re-record the whole history it had already written.
		$this->stepHistory()->record(run: $run, entries: $result['log']);

		$context = $this->storedContext(run: $run, result: $result);
		$this->applyResult(run: $run, result: $result);
		$run->setContext($context);
		$this->applyCorrelationKey(run: $run, secretRef: $secretRef);

		$persisted = $this->stores->mapper->update($run);

		$this->recordLastRun(run: $persisted, status: $status);

		return $persisted;
	}//end persistResult()

	/**
	 * The secret reference a walk's context carries, naming the writeOnly inputs to redact.
	 *
	 * @param array<string, mixed> $result The engine result.
	 *
	 * @return mixed The reference, or null when the walk carried no secrets.
	 */
	private function secretRefOf(array $result): mixed {
		return (((array)($result['context'] ?? []))[ObjectActionSecrets::CONTEXT_KEY] ?? null);
	}//end secretRefOf()

	/**
	 * The context a run row stores after a walk: the token serialised, flow state
	 * persisted to its own table and removed, resume slots kept per status, the
	 * consumed signal dropped, and copies of secrets redacted.
	 *
	 * @param FlowRun              $run    The run the walk belonged to.
	 * @param array<string, mixed> $result The engine result, its log and items already redacted.
	 *
	 * @return array<string, mixed> The context to store.
	 */
	private function storedContext(FlowRun $run, array $result): array {
		$secretRef = $this->secretRefOf(result: $result);

		// The token travels as an object so steps can write to it; the column
		// holds JSON. Serialising here — on the suspended path as much as the
		// terminal ones — is what makes "pause and continue later" keep the
		// values the run had already gathered.
		$context = $this->withSerialisedToken(context: (array)($result['context'] ?? []));

		// Flow state persists to its OWN table and is then removed from the
		// run's context. Two reasons it must not be written into the context
		// JSON alongside the token:
		//
		// - it would be a per-run COPY of flow-level state, and a resumed run
		// would restore a stale snapshot over whatever later runs had
		// written
		// - a slot table or a cursor would be duplicated into every run row
		// the flow ever produces
		//
		// Only written when a node actually changed something: a flow that
		// merely READS its state should not touch the row on every tick, and a
		// five-minute schedule makes that difference thousands of writes a week.
		$this->redactStateWrites(context: $context, secretRef: $secretRef);
		// A dry run leaves the flow's state as it found it, so the real run after it starts where this one did.
		if ((new FlowRunMode())->of(context: $context) !== FlowRunMode::DRY_RUN) {
			$this->flowState()->persist(run: $run, context: $context);
		}

		$context = $this->withoutLiveEntries(context: $context);

		$this->keepResumeSlots(context: $context, status: (string)($result['status'] ?? FlowRun::STATUS_FAILED));

		// A signal is consumed by the walk it woke. Kept, it would still be
		// sitting there the NEXT time this run suspends on a signal, and that
		// node would resume immediately on an answer to somebody else's
		// question — a flow with two approval steps would auto-approve the
		// second one the moment the first was granted.
		unset($context[self::SIGNAL_CONTEXT_KEY]);

		return (array)(new ObjectActionSecrets())->redactCopies(data: $context, ref: $secretRef);
	}//end storedContext()

	/**
	 * Copy a walk's outcome onto its run: status, items, the appended log, the
	 * error and, while suspended, when to wake.
	 *
	 * @param FlowRun              $run    The run, mutated in place.
	 * @param array<string, mixed> $result The engine result, already redacted.
	 *
	 * @return void
	 */
	private function applyResult(FlowRun $run, array $result): void {
		$status = (string)($result['status'] ?? FlowRun::STATUS_FAILED);
		$run->setStatus($status);
		$run->setItems($result['items']);
		// The log is appended, not replaced: a resumed run's history is the
		// whole run, not just the segment since it last woke up.
		$run->setLog(array_merge(($run->getLog() ?? []), $result['log']));
		$run->setError(($result['error'] ?? null));
		$run->setUpdated(new DateTime());
		$run->setResumeAt($this->resumeAtFor(result: $result, status: $status));
	}//end applyResult()

	/**
	 * The correlation key mirrors `resumeAt`: meaningful only while suspended,
	 * cleared on every other outcome so a finished run can never be the addressee
	 * of a business-key signal (design D-7).
	 *
	 * @param FlowRun $run       The run, its status and stored context already set; mutated in place.
	 * @param mixed   $secretRef The walk's secret reference.
	 *
	 * @return void
	 */
	private function applyCorrelationKey(FlowRun $run, mixed $secretRef): void {
		$suspended = ($run->getStatus() === FlowRun::STATUS_SUSPENDED);
		$correlationKey = $this->correlationKeyFrom(context: (array)$run->getContext(), suspended: $suspended);
		$run->setCorrelationKey((new ObjectActionSecrets())->redactCopies(data: $correlationKey, ref: $secretRef));
	}//end applyCorrelationKey()

	/**
	 * The context with its token serialised: the token travels as an object, the column holds JSON.
	 *
	 * @param array<string, mixed> $context The walk's context.
	 *
	 * @return array<string, mixed> The context.
	 */
	private function withSerialisedToken(array $context): array {
		if (isset($context[FlowToken::CONTEXT_KEY]) === true && $context[FlowToken::CONTEXT_KEY] instanceof FlowToken === true) {
			$context[FlowToken::CONTEXT_KEY] = $context[FlowToken::CONTEXT_KEY]->jsonSerialize();
		}

		return $context;
	}//end withSerialisedToken()

	/**
	 * The context without the live collaborators and views a walk carries, which are not run data.
	 *
	 * - the flow state handle: flow state persists to its own table, see persistResult()
	 * - the run guard: a live collaborator. Left in, it would be serialised into the
	 * run's context column as a meaningless object and handed back to a resumed run
	 * as something that no longer beats
	 * - the per-node resume view the dispatcher scopes for whichever node ran last:
	 * rebuilt on every dispatch, and persisting it would write one arbitrary node's
	 * slot into the run under a key every other node also reads from
	 *
	 * @param array<string, mixed> $context The walk's context.
	 *
	 * @return array<string, mixed> The context.
	 */
	private function withoutLiveEntries(array $context): array {
		unset($context[FlowStateHandle::CONTEXT_KEY], $context[FlowRunGuard::CONTEXT_KEY], $context[FlowNodeResumeState::CONTEXT_KEY]);

		return $context;
	}//end withoutLiveEntries()

	/**
	 * When a run resumes: only meaningful while suspended. Clearing it on every
	 * other outcome stops a completed run from being picked up by the due-runs
	 * query on its next pass.
	 *
	 * @param array  $result The engine's result envelope.
	 * @param string $status The run's new status.
	 *
	 * @return mixed The resume time, or null.
	 */
	private function resumeAtFor(array $result, string $status): mixed {
		if ($status !== FlowRun::STATUS_SUSPENDED) {
			return null;
		}

		return ($result['resumeAt'] ?? null);
	}//end resumeAtFor()

	/**
	 * Fold the walk's per-node resume slots back into the storable context.
	 *
	 * 🔴 LIVE, NOT SUSPENDED. The rule used to be "only a suspended run has
	 * anywhere to continue from", which quietly conflated NOT-SUSPENDED with
	 * TERMINAL. A pass legitimately ends `queued` while a node parked in an
	 * EARLIER pass is still waiting: the in-request advance of one branch
	 * finalises `queued` whenever a sibling has enabled work, and a claim
	 * refused on contention does the same. Dropping the slots there costs a
	 * task-waiting node the uuid of the task it is waiting on — and that loss
	 * IS the heartbeat wedge. The node's next wake finds an empty slot, so
	 * (correctly, by its own idempotency guard) it asks again; from then on
	 * the ORIGINAL task's completion can never address the node's slot, its
	 * signal is refused against the new slot's recorded assignee, and the run
	 * re-suspends on its heartbeat forever while a duplicate task sits in
	 * somebody's inbox.
	 *
	 * A terminal run still drops them, for the reason it always did: anything
	 * still held belongs to a node the run never came back to.
	 *
	 * @param array<string, mixed> $context The context being persisted, modified in place.
	 * @param string $status The status the walk ended in.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-heartbeat-recovery/spec.md#requirement-a-live-run-keeps-every-parked-nodes-resume-slot
	 */
	private function keepResumeSlots(array &$context, string $status): void {
		$resumeState = ($context[FlowResumeState::CONTEXT_KEY] ?? null);
		unset($context[FlowResumeState::CONTEXT_KEY]);

		if ($resumeState instanceof FlowResumeState === false) {
			return;
		}

		$storable = $resumeState->storableWhen(live: (in_array($status, FlowRun::TERMINAL, true) === false));
		if ($storable !== null) {
			$context[FlowResumeState::CONTEXT_KEY] = $storable;
		}

	}//end keepResumeSlots()

	/**
	 * The correlation key a suspended run can be addressed by, or null.
	 *
	 * Read off the STORED resume-state slots the walk left behind: an
	 * await-signal step that declared a `correlationKey` resolved it at
	 * suspension and stamped it into its node slot. Copying it onto the
	 * run's indexed column here is what makes delivery an index lookup
	 * instead of a JSON scan (flow-approval-consolidation design D-7). The
	 * first non-empty key wins; a run holding two suspended await steps with
	 * keys is addressed by the earlier node's key.
	 *
	 * @param array<string, mixed> $context The context as it will be persisted.
	 * @param bool $suspended Whether the run is suspending.
	 *
	 * @return string|null The key, or null when not suspended or none is set.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-the-signal-node-keeps-machine-to-machine-work-and-gains-a-correlation-key
	 */
	private function correlationKeyFrom(array $context, bool $suspended): ?string {
		if ($suspended === false) {
			return null;
		}

		return $this->firstCorrelationKey(byNode: ($context[FlowResumeState::CONTEXT_KEY] ?? null));
	}//end correlationKeyFrom()

	/**
	 * The first non-blank correlation key among the stored resume slots.
	 *
	 * @param mixed $byNode The stored resume slots, keyed by node.
	 *
	 * @return string|null The key, or null when no slot carries one.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	private function firstCorrelationKey(mixed $byNode): ?string {
		if (is_array($byNode) === false) {
			return null;
		}

		foreach ($byNode as $slot) {
			$key = $this->slotCorrelationKey(slot: $slot);
			if ($key !== '') {
				return $key;
			}
		}

		return null;
	}//end firstCorrelationKey()

	/**
	 * One resume slot's trimmed correlation key; empty for a malformed slot.
	 *
	 * @param mixed $slot The stored slot.
	 *
	 * @return string The key, or '' when the slot carries none.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	private function slotCorrelationKey(mixed $slot): string {
		if (is_array($slot) === false) {
			return '';
		}

		return trim((string)($slot['correlationKey'] ?? ''));
	}//end slotCorrelationKey()

	/**
	 * Copy a finished run's outcome onto its flow.
	 *
	 * On a TERMINAL state only. A queued or running run has no outcome yet, and
	 * a suspended one is mid-flight — writing any of those would make the flow
	 * list answer "how did it last go?" with "it hasn't finished", which is a
	 * different question. A suspended run that later completes writes here on
	 * that completion, so nothing is lost by waiting.
	 *
	 * Failure to write is logged and swallowed: this is a reporting
	 * convenience, and losing it must never turn a completed run into a failed
	 * one.
	 *
	 * @param FlowRun $run The run that just reached a terminal state.
	 * @param string $status That terminal status.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function recordLastRun(FlowRun $run, string $status): void {
		$flowId = trim((string)$run->getFlowId());
		if (in_array($status, self::LAST_RUN_STATUSES, true) === false || $flowId === '') {
			return;
		}

		try {
			$this->writeLastRun(run: $run, status: $status);
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[FlowRunService] Could not record the last run on its flow: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => $flowId]
			);
		}//end try

	}//end recordLastRun()

	/**
	 * Write a run's uuid, status, message and time onto its flow.
	 *
	 * @param FlowRun $run    The run that just reached a terminal state, with a flow id.
	 * @param string  $status That terminal status.
	 *
	 * @return void
	 *
	 * @throws Throwable When the flow cannot be read or written.
	 */
	private function writeLastRun(FlowRun $run, string $status): void {
		$mapper = $this->container->get('OCA\OpenRegister\Db\FlowMapper');
		$flow = $mapper->findByUuid(trim((string)$run->getFlowId()));

		$flow->setLastRunUuid($run->getUuid());
		$flow->setLastRunStatus($status);
		$flow->setLastRunMessage($run->getError());
		$flow->setLastRunAt(new DateTime());

		$mapper->update($flow);
	}//end writeLastRun()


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
