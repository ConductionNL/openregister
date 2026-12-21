<?php

/**
 * HandoffDrainFailureNotifier — telling the requester a parked handoff could not be drained.
 *
 * Sends the `handoff_drain_failed` notification to the user who requested the handoff; a
 * notification that cannot be sent is logged as a warning, never thrown.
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
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\Notification\INotification;

/**
 * The drain-failure notification of a parked handoff.
 */
final class HandoffDrainFailureNotifier {
	/**
	 * Constructor.
	 *
	 * @param HandoffRequesters $requesters The handoff requesters (notification manager).
	 * @param HandoffLedger $ledger The handoff ledger (logger).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly HandoffRequesters $requesters,
		private readonly HandoffLedger $ledger,
	) {
	}//end __construct()

	/**
	 * Mark an entry failed and notify its requester. RBAC re-evaluated at drain time
	 * refusing is `failed-permission` (never escalate); any other failure is `failed-validation`.
	 *
	 * @param HandoffQueueEntry $entry The entry that failed to drain.
	 * @param \Throwable        $error The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function markFailed(HandoffQueueEntry $entry, \Throwable $error): void {
		$status = HandoffQueueEntry::STATUS_FAILED_VALIDATION;
		if ($error instanceof NotAuthorizedException) {
			$status = HandoffQueueEntry::STATUS_FAILED_PERMISSION;
		}

		$entry->setStatus($status);
		$entry->setLastError($error->getMessage());
		$this->ledger->queueMapper->update(entity: $entry);
		$this->notifyDrainFailure(entry: $entry);
	}//end markFailed()

	/**
	 * Notify the requester that their parked handoff failed at drain time.
	 *
	 * @param HandoffQueueEntry $entry The failed entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: No provider installed, queue mode)
	 */
	public function notifyDrainFailure(HandoffQueueEntry $entry): void {
		try {
			$this->requesters->notificationManager->notify($this->drainFailureNotification(entry: $entry));

		} catch (\Throwable $e) {
			$this->ledger->logger->warning(
				message: '[HandoffService] Could not notify requester of drain failure',
				context: ['file' => __FILE__, 'line' => __LINE__, 'entry' => $entry->getId(), 'error' => $e->getMessage()]
			);
		}//end try

	}//end notifyDrainFailure()

	/**
	 * The `handoff_drain_failed` notification for the requester of a failed entry.
	 *
	 * @param HandoffQueueEntry $entry The failed entry.
	 *
	 * @return INotification The notification, ready to send.
	 */
	private function drainFailureNotification(HandoffQueueEntry $entry): INotification {
		$notification = $this->requesters->notificationManager->createNotification();
		$notification->setApp('openregister');
		$notification->setUser($entry->getRequestingUser());
		$notification->setDateTime(new DateTime());
		$notification->setObject('handoff_queue_entry', (string)$entry->getId());
		$notification->setSubject('handoff_drain_failed', $this->drainFailureSubject(entry: $entry));

		return $notification;
	}//end drainFailureNotification()

	/**
	 * The subject parameters of the `handoff_drain_failed` notification.
	 *
	 * @param HandoffQueueEntry $entry The failed entry.
	 *
	 * @return array<string, mixed> Handoff id, kind and status, plus the template's target and reason.
	 */
	private function drainFailureSubject(HandoffQueueEntry $entry): array {
		return [
			'handoffId' => $entry->getHandoffId(),
			'targetKind' => $entry->getTargetKind(),
			'status' => $entry->getStatus(),
			// The shipped template names `{{target}}` and `{{reason}}`.
			// Supplied beside the existing keys, never instead of them:
			// the unedited rendering reads `targetKind` and `status`.
			'target' => $entry->getTargetKind(),
			'reason' => $entry->getStatus(),
		];
	}//end drainFailureSubject()
}//end class
