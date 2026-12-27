<?php

/**
 * Turns a Nextcloud event into queued flow runs.
 *
 * This is the trigger side of the engine. When something happens — an object is
 * created, a file changes, a share is declined — this service asks every
 * resolver which of its flows are wired to that event, and queues a run for
 * each. It does NOT execute them: a trigger fires inside the dispatch of the
 * thing that caused it (often a user's save), and an arbitrary graph must not
 * sit on that critical path. The FlowRunWorker executes the queue off-request.
 *
 * A Nextcloud-native trigger is the differentiator the whole programme rests
 * on: an external automation tool sees Nextcloud over WebDAV and a generic
 * connector; a flow triggered by a *share being declined*, with the sharee's
 * identity and the instance's RBAC already resolved, is not something that tool
 * can reproduce.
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
 * @spec openspec/specs/flow-triggers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Db\FlowRun;
use Psr\Log\LoggerInterface;
use stdClass;
use Throwable;

/**
 * Queues a flow run for every flow wired to a fired event.
 */
class FlowTriggerService implements FlowTriggerServiceInterface {

	/**
	 * The execution mode that runs a flow inline rather than queueing it.
	 *
	 * @var string
	 */
	private const MODE_SYNC = 'sync';

	/**
	 * The events whose trigger nodes can narrow with a filter.
	 *
	 * @var array<int, string>
	 */
	private const FILTERED_EVENTS = ['object.transitioned', 'object.updated', 'object.noteAdded'];

	/**
	 * Finds flows wired to an event.
	 *
	 * @var FlowLocator
	 */
	private readonly FlowLocator $resolvers;

	/**
	 * Queues the runs.
	 *
	 * @var FlowRunServiceInterface
	 */
	private readonly FlowRunServiceInterface $runner;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * The in-memory check of a trigger's own filters, after the index matched.
	 *
	 * @var FlowTriggerFilter
	 */
	private readonly FlowTriggerFilter $filter;

	/**
	 * Constructor.
	 *
	 * @param FlowExecution                    $execution The locator, run service and logger.
	 * @param FlowPublishedGraphInterface|null $published Reads a flow's published graph for the trigger filters.
	 */
	public function __construct(
		FlowExecution $execution,
		private readonly ?FlowPublishedGraphInterface $published=null,
	) {
		$this->resolvers = $execution->resolvers;
		$this->runner    = $execution->runner;
		$this->logger    = $execution->logger;
		$this->filter    = new FlowTriggerFilter(locator: $execution->resolvers);
	}//end __construct()

	/**
	 * Fire an event: queue a run for every flow wired to it.
	 *
	 * Never throws into the caller. A trigger runs inside the dispatch of a user
	 * action (a save, a share change); a failure to queue must not break that
	 * action, so it is logged and swallowed.
	 *
	 * @param string $event The event id (e.g. `object.created`).
	 * @param array $subject `{uuid, register, schema}` of the object, when there is one.
	 * @param string|null $user The user whose action fired the event.
	 * @param array $context Extra run-level metadata (the event payload, say).
	 *
	 * @return int The number of runs queued.
	 *
	 * @spec openspec/specs/flow-triggers/spec.md
	 */
	#[\Override]
	public function fire(string $event, array $subject = [], ?string $user = null, array $context = []): int {
		return $this->trigger(trigger: new FlowTrigger(event: $event, subject: $subject, user: $user, context: $context));
	}//end fire()

	/**
	 * Fire an event: queue a run for every flow wired to it, as {@see fire()} documents.
	 *
	 * @param FlowTrigger $trigger The event id, its subject, the acting user and extra run context.
	 *
	 * @return int The number of runs queued.
	 *
	 * @spec openspec/specs/flow-triggers/spec.md
	 */
	#[\Override]
	public function trigger(FlowTrigger $trigger): int {
		try {
			return $this->queueAll(trigger: $trigger);
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[FlowTriggerService] Failed to queue flow runs for an event: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'event' => $trigger->event]
			);

			return 0;
		}

	}//end trigger()

	/**
	 * Queue a run for every flow wired to the firing; the work {@see trigger()} guards.
	 *
	 * @param FlowTrigger $trigger The firing.
	 *
	 * @return int The number of runs queued.
	 *
	 * @spec openspec/specs/flow-triggers/spec.md
	 */
	private function queueAll(FlowTrigger $trigger): int {
		$flowIds = $this->flowsFor(trigger: $trigger);
		if ($flowIds === []) {
			return 0;
		}

		$queued = 0;
		foreach ($flowIds as $flowId) {
			// 🔴 PER-FLOW ISOLATION. The fan-out queues one run PER FLOW,
			// and one flow's refusal is a fact about THAT flow — an
			// enabled-but-unpublished flow on the event refuses with "no
			// published version". Thrown out of the loop it aborted the
			// whole fan-out, so the one broken flow silenced every healthy
			// flow wired to the same event. Log it against the flow and
			// keep queuing the rest.
			if ($this->queueOne(flowId: $flowId, trigger: $trigger) === true) {
				$queued++;
			}
		}

		$this->logQueued(event: $trigger->event, queued: $queued);
		return $queued;

	}//end queueAll()

	/**
	 * Record how many runs a firing queued.
	 *
	 * @param string $event  The event id.
	 * @param int    $queued The number of runs queued.
	 *
	 * @return void
	 */
	private function logQueued(string $event, int $queued): void {
		$this->logger->debug(
			message: '[FlowTriggerService] Queued flow runs for an event',
			context: ['file' => __FILE__, 'line' => __LINE__, 'event' => $event, 'queued' => $queued]
		);

	}//end logQueued()

	/**
	 * The ids of the flows wired to the firing's event on its subject's table.
	 *
	 * @param FlowTrigger $trigger The firing.
	 *
	 * @return array<int, string>
	 */
	private function flowsFor(FlowTrigger $trigger): array {
		$subject = $trigger->subject;
		return $this->resolvers->flowsForEvent(
			event: $trigger->event,
			table: new RegisterSchemaRef(register: (string)($subject['register'] ?? ''), schema: (string)($subject['schema'] ?? ''))
		);

	}//end flowsFor()

	/**
	 * Queue one flow's run for the firing, and defer its inline execution.
	 *
	 * @param string      $flowId  The flow.
	 * @param FlowTrigger $trigger The firing.
	 *
	 * @return bool Whether a run was queued.
	 *
	 * @spec openspec/specs/flow-triggers/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AfterCommitQueue is a request-wide frame stack every writer shares
	 * by design; an injected instance would split it.
	 */
	private function queueOne(string $flowId, FlowTrigger $trigger): bool {
		if ($this->acceptedBy(flowId: $flowId, trigger: $trigger) === false) {
			return false;
		}

		$run = $this->queueRunFor(flowId: $flowId, trigger: $trigger);
		if ($run === null) {
			return false;
		}

		// A `sync` flow runs inside the call that triggered it, so its
		// effects are done before the caller's save returns. It is still
		// queued first and executed second — one persistence path means
		// history, retry and resume treat it exactly like a drained run.
		// A sync flow that suspends is simply left for the worker; the
		// inline call never blocks on a wait.
		//
		// Its OWN catch, separate from the queue's: by this point the
		// run EXISTS and the worker will drain it, so an inline failure
		// neither uncounts this flow's run nor skips its siblings.
		//
		// Held until the save's transaction commits: the engine claims
		// its places outside any transaction, and the subject is only
		// readable once committed. Outside a save this runs at once.
		(new AfterCommitQueue())->defer(fn () => $this->runInlineLogged(run: $run, flowId: $flowId, trigger: $trigger));
		return true;

	}//end queueOne()

	/**
	 * Queue the flow's run; a refusal is logged against that flow and yields null.
	 *
	 * @param string      $flowId  The flow.
	 * @param FlowTrigger $trigger The firing.
	 *
	 * @return FlowRun|null The queued run, or null when this flow refused.
	 *
	 * @spec openspec/specs/flow-triggers/spec.md
	 */
	private function queueRunFor(string $flowId, FlowTrigger $trigger): ?FlowRun {
		try {
			return $this->runner->queueRun(flowId: $flowId, options: $this->queueOptions(trigger: $trigger));
		} catch (Throwable $one) {
			$this->logger->error(
				message: '[FlowTriggerService] Failed to queue a flow run for an event; '
					. 'the event\'s other flows still queue: ' . $one->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'event' => $trigger->event, 'flow' => $flowId]
			);
			return null;
		}

	}//end queueRunFor()

	/**
	 * The queue options a firing hands every run it queues.
	 *
	 * @param FlowTrigger $trigger The firing.
	 *
	 * @return FlowRunQueueOptions
	 */
	private function queueOptions(FlowTrigger $trigger): FlowRunQueueOptions {
		return new FlowRunQueueOptions(
			subject: $trigger->subject,
			trigger: $trigger->event,
			context: $trigger->context,
			user: $trigger->user
		);

	}//end queueOptions()

	/**
	 * Run a sync flow inline; a failure is logged and the queued run left to the worker.
	 *
	 * @param FlowRun     $run     The run just queued.
	 * @param string      $flowId  The flow's id.
	 * @param FlowTrigger $trigger The event that queued it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-execution-mode/spec.md
	 */
	private function runInlineLogged(FlowRun $run, string $flowId, FlowTrigger $trigger): void {
		try {
			$this->runInline(run: $run, flowId: $flowId, subject: $trigger->subject);
		} catch (Throwable $inline) {
			$this->logger->error(
				message: '[FlowTriggerService] Inline execution of a sync flow failed; '
					. 'the run stays queued and the worker takes over: ' . $inline->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'event' => $trigger->event, 'flow' => $flowId, 'run' => $run->getUuid()]
			);
		}
	}//end runInlineLogged()

	/**
	 * Execute a just-queued run inline when its flow asked to be synchronous.
	 *
	 * Deliberately best-effort. A flow that does not declare `sync`, a flow no
	 * resolver owns, or a subject that cannot be resolved all leave the run
	 * exactly as `queue()` left it — and `FlowRunWorker` picks it up on its next
	 * pass with the full defensive handling it already owns. That is why this
	 * method does not fail runs itself: duplicating the worker's failure
	 * semantics here would give the engine two places that decide what a broken
	 * run means, and they would drift.
	 *
	 * @param FlowRun $run The run just queued.
	 * @param string $flowId The flow's id.
	 * @param array $subject The subject descriptor the trigger fired for.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-execution-mode/spec.md
	 */
	private function runInline(FlowRun $run, string $flowId, array $subject): void {
		$flow = $this->syncFlow(flowId: $flowId);
		if ($flow === null) {
			return;
		}

		// Mirrors the worker's seeding rule ({@see FlowRunAdvancer::advance()},
		// which this must not drift from): a run with a subject carries the
		// object, a subjectless one (a file, a user) is seeded from the payload
		// its trigger recorded on the context. A deleted subject with a
		// snapshot under `payload` takes the same seeded path rather than
		// falling through to the worker — `object.deleted` can never re-resolve
		// by design, so returning here for that case would silently turn a
		// `sync` flow's one guarantee (it runs inside the triggering call) into
		// an async one, for this trigger only. Scoped to `object.deleted`
		// specifically: every other trigger's unresolved subject is a genuine
		// resolution failure and must still fall through to the worker's
		// ordinary handling, not run inline on stale data.
		$object = $this->subjectObject(subject: $subject);
		if ($object === null && $this->subjectUuid(subject: $subject) !== '' && $run->hasDeletedSubjectSnapshot() === false) {
			return;
		}

		$seed = $this->payloadSeed(run: $run, object: $object);
		$object ??= new stdClass();
		$this->runner->executePass(pass: new FlowRunPass(run: $run, flow: $flow, subject: $object), origin: new FlowRunOrigin(items: $seed));

	}//end runInline()

	/**
	 * The flow, when one resolves and it asked to run synchronously.
	 *
	 * @param string $flowId The flow's id.
	 *
	 * @return array|null The flow, or null when it is unknown or not `sync`.
	 *
	 * @spec openspec/specs/flow-execution-mode/spec.md
	 */
	private function syncFlow(string $flowId): ?array {
		$flow = $this->resolvers->resolveFlow($flowId);
		if ($flow === null || strtolower(trim((string)($flow['executionMode'] ?? ''))) !== self::MODE_SYNC) {
			return null;
		}

		return $flow;

	}//end syncFlow()

	/**
	 * The subject descriptor's trimmed uuid, '' when it has none.
	 *
	 * @param array $subject The subject descriptor.
	 *
	 * @return string
	 */
	private function subjectUuid(array $subject): string {
		return trim((string)($subject['uuid'] ?? ''));

	}//end subjectUuid()

	/**
	 * The live subject object, or null when the descriptor has no uuid or it does not resolve.
	 *
	 * @param array $subject The subject descriptor.
	 *
	 * @return object|null
	 */
	private function subjectObject(array $subject): ?object {
		$uuid = $this->subjectUuid(subject: $subject);
		if ($uuid === '') {
			return null;
		}

		return $this->resolvers->resolveObject(
			ref: new ObjectRef(register: (string)($subject['register'] ?? ''), schema: (string)($subject['schema'] ?? ''), id: $uuid)
		);

	}//end subjectObject()

	/**
	 * The seed items for a subjectless run: its trigger's recorded payload; null for a resolved subject or no payload.
	 *
	 * @param FlowRun     $run    The run.
	 * @param object|null $object The resolved subject, null when there is none.
	 *
	 * @return array|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function payloadSeed(FlowRun $run, ?object $object): ?array {
		if ($object !== null) {
			return null;
		}

		$payload = (array)(($run->getContext() ?? [])['payload'] ?? []);
		if ($payload === []) {
			return null;
		}

		return [FlowItems::item(json: $payload)];

	}//end payloadSeed()

	/**
	 * Whether the flow's published object triggers accept this firing's context.
	 *
	 * Only `object.transitioned`, `object.updated` and `object.noteAdded`
	 * carry an event filter, and `ignoreWritesFrom` matters only for a change
	 * a flow run wrote, so only those read the published graph. Without a graph reader, or for a
	 * flow with no published graph, the flow is accepted as before: the run
	 * service then refuses an unpublished flow on its own terms.
	 *
	 * @param string      $flowId  The flow.
	 * @param FlowTrigger $trigger The firing.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function acceptedBy(string $flowId, FlowTrigger $trigger): bool {
		if ($this->published === null) {
			return true;
		}

		if (in_array($trigger->event, self::FILTERED_EVENTS, true) === false
			&& trim((string)($trigger->context[FlowFiringOrigin::FLOW] ?? '')) === ''
		) {
			return true;
		}

		return $this->filter->accepts(
			graph: $this->published->graphOf(flowId: $flowId),
			event: $trigger->event,
			context: ($trigger->context + [FlowTriggerFilter::HOLDER => $flowId])
		);
	}//end acceptedBy()
}//end class
