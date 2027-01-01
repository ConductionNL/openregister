<?php

/**
 * Writes what a flow-run walk produced back onto its run, and the outcome onto its flow.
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
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The write-back of one walk: secrets redacted, step rows recorded, the context
 * made storable, the run row updated and, on a terminal status, the flow's last run.
 *
 * Split from {@see FlowRunService}, which walks a run and then hands the engine's
 * result here. Storing a result is one job with its own collaborators (the secret
 * holder, the token, the flow state, the resume slots and the flow mapper), none
 * of which walking the run needs.
 *
 * @spec openspec/specs/flow-runs/spec.md
 * @spec openspec/specs/flow-heartbeat-recovery/spec.md#requirement-a-live-run-keeps-every-parked-nodes-resume-slot
 */
final class FlowRunResultWriter {

	/**
	 * Constructor.
	 *
	 * @param FlowRunStores      $stores    The run rows and the flow state.
	 * @param FlowStepHistory    $history   The run's step history.
	 * @param LoggerInterface    $logger    The logger.
	 * @param ContainerInterface $container Lazily resolves the flow mapper for the last run.
	 */
	public function __construct(
		private readonly FlowRunStores $stores,
		private readonly FlowStepHistory $history,
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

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
	public function persist(FlowRun $run, array $result): FlowRun {
		$status = (string)($result['status'] ?? FlowRun::STATUS_FAILED);

		// A writeOnly action input never reaches storage ({@see self::withoutSecrets()}).
		$secretRef = $this->secretRefOf(result: $result);
		$result = $this->withoutSecrets(result: $result, secretRef: $secretRef);

		// Promote THIS segment's entries to step rows. Only the new entries —
		// `$result['log']`, not the merged log — or every resume would
		// re-record the whole history it had already written.
		$this->history->record(run: $run, entries: $result['log']);

		// The token travels as an object so steps can write to it; the column
		// holds JSON. Serialising here — on the suspended path as much as the
		// terminal ones — is what makes "pause and continue later" keep the
		// values the run had already gathered.
		$result['context'] = $this->withSerialisedToken(context: (array)($result['context'] ?? []));
		$storedContext = (new FlowStoredContext(stateMapper: $this->stores->stateMapper, logger: $this->logger))->withSecretRef(secretRef: $secretRef);
		$context       = $storedContext->storable(run: $run, result: $result);
		$this->applyResult(run: $run, result: $result);
		$run->setContext($context);
		$this->applyCorrelationKey(run: $run, secretRef: $secretRef);

		$persisted = $this->stores->mapper->update($run);

		(new FlowLastRunRecorder(container: $this->container, logger: $this->logger))->record(run: $persisted, status: $status);

		return $persisted;
	}//end persist()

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
}//end class
