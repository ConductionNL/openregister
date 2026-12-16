<?php

/**
 * The bridge between the graph and the task service, in both directions.
 *
 * FORWARD: the user-task node hands over what it wants asked and this class
 * turns it into ONE task through {@see TaskService::create()}, stamped with the
 * run and node that raised it. It validates nothing about the task itself; that
 * is the task builder's boundary and re-doing it here would be a second copy of
 * the vocabulary.
 *
 * BACKWARD: when a task the graph raised reaches a terminal state, this class
 * wakes the run (D-2: the answer is in the task row, not in transit; the
 * signal carries the task's outcome bag so it cannot erase what another
 * listener on the same event signalled) and spends the node's `advance` budget by
 * calling the SAME advance path the worker and a synchronous run use
 * ({@see FlowRunAdvancer::advance()}). There is no second walk implementation:
 * the budget travels as a per-walk ceiling on the run context and the engine's
 * own loop counter honours it (D-5).
 *
 * The advancer is resolved through the container rather than injected, for the
 * reason {@see FlowRunVersionPin} gives: the node depends on this class, the
 * registry constructs the node, and the run service holds the registry. An
 * injected advancer would close that loop at construction time.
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
 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-user-task-step-creates-exactly-one-task-and-suspends-the-run
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunLookupInterface;
use OCA\OpenRegister\Db\FlowStreamMapperInterface;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Task\TaskServiceInterface;
use OCA\OpenRegister\Service\Task\TaskState;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;

/**
 * Creates the node's task, reads it back, and continues the run it parked.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) TaskState is a stateless published
 * vocabulary and FlowAdvanceBudget a value object with named constructors;
 * calling either statically is the design, an instance would be a second copy.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) This class IS the coupling
 * point between the task layer (service, entity, state vocabulary) and the run
 * layer (run, mapper, service, advancer, engine constant, resume state). Every
 * name it imports is one side or the other; splitting it would put the two
 * halves of "a task the graph raised" in two files that must agree.
 */
class FlowTaskBridge implements FlowTaskBridgeInterface {

	/**
	 * Resume-slot key holding the created task's uuid.
	 *
	 * @var string
	 */
	public const SLOT_TASK_UUID = 'taskUuid';

	/**
	 * Resume-slot key holding when the task was created. Written ONCE.
	 *
	 * @var string
	 */
	public const SLOT_ASKED_AT = 'askedAt';

	/**
	 * Resume-slot key holding the node's stored `advance` budget.
	 *
	 * @var string
	 */
	public const SLOT_ADVANCE = 'advance';

	/**
	 * Prefix of the actor a propagation records itself as.
	 *
	 * @var string
	 */
	public const ACTOR_PREFIX = 'flow-run:';

	/**
	 * Constructor.
	 *
	 * @param TaskServiceInterface $tasks The task lifecycle.
	 * @param FlowRunLookupInterface $runs Reads the run for its version pin, and to wake it.
	 * @param ContainerInterface $container Lazily resolves the run service and advancer.
	 * @param LoggerInterface $logger Diagnostics.
	 */
	public function __construct(
		private readonly TaskServiceInterface $tasks,
		private readonly FlowRunLookupInterface $runs,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Create the one task a user-task node asks for.
	 *
	 * Provenance is stamped HERE, not left to the node's config: `runUuid` and
	 * `nodeId` are what cancellation propagation and the completion listener
	 * find the task by, and `definitionVersion` is the run's pin, so a
	 * `nodeId` recorded on the task keeps pointing into the graph the run is
	 * actually walking.
	 *
	 * When the node names a routing strategy and no direct assignee, the task
	 * is OFFERED after creation so the strategy resolves now rather than at
	 * the first claim. Offer is the requester's verb and refuses an assigned
	 * task, both of which hold here by construction: the requester IS the
	 * actor, and a task with a direct assignee is created active and never
	 * offered.
	 *
	 * @param array<string, mixed> $data    The task fields the node assembled.
	 * @param string               $runUuid The run raising the task.
	 * @param string               $nodeId  The node raising it.
	 * @param string|null          $actor   The run's acting identity; the task's requester.
	 *
	 * @return Task The persisted task.
	 *
	 * @throws \OCA\OpenRegister\Exception\TaskValidationException When the task builder refuses a value.
	 * @throws \OCA\OpenRegister\Exception\TaskAccessDeniedException Without an acting identity.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-user-task-step-creates-exactly-one-task-and-suspends-the-run
	 */
	public function createTask(array $data, string $runUuid, string $nodeId, ?string $actor): Task {
		return $this->create(request: new FlowTaskRequest(data: $data, runUuid: $runUuid, nodeId: $nodeId, actor: $actor));
	}//end createTask()

	/**
	 * Create the task through the trusted intake, then route it.
	 *
	 * @param FlowTaskRequest $request The task fields, and the run, node and identity raising it.
	 *
	 * @return Task The created task.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-user-task-step-creates-exactly-one-task-and-suspends-the-run
	 */
	private function create(FlowTaskRequest $request): Task {
		// The TRUSTED intake, not the HTTP one: `create()` pins the requester
		// to the caller and refuses anything an ordinary user may not write,
		// because it answers a request body. This payload was assembled by a
		// node from a saved definition and is stamped with the run's owner as
		// requester, which is the fact the node knows and a browser does not.
		$task = $this->tasks->import(data: $this->stamped(request: $request), actor: $request->actor);

		return $this->routed(task: $task, request: $request);
	}//end create()

	/**
	 * The node's task fields, stamped with the run, the node, the requester and the version pin.
	 *
	 * @param FlowTaskRequest $request The request.
	 *
	 * @return array<string, mixed> The fields to import.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-user-task-step-creates-exactly-one-task-and-suspends-the-run
	 */
	private function stamped(FlowTaskRequest $request): array {
		$run = $this->runOf(runUuid: $request->runUuid);

		$data = $request->data;
		$data['runUuid'] = $request->runUuid;
		$data['nodeId'] = $request->nodeId;
		$data['requester'] = ($data['requester'] ?? $request->actor);
		$data['definitionVersion'] = $run?->getFlowVersion();

		// The task belongs to the run's organisation. Without it the task
		// falls outside every organisation-scoped count (the progress report).
		if ((string)($data['organisation'] ?? '') === '' && (string)($run?->getOrganisation() ?? '') !== '') {
			$data['organisation'] = $run->getOrganisation();
		}

		return $data;
	}//end stamped()

	/**
	 * The task, offered to its pool when it names a routing strategy and no direct assignee.
	 *
	 * @param Task            $task    The imported task.
	 * @param FlowTaskRequest $request The request it was imported from.
	 *
	 * @return Task The task as it now stands.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-user-task-step-creates-exactly-one-task-and-suspends-the-run
	 */
	private function routed(Task $task, FlowTaskRequest $request): Task {
		$strategy = trim((string)($request->data['routingStrategy'] ?? ''));
		if ($strategy === '' || trim((string)($request->data['assignee'] ?? '')) !== '') {
			return $task;
		}

		return $this->tasks->offer(
			ref: new TaskActorRef(uuid: (string)$task->getUuid(), actor: $request->actor),
			pool: [
				'routingStrategy' => $strategy,
				'routingFallback' => ($request->data['routingFallback'] ?? null),
			],
		);
	}//end routed()

	/**
	 * Record a fact about a task the graph raised, in its audit, without
	 * moving it: the portal-task node records the party role it matched and
	 * the reference it froze. Delegates to the task service, which owns the
	 * audit's shape.
	 *
	 * @param TaskAuditEntry $entry The task, the action, the acting identity and what is recorded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-the-matched-party-comes-from-the-case-and-is-frozen-at-creation
	 */
	public function record(TaskAuditEntry $entry): void {
		$this->tasks->record(entry: $entry);
	}//end record()

	/**
	 * Record that a heartbeat, not the completion's signal, delivered a
	 * terminal task's answer to its run.
	 *
	 * The heartbeat exists precisely to recover a missed wake — a completion
	 * whose signal was refused (the assignee guard, a group that did not exist
	 * yet) or lost. When it does recover one, the audit must say so: the
	 * guarded signal seam records a refusal, and without this entry the trail
	 * ends there, reading as though the answer never reached the run at all.
	 * Attributed to whoever completed the task, because the fact being
	 * recorded is THEIR answer arriving — late, by poll — not the cron job's.
	 *
	 * Best-effort by design: the recovery itself is the node applying the
	 * outcome, and a failure to write the audit row must never turn a
	 * recovered run back into a wedged one.
	 *
	 * @param Task $task The terminal task whose outcome the heartbeat applied.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-heartbeat-recovery/spec.md#requirement-a-heartbeat-recovered-delivery-is-recorded-on-the-tasks-audit
	 */
	public function recordHeartbeatRecovery(Task $task): void {
		try {
			$this->tasks->record(entry: self::heartbeatRecoveryEntry(task: $task));
			$this->logHeartbeatRecovered(task: $task);
		} catch (Throwable $failure) {
			$this->logger->warning(
				message: '[FlowTaskBridge] Could not record a heartbeat recovery on task ' . $task->getUuid()
					. '; the outcome itself was applied: ' . $failure->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'run' => (string)$task->getRunUuid()]
			);
		}//end try
	}//end recordHeartbeatRecovery()

	/**
	 * Log that the heartbeat recovered a task's missed completion signal.
	 *
	 * @param Task $task The recovered task.
	 *
	 * @return void
	 */
	private function logHeartbeatRecovered(Task $task): void {
		$this->logger->info(
			message: '[FlowTaskBridge] Heartbeat recovered a missed completion signal',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'task' => (string)$task->getUuid(),
				'run' => (string)$task->getRunUuid(),
				'node' => (string)$task->getNodeId(),
				'completedBy' => (string)($task->getCompletedBy() ?? ''),
			]
		);
	}//end logHeartbeatRecovered()

	/**
	 * The audit row saying the heartbeat, not the completion signal, delivered a task's outcome.
	 * Attributed to whoever completed the task.
	 *
	 * @param Task $task The terminal task whose outcome the heartbeat applied.
	 *
	 * @return TaskAuditEntry The audit row.
	 *
	 * @spec openspec/specs/flow-heartbeat-recovery/spec.md#requirement-a-heartbeat-recovered-delivery-is-recorded-on-the-tasks-audit
	 */
	private static function heartbeatRecoveryEntry(Task $task): TaskAuditEntry {
		return new TaskAuditEntry(
			uuid: (string)$task->getUuid(),
			action: 'heartbeat-recovered',
			actor: $task->getCompletedBy(),
			reason: sprintf(
				'The completion signal never reached run %s; the heartbeat re-read this task and applied its outcome.',
				(string)$task->getRunUuid()
			)
		);
	}//end heartbeatRecoveryEntry()

	/**
	 * The task a node's resume slot points at, or null when it is gone.
	 *
	 * @param string $uuid The task uuid held in the slot.
	 *
	 * @return Task|null The task, or null when no row carries that uuid.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-run-continues-on-task-terminality-never-on-a-nudge
	 */
	public function taskOrNull(string $uuid): ?Task {
		try {
			return $this->tasks->get(uuid: $uuid);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end taskOrNull()

	/**
	 * What a terminal task tells the steps downstream.
	 *
	 * A fixed bag rather than the task row: the row is fifty columns of which
	 * a Switch needs six, and a delegated approval must be routable as
	 * "approved by the deputy under mandate X", which is a different fact from
	 * "approved by the manager". `decided` is what separates a person's
	 * decision from a task that merely ENDED (terminated, expired, waived):
	 * both are terminal, only one is an answer, and collapsing them would let
	 * an expired approval read as an approval (D-6).
	 *
	 * 🔴 `answers` IS PART OF THE BAG, and was not. A step may declare a form;
	 * the values are validated against the subject schema and written to
	 * `task.responses`. Every hop of that had a test — the declaration is
	 * refused if it names a field the schema lacks, the form is rendered, the
	 * values are validated on completion, the row is stored. None of them
	 * asked whether a LATER STEP could read the value, and none could: this
	 * bag omitted the key while {@see PortalTaskNode} has placed one since it
	 * was written. So every answer a person typed into a user-task form was
	 * collected and then discarded.
	 *
	 * Placed HERE rather than in each node, so the two callers cannot drift
	 * apart again — the asymmetry was the whole defect.
	 *
	 * ALWAYS PRESENT, sometimes empty. A missing key would make a downstream
	 * `answers.reason` fail one way when the performer skipped the form and
	 * another way when the step declared none, which teaches every author to
	 * write two guards for one question.
	 *
	 * @param Task $task The terminal task.
	 *
	 * @return array<string, mixed> The outcome bag.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-outcome-is-written-onto-every-item-not-only-onto-the-run
	 */
	public static function outcomeBagFor(Task $task): array {
		$state = (string)$task->getState();
		$decided = ($state === Task::STATE_COMPLETED);
		$outcome = self::shownOutcome(task: $task);

		return [
			'taskUuid' => $task->getUuid(),
			'state' => $state,
			'decided' => $decided,
			'outcome' => $outcome,
			'rejected' => ($decided === true && TaskState::isRejectingOutcome(outcome: $outcome) === true),
			'comment' => $task->getComment(),
			'result' => $task->getResultText(),
			'answers' => ($task->getResponses() ?? []),
		] + self::completionFields(task: $task);
	}//end outcomeBagFor()

	/**
	 * The task's outcome; an undecided task without one shows its state instead.
	 *
	 * @param Task $task The task.
	 *
	 * @return string|null The outcome.
	 */
	private static function shownOutcome(Task $task): ?string {
		$state = (string)$task->getState();
		$outcome = $task->getOutcome();
		if ($state !== Task::STATE_COMPLETED && ($outcome === null || trim($outcome) === '')) {
			return $state;
		}

		return $outcome;
	}//end shownOutcome()

	/**
	 * Who completed the task, when, and on whose behalf.
	 *
	 * @param Task $task The task.
	 *
	 * @return array<string, mixed> The completion fields of the outcome bag.
	 */
	private static function completionFields(Task $task): array {
		return [
			'completedBy' => $task->getCompletedBy(),
			'completedAt' => $task->getCompletedAt()?->format('c'),
			'performerType' => $task->getPerformerType(),
			'assignee' => $task->getAssignee(),
			'onBehalfOf' => $task->getOnBehalfOf(),
			'mandate' => $task->getMandate(),
		];
	}//end completionFields()

	/**
	 * A task the graph raised has ended: wake its run and spend the budget.
	 *
	 * Three steps, each of which may legitimately do nothing:
	 *
	 * 1. `signal()` with the task's outcome bag parks the run as due. It used
	 *    to send an empty payload, and `signal()` assigns the payload outright,
	 *    so a second listener's payload (dossiq's ask step sends who answered)
	 *    was erased whenever this one ran last. The bag carries the same
	 *    fields the items get, `completedBy` included. Null means the
	 *    run is not suspended: it is mid-walk (and will read the task itself)
	 *    or already terminal. Nothing more to do.
	 * 2. The node's stored budget decides whether to go on. Zero returns here,
	 *    which is exactly the behaviour `signal()` had before this existed.
	 * 3. `N` and `"all"` continue THE STREAM PARKED ON THE NODE, in this
	 *    request, through {@see FlowRunAdvancer::advanceStream()}: the budget
	 *    follows the token (flow-parallel-streams), so siblings are untouched,
	 *    the per-firing oversight gate and the run-wide ceiling still apply,
	 *    and a throw is logged and swallowed. The task is committed and the
	 *    run is due, so the worker's next pass is the unoptimised fallback
	 *    (D-5). A run whose stream rows predate the node (no stream stands
	 *    on it) takes the same fallback.
	 *
	 * @param Task $task The task as persisted in its terminal state.
	 *
	 * @return FlowRun|null The run after this call, or null when it was not suspended.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-advance-budget-says-how-far-a-completion-may-push-the-run
	 */
	#[\Override]
	public function continueRun(Task $task): ?FlowRun {
		$run = $this->suspendedRunOf(task: $task);
		if ($run === null) {
			return null;
		}

		$runService = $this->container->get(FlowRunServiceInterface::class);
		$woken = $runService->signal(run: $run, payload: self::outcomeBagFor(task: $task));
		if ($woken === null) {
			return null;
		}

		return $this->advanceInRequest(task: $task, woken: $woken);
	}//end continueRun()

	/**
	 * The run a terminal task names, or null when it names none or the run no longer exists.
	 *
	 * @param Task $task The task as persisted in its terminal state.
	 *
	 * @return FlowRun|null The run, or null.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-run-continues-on-task-terminality-never-on-a-nudge
	 */
	private function suspendedRunOf(Task $task): ?FlowRun {
		$runUuid = trim((string)$task->getRunUuid());
		if ($runUuid === '') {
			return null;
		}

		try {
			return $this->runs->findByUuid(uuid: $runUuid);
		} catch (DoesNotExistException) {
			$this->logger->warning(
				message: '[FlowTaskBridge] Task ' . $task->getUuid() . ' names run ' . $runUuid . ', which no longer exists.',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);

			return null;
		}
	}//end suspendedRunOf()

	/**
	 * Continue the stream parked on the task's node in this request, as far as the node's budget
	 * allows. Every way this cannot happen returns the woken run, which is due for the worker.
	 *
	 * @param Task    $task  The task as persisted in its terminal state.
	 * @param FlowRun $woken The run the completion signal woke.
	 *
	 * @return FlowRun The run after this call.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-advance-budget-says-how-far-a-completion-may-push-the-run
	 */
	private function advanceInRequest(Task $task, FlowRun $woken): FlowRun {
		$target = $this->advanceTarget(task: $task, woken: $woken);
		if ($target === null) {
			return $woken;
		}

		try {
			return $this->container->get(FlowRunAdvancer::class)->advanceStream(
				run: $woken,
				streamId: $target['streamId'],
				budget: $target['firings']
			);
		} catch (Throwable $failure) {
			// The budget is an optimisation. Its failure mode is the default:
			// the completion is committed, the run is due, the worker will
			// advance it. Nothing is lost except the latency saving.
			$this->warnInRequestFailed(task: $task, failure: $failure);

			return $woken;
		}//end try
	}//end advanceInRequest()

	/**
	 * What to advance in this request: the stream parked on the task's node and the firings
	 * its budget allows, when the node's budget asks for an in-request advance at all.
	 *
	 * @param Task    $task  The task as persisted in its terminal state.
	 * @param FlowRun $woken The run, woken by the completion.
	 *
	 * @return array{streamId: string, firings: int|string}|null The target, or null to leave the run to the worker.
	 */
	private function advanceTarget(Task $task, FlowRun $woken): ?array {
		$budget = $this->budgetFor(run: $woken, nodeId: (string)$task->getNodeId());
		if ($budget->advancesInRequest() === false) {
			return null;
		}

		$streamId = $this->streamParkedOnTaskNode(task: $task);
		if ($streamId === null) {
			return null;
		}

		return ['streamId' => $streamId, 'firings' => self::firingsFor(budget: $budget)];
	}//end advanceTarget()

	/**
	 * Log a failed in-request continuation; the task stays completed and the worker takes over.
	 *
	 * @param Task      $task    The task.
	 * @param Throwable $failure What the advance threw.
	 *
	 * @return void
	 */
	private function warnInRequestFailed(Task $task, Throwable $failure): void {
		$this->logger->warning(
			message: '[FlowTaskBridge] In-request continuation of run ' . trim((string)$task->getRunUuid())
				. ' failed; the task stays completed and the worker takes over: ' . $failure->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'task' => $task->getUuid()]
		);
	}//end warnInRequestFailed()

	/**
	 * The live stream parked on the task's node, or null (logged) when none stands there: a run
	 * whose stream rows predate the node is left due for the worker.
	 *
	 * @param Task $task The task as persisted in its terminal state.
	 *
	 * @return string|null The stream id, or null.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-advance-budget-says-how-far-a-completion-may-push-the-run
	 */
	private function streamParkedOnTaskNode(Task $task): ?string {
		$runUuid = trim((string)$task->getRunUuid());
		$nodeId = (string)$task->getNodeId();
		$streamId = $this->streamParkedOn(runUuid: $runUuid, nodeId: $nodeId);
		if ($streamId === null) {
			$this->logger->info(
				message: '[FlowTaskBridge] No stream of run ' . $runUuid . ' stands on node ' . $nodeId
					. '; the run is due and the worker continues it.',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}

		return $streamId;
	}//end streamParkedOnTaskNode()

	/**
	 * The firings a budget allows. The node's own re-entry is the first firing of the resumed
	 * stream and is the completion LANDING, not the run being pushed: `N` transitions past the
	 * node is therefore N + 1 firings; "all" is passed through.
	 *
	 * @param FlowAdvanceBudget $budget The node's budget.
	 *
	 * @return int|string The firings, or the stored unlimited value.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-advance-budget-says-how-far-a-completion-may-push-the-run
	 */
	private static function firingsFor(FlowAdvanceBudget $budget): int|string {
		if ($budget->isUnlimited() === true) {
			return $budget->toStored();
		}

		return ((int)$budget->transitions() + 1);
	}//end firingsFor()

	/**
	 * The live stream whose token stands on a node's input place, if any.
	 *
	 * A node's shared input place IS its id ({@see FlowGraph::inPlace()}), and
	 * a stream that parked on a user-task node was parked with that place. A
	 * join's per-edge places start with the id and the join marker. Null when
	 * no non-terminal stream stands there: a run whose streams predate the
	 * node, or a marking the stream layer never saw.
	 *
	 * @param string $runUuid The run.
	 * @param string $nodeId The node the task belongs to.
	 *
	 * @return string|null The stream id, or null.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-advance-budget-says-how-far-a-completion-may-push-the-run
	 */
	private function streamParkedOn(string $runUuid, string $nodeId): ?string {
		if ($nodeId === '') {
			return null;
		}

		$streams = $this->streamsOfRun(runUuid: $runUuid);
		if ($streams === null) {
			return null;
		}

		return self::liveStreamOn(streams: $streams, nodeId: $nodeId);
	}//end streamParkedOn()

	/**
	 * The run's streams, or null (logged) when the stream layer is not available.
	 *
	 * @param string $runUuid The run.
	 *
	 * @return array|null The streams.
	 */
	private function streamsOfRun(string $runUuid): ?array {
		try {
			return $this->container->get(FlowStreamMapperInterface::class)->findByRun(runUuid: $runUuid);
		} catch (Throwable $unavailable) {
			$this->logger->debug(
				message: '[FlowTaskBridge] The stream layer is not available: ' . $unavailable->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);

			return null;
		}
	}//end streamsOfRun()

	/**
	 * The id of the first live stream standing on the node or on one of its joins.
	 *
	 * @param array  $streams The run's streams.
	 * @param string $nodeId  The node.
	 *
	 * @return string|null The stream id, or null when none stands there.
	 */
	private static function liveStreamOn(array $streams, string $nodeId): ?string {
		$joinPrefix = $nodeId . FlowGraph::PLACE_JOIN;
		foreach ($streams as $stream) {
			if ($stream->isTerminal() === true) {
				continue;
			}

			$place = (string)$stream->getPlace();
			if ($place === $nodeId || str_starts_with($place, $joinPrefix) === true) {
				return (string)$stream->getStreamId();
			}
		}

		return null;
	}//end liveStreamOn()

	/**
	 * The budget the node stored when it created the task.
	 *
	 * Read from the node's OWN resume slot, which is the record of what that
	 * node was saved with at the moment it asked. A slot with no budget, or an
	 * unreadable one, is the default: parking for the worker is the safe
	 * direction, never running further than the author asked.
	 *
	 * @param FlowRun $run The suspended run.
	 * @param string $nodeId The node whose task ended.
	 *
	 * @return FlowAdvanceBudget The budget.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-advance-budget-says-how-far-a-completion-may-push-the-run
	 */
	private function budgetFor(FlowRun $run, string $nodeId): FlowAdvanceBudget {
		$slots = FlowResumeState::fromArray(($run->getContext() ?? [])[FlowResumeState::CONTEXT_KEY] ?? null);
		$slot = $slots->read(nodeId: $nodeId);
		if (array_key_exists(self::SLOT_ADVANCE, $slot) === false) {
			return FlowAdvanceBudget::none();
		}

		try {
			return FlowAdvanceBudget::fromValue(value: $slot[self::SLOT_ADVANCE]);
		} catch (Throwable $refused) {
			$this->warnUnreadableBudget(where: 'Node ' . $nodeId . ' of run ' . $run->getUuid(), refused: $refused);

			return FlowAdvanceBudget::none();
		}
	}//end budgetFor()

	/**
	 * Log an advance budget that could not be read; the run parks for the worker.
	 *
	 * @param string    $where   Which node of which run stored it.
	 * @param Throwable $refused Why it was refused.
	 *
	 * @return void
	 */
	private function warnUnreadableBudget(string $where, Throwable $refused): void {
		$this->logger->warning(
			message: '[FlowTaskBridge] ' . $where
				. ' stored an unreadable advance budget; parking for the worker: ' . $refused->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end warnUnreadableBudget()

	/**
	 * The run a task is created for, or null when it cannot be read. Its
	 * version pin (null for a test run of a draft) and its organisation are
	 * stamped on the task.
	 *
	 * @param string $runUuid The run.
	 *
	 * @return FlowRun|null The run.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-a-user-task-step-creates-exactly-one-task-and-suspends-the-run
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/tasks.md#task-4.2
	 */
	private function runOf(string $runUuid): ?FlowRun {
		try {
			return $this->runs->findByUuid(uuid: $runUuid);
		} catch (Throwable) {
			return null;
		}
	}//end runOf()
}//end class
