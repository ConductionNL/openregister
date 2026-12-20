<?php

/**
 * OpenRegister ownership handover notifier
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use Throwable;

/**
 * Sends the previous owner of a record the handover notification. Fail-soft: a notification that cannot be sent is logged, the handover stands.
 * The warnings keep the service's prefix, so the logs read as before.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class OwnershipHandoverNotifier {
	/**
	 * Bundle the collaborators.
	 *
	 * @param OwnershipWriters $writers The notification manager.
	 * @param OwnershipLog     $log     Where a failed notification is noted.
	 */
	public function __construct(
		private readonly OwnershipWriters $writers,
		private readonly OwnershipLog $log,
	) {
	}//end __construct()

	/**
	 * Tell the previous owner that their record changed hands.
	 *
	 * Fail-soft. A notification that could not be delivered must not undo a
	 * transfer that is already written and recorded; the audit entry is the
	 * durable record, the notification is the courtesy.
	 *
	 * @param OwnedRecord                $record  The record, with who held it; the previous owner is known to be set.
	 * @param array<string, string|null> $subject The subject parameters: title, uuid, previous and new owner, actor.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function notifyPreviousOwner(OwnedRecord $record, array $subject): void {
		try {
			$this->sendHandoverNotification(record: $record, subject: $subject);
		} catch (Throwable $e) {
			$this->logNotificationFailure(object: $record->object, error: $e);
		}
	}//end notifyPreviousOwner()

	/**
	 * Log a handover notification that could not be sent; the handover itself stands.
	 *
	 * @param ObjectEntity $object The record that changed hands.
	 * @param Throwable    $error  Why the notification failed.
	 *
	 * @return void
	 */
	private function logNotificationFailure(ObjectEntity $object, Throwable $error): void {
		$this->log->logger->warning(
			message: '[ObjectOwnershipService] Could not tell the previous owner about a handover',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $object->getUuid(),
				'error' => $error->getMessage(),
			]
		);
	}//end logNotificationFailure()

	/**
	 * Send the previous owner the handover notification.
	 *
	 * @param OwnedRecord                $record  The record, with who held it; the previous owner is known to be set.
	 * @param array<string, string|null> $subject The subject parameters.
	 *
	 * @return void
	 */
	private function sendHandoverNotification(OwnedRecord $record, array $subject): void {
		$object = $record->object;
		$notification = $this->writers->notificationManager->createNotification();
		$notification->setApp('openregister');
		$notification->setUser((string)$record->previousOwner);
		$notification->setDateTime(new DateTime());
		$notification->setObject('object', (string)$object->getUuid());
		$notification->setSubject(ObjectOwnershipService::NOTIFICATION_SUBJECT, $subject);
		$this->writers->notificationManager->notify($notification);
	}//end sendHandoverNotification()

}//end class
