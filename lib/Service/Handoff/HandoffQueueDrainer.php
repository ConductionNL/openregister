<?php

/**
 * HandoffQueueDrainer — draining the parked queue-mode handoffs.
 *
 * Runs each parked entry as its recorded requester once its kind resolves to a provider,
 * re-evaluating RBAC at drain time, and records the outcome on the entry.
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
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

use DateTime;
use OCA\OpenRegister\Db\HandoffQueueEntry;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\IUser;

/**
 * The drain of parked handoff queue entries.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 *   (Scenario: No provider installed, queue mode)
 */
final class HandoffQueueDrainer {

	/**
	 * The audit row writer for the dequeue.
	 *
	 * @var HandoffAuditWriter
	 */
	private readonly HandoffAuditWriter $auditWriter;

	/**
	 * The handoff execution a parked entry replays.
	 *
	 * @var HandoffExecutionInterface
	 */
	private readonly HandoffExecutionInterface $handoffs;

	/**
	 * Constructor.
	 *
	 * @param HandoffProviders  $providers  The provider schemas and the semantic type resolver.
	 * @param HandoffLedger     $ledger     The queue mapper and the logger.
	 * @param HandoffRequesters $requesters The user lookup, the user session and notifications.
	 * @param HandoffReplay     $replay     The handoff execution a parked entry replays and the audit writer for the dequeue.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly HandoffProviders $providers,
		private readonly HandoffLedger $ledger,
		private readonly HandoffRequesters $requesters,
		HandoffReplay $replay,
	) {
		$this->auditWriter = $replay->auditWriter;
		$this->handoffs    = $replay->handoffs;
	}//end __construct()

	/**
	 * Drain parked queue entries whose kind now resolves to a provider.
	 *
	 * Runs each entry AS THE RECORDED REQUESTING USER (impersonation via the
	 * same user-session mechanics OR background jobs use), re-evaluating RBAC
	 * at drain time: a requester who lost create permission gets a
	 * `failed-permission` entry + a notification — the queue is never a
	 * privilege-escalation time capsule.
	 *
	 * @param string|null $kindUri Drain only entries parked for this kind (null = all parked kinds).
	 *
	 * @return array{drained: int, failed: int, skipped: int} Drain summary.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: No provider installed, queue mode)
	 */
	public function drain(?string $kindUri = null): array {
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
	}//end drain()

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
		if ($this->hasProvider(entry: $entry) === false) {
			return 'skipped';
		}

		if ($this->drainEntry(entry: $entry) === true) {
			return 'drained';
		}

		return 'failed';
	}//end drainOutcome()

	/**
	 * Whether a provider is bound to the entry's target kind now.
	 *
	 * @param HandoffQueueEntry $entry The parked entry.
	 *
	 * @return bool True when the kind resolves to a provider.
	 */
	private function hasProvider(HandoffQueueEntry $entry): bool {
		$this->providers->semanticTypeResolver->clearCache();
		$provider = (new HandoffBindings(providers: $this->providers))->resolveProvider(
			kindUri: $entry->getTargetKind(),
			consumingRegisterId: $entry->getSourceRegister()
		);

		return $provider !== null;
	}//end hasProvider()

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
			$this->failMissingRequester(entry: $entry);
			return false;
		}

		return $this->replayAsRequester(entry: $entry, requester: $requester);
	}//end drainEntry()

	/**
	 * Mark an entry failed because the user who parked it no longer exists.
	 *
	 * @param HandoffQueueEntry $entry The parked entry.
	 *
	 * @return void
	 */
	private function failMissingRequester(HandoffQueueEntry $entry): void {
		$entry->setStatus(HandoffQueueEntry::STATUS_FAILED_PERMISSION);
		$entry->setLastError('Requesting user no longer exists.');
		$this->ledger->queueMapper->update(entity: $entry);
	}//end failMissingRequester()

	/**
	 * Replay an entry with the session set to its requester, then restore the session user.
	 *
	 * @param HandoffQueueEntry $entry     The parked entry.
	 * @param IUser             $requester The user who parked it.
	 *
	 * @return bool True when the entry executed; false when it failed (status updated accordingly).
	 */
	private function replayAsRequester(HandoffQueueEntry $entry, IUser $requester): bool {
		$previousUser = $this->requesters->userSession->getUser();
		$this->requesters->userSession->setUser($requester);

		try {
			$this->replayEntry(entry: $entry);
			$this->markDrained(entry: $entry);
			return true;
		} catch (\Throwable $e) {
			$this->markDrainFailed(entry: $entry, error: $e);
			return false;
		} finally {
			// Restore the session user the drain started with.
			$this->requesters->userSession->setUser($previousUser);
		}//end try
	}//end replayAsRequester()

	/**
	 * Re-run the parked handoff of an entry (deferred, under its recorded correlation id).
	 *
	 * @param HandoffQueueEntry $entry The parked entry.
	 *
	 * @return void
	 */
	private function replayEntry(HandoffQueueEntry $entry): void {
		$this->handoffs->execute(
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

	/**
	 * Mark an entry failed and notify its requester. RBAC re-evaluated at drain time
	 * refusing is `failed-permission` (never escalate); any other failure is `failed-validation`.
	 *
	 * @param HandoffQueueEntry $entry The entry that failed to drain.
	 * @param \Throwable        $error The failure.
	 *
	 * @return void
	 */
	private function markDrainFailed(HandoffQueueEntry $entry, \Throwable $error): void {
		$status = HandoffQueueEntry::STATUS_FAILED_VALIDATION;
		if ($error instanceof NotAuthorizedException) {
			$status = HandoffQueueEntry::STATUS_FAILED_PERMISSION;
		}

		$entry->setStatus($status);
		$entry->setLastError($error->getMessage());
		$this->ledger->queueMapper->update(entity: $entry);
		(new HandoffDrainFailureNotifier(requesters: $this->requesters, ledger: $this->ledger))->notifyDrainFailure(entry: $entry);
	}//end markDrainFailed()
}//end class
