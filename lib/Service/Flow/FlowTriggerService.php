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

use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Queues a flow run for every flow wired to a fired event.
 */
class FlowTriggerService implements FlowTriggerServiceInterface {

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
	 * Queues one flow's run and defers its inline execution.
	 *
	 * @var FlowTriggerRunQueue
	 */
	private readonly FlowTriggerRunQueue $runQueue;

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
		$this->runQueue  = new FlowTriggerRunQueue(execution: $execution);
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
			if ($this->queueAccepted(flowId: $flowId, trigger: $trigger) === true) {
				$queued++;
			}
		}

		$this->logQueued(event: $trigger->event, queued: $queued);
		return $queued;

	}//end queueAll()

	/**
	 * Queue the flow's run when its published triggers accept the firing.
	 *
	 * @param string      $flowId  The flow.
	 * @param FlowTrigger $trigger The firing.
	 *
	 * @return bool Whether a run was queued.
	 */
	private function queueAccepted(string $flowId, FlowTrigger $trigger): bool {
		return $this->acceptedBy(flowId: $flowId, trigger: $trigger) === true
			&& $this->runQueue->queueOne(flowId: $flowId, trigger: $trigger) === true;

	}//end queueAccepted()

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
