<?php

/**
 * The context a flow run row stores after a walk.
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
use OCA\OpenRegister\Db\FlowStateMapperInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets;
use Psr\Log\LoggerInterface;

/**
 * The context a run row stores after a walk.
 *
 * Split from {@see FlowRunResultWriter}: making a walk's context storable (the
 * token already serialised, flow state persisted to its own table, live entries and the
 * consumed signal dropped, resume slots kept per status, copied secrets redacted)
 * is one job with its own collaborators.
 *
 * @spec openspec/specs/flow-runs/spec.md
 * @spec openspec/specs/flow-heartbeat-recovery/spec.md#requirement-a-live-run-keeps-every-parked-nodes-resume-slot
 */
final class FlowStoredContext {

	/**
	 * The walk's secret reference: copies of the values it holds are redacted before storage.
	 *
	 * @var mixed
	 */
	private mixed $secretRef = null;

	/**
	 * Constructor.
	 *
	 * @param FlowStateMapperInterface $stateMapper The flow state table.
	 * @param LoggerInterface          $logger      The logger.
	 */
	public function __construct(
		private readonly FlowStateMapperInterface $stateMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * This context, redacting copies of the secrets the walk's reference holds.
	 *
	 * @param mixed $secretRef The walk's secret reference.
	 *
	 * @return self A copy holding the reference; this one is unchanged.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function withSecretRef(mixed $secretRef): self {
		$copy            = clone $this;
		$copy->secretRef = $secretRef;
		return $copy;
	}//end withSecretRef()

	/**
	 * The flow's own state table, bound to the run context.
	 *
	 * @return FlowStateBinding The binding.
	 */
	private function flowState(): FlowStateBinding {
		return new FlowStateBinding(stateMapper: $this->stateMapper, logger: $this->logger);
	}//end flowState()

	/**
	 * The context a run row stores after a walk: flow state
	 * persisted to its own table and removed, resume slots kept per status, the
	 * consumed signal dropped, and copies of the secrets {@see self::withSecretRef()} names redacted.
	 *
	 * @param FlowRun              $run    The run the walk belonged to.
	 * @param array<string, mixed> $result The engine result, its log and items already redacted.
	 *
	 * @return array<string, mixed> The context to store.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 * @spec openspec/specs/flow-heartbeat-recovery/spec.md#requirement-a-live-run-keeps-every-parked-nodes-resume-slot
	 */
	public function storable(FlowRun $run, array $result): array {

		// The token arrives serialised ({@see FlowRunResultWriter::withSerialisedToken()}).
		$context = (array)($result['context'] ?? []);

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
		$this->redactStateWrites(context: $context);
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
		unset($context[FlowRunServiceInterface::SIGNAL_CONTEXT_KEY]);

		return (array)(new ObjectActionSecrets())->redactCopies(data: $context, ref: $this->secretRef);
	}//end storable()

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
	 * @param array<string, mixed> $context The run context, holding the state handle.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectActionSecrets is the request-scoped holder of writeOnly inputs.
	 */
	private function redactStateWrites(array $context): void {
		$handle = ($context[FlowStateHandle::CONTEXT_KEY] ?? null);
		if ($handle instanceof FlowStateHandle && $handle->isDirty() === true) {
			// Only the values THIS run wrote, by the same whole-value rule as
			// the items: what earlier runs stored (cursors, timestamps) is
			// written back as it was loaded.
			foreach ($handle->writtenKeys() as $key) {
				$value    = $handle->get(key: $key);
				$redacted = (new ObjectActionSecrets())->redactCopies(data: $value, ref: $this->secretRef);
				if ($redacted !== $value) {
					$handle->set(key: $key, value: $redacted);
				}
			}
		}
	}//end redactStateWrites()

	/**
	 * The context without the live collaborators and views a walk carries, which are not run data.
	 *
	 * - the flow state handle: flow state persists to its own table, see persist()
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
}//end class
