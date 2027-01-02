<?php

/**
 * HandoffDrainMarks — records the outcome of draining one parked handoff on its queue entry.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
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
use Throwable;

/**
 * Marks a drained queue entry executed, failed or without requester, and audits or notifies accordingly.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
final class HandoffDrainMarks {

	/**
	 * Constructor.
	 *
	 * @param HandoffLedger      $ledger      The queue mapper and the logger.
	 * @param HandoffRequesters  $requesters  The user lookup, the user session and notifications.
	 * @param HandoffAuditWriter $auditWriter The audit row writer for the dequeue.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly HandoffLedger $ledger,
		private readonly HandoffRequesters $requesters,
		private readonly HandoffAuditWriter $auditWriter,
	) {
	}//end __construct()

	/**
	 * Mark an entry failed because the user who parked it no longer exists.
	 *
	 * @param HandoffQueueEntry $entry The parked entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: No provider installed, queue mode)
	 */
	public function failMissingRequester(HandoffQueueEntry $entry): void {
		$entry->setStatus(HandoffQueueEntry::STATUS_FAILED_PERMISSION);
		$entry->setLastError('Requesting user no longer exists.');
		$this->ledger->queueMapper->update(entity: $entry);
	}//end failMissingRequester()

	/**
	 * Mark an entry executed and audit the dequeue on its source.
	 *
	 * @param HandoffQueueEntry $entry The drained entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: No provider installed, queue mode)
	 */
	public function markDrained(HandoffQueueEntry $entry): void {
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
	 * @param Throwable         $error The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: No provider installed, queue mode)
	 */
	public function markDrainFailed(HandoffQueueEntry $entry, Throwable $error): void {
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
