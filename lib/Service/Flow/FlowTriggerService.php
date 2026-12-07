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
	private const FILTERED_EVENTS = ['object.transitioned', 'object.updated'];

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
	 * Constructor.
	 *
	 * @param FlowExecution $execution Finds flows wired to an event, queues the runs and logs.
	 */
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
		$this->filter    = new FlowTriggerFilter();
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
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AfterCommitQueue is a request-wide frame stack every writer shares
	 * by design; an injected instance would split it.
	 */
	public function trigger(FlowTrigger $trigger): int {
		$event   = $trigger->event;
		$subject = $trigger->subject;
		try {
			$register = (string)($subject['register'] ?? '');
			$schema = (string)($subject['schema'] ?? '');
			$flowIds = $this->resolvers->flowsForEvent(event: $event, table: new RegisterSchemaRef(register: $register, schema: $schema));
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
				if ($this->acceptedBy(flowId: $flowId, trigger: $trigger) === false) {
					continue;
				}

				try {
					$run = $this->runner->queueRun(
						flowId: $flowId,
						options: new FlowRunQueueOptions(
							subject: $subject,
							trigger: $event,
							context: $trigger->context,
							user: $trigger->user
						)
					);
				} catch (Throwable $one) {
					$this->logger->error(
						message: '[FlowTriggerService] Failed to queue a flow run for an event; '
							. 'the event\'s other flows still queue: ' . $one->getMessage(),
						context: ['file' => __FILE__, 'line' => __LINE__, 'event' => $event, 'flow' => $flowId]
					);
					continue;
				}

				$queued++;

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
				AfterCommitQueue::defer(fn () => $this->runInlineLogged(run: $run, flowId: $flowId, trigger: $trigger));
			}//end foreach

			$this->logger->debug(
				message: '[FlowTriggerService] Queued flow runs for an event',
				context: ['file' => __FILE__, 'line' => __LINE__, 'event' => $event, 'queued' => $queued]
			);

			return $queued;
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[FlowTriggerService] Failed to queue flow runs for an event: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'event' => $event]
			);

			return 0;
		}//end try

	}//end trigger()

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
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */

	private function runInline(FlowRun $run, string $flowId, array $subject): void {
		$flow = $this->resolvers->resolveFlow($flowId);
		if ($flow === null) {
			return;
		}

		if (strtolower(trim((string)($flow['executionMode'] ?? ''))) !== self::MODE_SYNC) {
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
		$seed = null;
		$object = null;
		$uuid = trim((string)($subject['uuid'] ?? ''));
		if ($uuid !== '') {
			$object = $this->resolvers->resolveObject(
				ref: new ObjectRef(
					register: (string)($subject['register'] ?? ''),
					schema: (string)($subject['schema'] ?? ''),
					id: $uuid
				)
			);

			if ($object === null && $run->hasDeletedSubjectSnapshot() === false) {
				return;
			}
		}

		if ($object === null) {
			$object = new stdClass();
			$payload = (array)(($run->getContext() ?? [])['payload'] ?? []);
			if ($payload !== []) {
				$seed = [FlowItems::item(json: $payload)];
			}
		}

		$this->runner->executePass(pass: new FlowRunPass(run: $run, flow: $flow, subject: $object), origin: new FlowRunOrigin(items: $seed));

	}//end runInline()

	/**
	 * Whether the flow's published object triggers accept this firing's context.
	 *
	 * Only `object.transitioned` and `object.updated` can carry a filter, so
	 * only they read the published graph. Without a graph reader, or for a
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
		if ($this->published === null || in_array($trigger->event, self::FILTERED_EVENTS, true) === false) {
			return true;
		}

		return $this->filter->accepts(
			graph: $this->published->graphOf(flowId: $flowId),
			event: $trigger->event,
			context: $trigger->context
		);
	}//end acceptedBy()
}//end class
