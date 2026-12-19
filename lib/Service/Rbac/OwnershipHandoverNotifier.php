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
 * Tells the previous owner of a record that it changed hands, and who took it.
 * Fail-soft: a notification that cannot be sent is logged, the handover stands.
 * The warnings keep the service's prefix, so the logs read as before.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class OwnershipHandoverNotifier {
	/**
	 * Bundle the collaborators.
	 *
	 * @param OwnershipGuards  $guards  The acting user, named as the actor.
	 * @param OwnershipSources $sources The user directory, to check the previous owner still exists.
	 * @param OwnershipWriters $writers The notification manager.
	 * @param OwnershipLog     $log     Where a failed notification is noted.
	 */
	public function __construct(
		private readonly OwnershipGuards $guards,
		private readonly OwnershipSources $sources,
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
	 * Nobody is told when there was no previous owner, when the record was held
	 * by the system, or when the previous owner is the one who took it.
	 *
	 * @param OwnedRecord $record   The record, with who held it.
	 * @param string      $newOwner Who holds it now.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function notifyPreviousOwner(OwnedRecord $record, string $newOwner): void {
		if ($this->shouldNotify(previousOwner: $record->previousOwner, newOwner: $newOwner) === false) {
			return;
		}

		try {
			$this->sendHandoverNotification(record: $record, newOwner: $newOwner);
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
	 * @param OwnedRecord $record   The record, with who held it; the previous owner is known to be set.
	 * @param string      $newOwner Who holds it now.
	 *
	 * @return void
	 */
	private function sendHandoverNotification(OwnedRecord $record, string $newOwner): void {
		$object = $record->object;
		$notification = $this->writers->notificationManager->createNotification();
		$notification->setApp('openregister');
		$notification->setUser((string)$record->previousOwner);
		$notification->setDateTime(new DateTime());
		$notification->setObject('object', (string)$object->getUuid());
		$notification->setSubject(ObjectOwnershipService::NOTIFICATION_SUBJECT, $this->handoverSubject(record: $record, newOwner: $newOwner));
		$this->writers->notificationManager->notify($notification);
	}//end sendHandoverNotification()

	/**
	 * The parameters of the handover notification's subject.
	 *
	 * @param OwnedRecord $record   The record, with who held it.
	 * @param string      $newOwner Who holds it now.
	 *
	 * @return array<string, string|null>
	 */
	private function handoverSubject(OwnedRecord $record, string $newOwner): array {
		$object = $record->object;
		return [
			'objectTitle' => ($object->getName() ?? (string)$object->getUuid()),
			'objectUuid' => (string)$object->getUuid(),
			'previousOwner' => $record->previousOwner,
			'newOwner' => $newOwner,
			'actor' => ($this->guards->userSession->getUser()?->getUID() ?? $newOwner),
		];
	}//end handoverSubject()

	/**
	 * Whether a previous owner exists, differs from the new one, and is still a user.
	 *
	 * @param string|null $previousOwner The previous owner.
	 * @param string $newOwner The new owner.
	 *
	 * @return bool True when the previous owner should be told.
	 */
	private function shouldNotify(?string $previousOwner, string $newOwner): bool {
		if ($previousOwner === null || $previousOwner === '' || $previousOwner === $newOwner) {
			return false;
		}

		return $this->sources->directory->userManager->userExists($previousOwner);
	}//end shouldNotify()

}//end class
