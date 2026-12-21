<?php

/**
 * HandoffDrain — drains parked handoffs as their requesting user.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

use DateTime;
use OCA\OpenRegister\Db\HandoffQueueEntry;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\IUser;

/**
 * Replays each parked queue entry whose kind now resolves to a provider,
 * as the recorded requesting user, so RBAC is re-evaluated at drain time.
 * Built by HandoffService.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 *   (Scenario: No provider installed, queue mode)
 */
final class HandoffDrain {
	/**
	 * Wire the drain against the service that executes a replayed entry.
	 *
	 * @param HandoffExecutionInterface $execution   Executes a replayed entry (deferred).
	 * @param HandoffBindings           $bindings    The provider schema of a kind.
	 * @param HandoffAuditWriter        $auditWriter Audits the dequeue on the source.
	 * @param HandoffProviders          $providers   The semantic type resolver whose cache a drain clears.
	 * @param HandoffLedger             $ledger      The queue.
	 * @param HandoffRequesters         $requesters  The requester lookup, the session and notifications.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function __construct(
		private readonly HandoffExecutionInterface $execution,
		private readonly HandoffBindings $bindings,
		private readonly HandoffAuditWriter $auditWriter,
		private readonly HandoffProviders $providers,
		private readonly HandoffLedger $ledger,
		private readonly HandoffRequesters $requesters,
	) {
	}//end __construct()

	/**
	 * Drain parked queue entries whose kind now resolves to a provider.
	 *
	 * @param string|null $kindUri Drain only entries parked for this kind (null = all parked kinds).
	 *
	 * @return array{drained: int, failed: int, skipped: int} Drain summary.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: No provider installed, queue mode)
	 */
	public function drainParked(?string $kindUri): array {
		$entries = $this->parkedEntries(kindUri: $kindUri);

		$summary = [
			'drained' => 0,
			'failed' => 0,
			'skipped' => 0,
		];

		foreach ($entries as $entry) {
			$summary[$this->drainOutcome(entry: $entry)]++;
		}

		return $summary;
	}//end drainParked()

	/**
	 * The parked queue entries to drain.
	 *
	 * @param string|null $kindUri Only entries parked for this kind (null = all parked kinds).
	 *
	 * @return HandoffQueueEntry[] The parked entries.
	 */
	private function parkedEntries(?string $kindUri): array {
		if ($kindUri !== null) {
			return $this->ledger->queueMapper->findParkedByKind(kindUri: $kindUri);
		}

		return $this->ledger->queueMapper->findParked();
	}//end parkedEntries()

	/**
	 * Drain one parked entry and name its summary bucket.
	 *
	 * @param HandoffQueueEntry $entry The parked entry.
	 *
	 * @return string `skipped` (still no provider, or inside a system-operation scope), `drained` or `failed`.
	 */
	private function drainOutcome(HandoffQueueEntry $entry): string {
		// Inside a system-operation scope every permission check passes, so the
		// requester's own rights could not be re-evaluated: leave it parked.
		if ((new SystemOperationContext())->isActive() === true) {
			return 'skipped';
		}

		// Cheap pre-check: still no provider → leave parked.
		$this->providers->semanticTypeResolver->clearCache();
		if ($this->bindings->resolveProvider(kindUri: $entry->getTargetKind(), consumingRegisterId: $entry->getSourceRegister()) === null) {
			return 'skipped';
		}

		if ($this->drainEntry(entry: $entry) === true) {
			return 'drained';
		}

		return 'failed';
	}//end drainOutcome()

	/**
	 * Drain a single parked entry as its recorded requesting user.
	 *
	 * @param HandoffQueueEntry $entry The parked entry.
	 *
	 * @return bool True when the entry executed; false when it failed (status updated accordingly).
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: No provider installed, queue mode)
	 */
	private function drainEntry(HandoffQueueEntry $entry): bool {
		$entry->setAttempt($entry->getAttempt() + 1);
		$entry->setLastAttemptAt(new DateTime());

		$requester = $this->requesters->userManager->get($entry->getRequestingUser());
		if ($requester === null) {
			$entry->setStatus(HandoffQueueEntry::STATUS_FAILED_PERMISSION);
			$entry->setLastError('Requesting user no longer exists.');
			$this->ledger->queueMapper->update(entity: $entry);
			return false;
		}

		return $this->replayAs(entry: $entry, requester: $requester);
	}//end drainEntry()

	/**
	 * Replay an entry as its requesting user, restoring the session user afterwards.
	 *
	 * @param HandoffQueueEntry $entry     The parked entry.
	 * @param IUser             $requester The recorded requesting user.
	 *
	 * @return bool True when the entry executed; false when it failed (status updated accordingly).
	 */
	private function replayAs(HandoffQueueEntry $entry, IUser $requester): bool {
		$previousUser = $this->requesters->userSession->getUser();
		$this->requesters->userSession->setUser($requester);

		try {
			$this->replayEntry(entry: $entry);
			$this->markDrained(entry: $entry);
			return true;
		} catch (\Throwable $e) {
			(new HandoffDrainFailureNotifier(requesters: $this->requesters, ledger: $this->ledger))->markFailed(entry: $entry, error: $e);
			return false;
		} finally {
			$this->requesters->userSession->setUser($previousUser);
		}//end try

	}//end replayAs()

	/**
	 * Re-run the parked handoff of an entry (deferred, under its recorded correlation id).
	 *
	 * @param HandoffQueueEntry $entry The parked entry.
	 *
	 * @return void
	 */
	private function replayEntry(HandoffQueueEntry $entry): void {
		$this->execution->execute(
			register: (string)$entry->getSourceRegister(),
			schema: (string)$entry->getSourceSchema(),
			id: $entry->getSourceObjectUuid(),
			handoffId: $entry->getHandoffId(),
			deferred: true,
			correlationId: $entry->getCorrelationId()
		);
	}//end replayEntry()

	/**
	 * Mark an entry executed and audit the dequeue on its source.
	 *
	 * @param HandoffQueueEntry $entry The drained entry.
	 *
	 * @return void
	 */
	private function markDrained(HandoffQueueEntry $entry): void {
		$entry->setStatus(HandoffQueueEntry::STATUS_EXECUTED);
		$entry->setExecutedAt(new DateTime());
		$entry->setLastError(null);
		$this->ledger->queueMapper->update(entity: $entry);

		$this->auditWriter->auditDequeued(entry: $entry);
	}//end markDrained()
}//end class
