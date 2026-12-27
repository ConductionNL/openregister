<?php

/**
 * OpenRegister FlowSyncInlineRun
 *
 * Runs a just-queued `sync` flow inside the call that triggered it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/flow-execution-mode/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use stdClass;
use Throwable;

/**
 * Executes a just-queued run inline when its flow asked to be synchronous,
 * once the triggering save has committed. Anything it cannot run is left to
 * the worker exactly as the queue left it.
 *
 * @spec openspec/specs/flow-execution-mode/spec.md
 */
final class FlowSyncInlineRun {

	/**
	 * The execution mode that runs a flow inline rather than queueing it.
	 *
	 * @var string
	 */
	private const MODE_SYNC = 'sync';

	/**
	 * Constructor.
	 *
	 * @param FlowExecution $execution The locator, run service and logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FlowExecution $execution,
	) {
	}//end __construct()

	/**
	 * Run the flow inline once the current transaction commits; outside a save, at once.
	 *
	 * Held until the save's transaction commits: the engine claims its places
	 * outside any transaction, and the subject is only readable once committed.
	 *
	 * @param FlowRun     $run     The run just queued.
	 * @param string      $flowId  The flow's id.
	 * @param FlowTrigger $trigger The event that queued it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-execution-mode/spec.md
	 */
	public function deferAfterCommit(FlowRun $run, string $flowId, FlowTrigger $trigger): void {
		(new AfterCommitQueue())->defer(fn () => $this->runInlineLogged(run: $run, flowId: $flowId, trigger: $trigger));
	}//end deferAfterCommit()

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
			$this->execution->logger->error(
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
		$this->execution->runner->executePass(pass: new FlowRunPass(run: $run, flow: $flow, subject: $object), origin: new FlowRunOrigin(items: $seed));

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
		$flow = $this->execution->resolvers->resolveFlow($flowId);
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

		return $this->execution->resolvers->resolveObject(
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
}//end class
