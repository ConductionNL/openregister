<?php

/**
 * The stored state and the dispatch of scheduled reminders.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\Notifications\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\BackgroundJob;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Db\DedupeSighting;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeKey;
use OCA\OpenRegister\Notifications\Db\ReminderProgress;
use OCA\OpenRegister\Notifications\Db\ReminderSighting;

/**
 * Reads and writes a reminder's progress on its dedupe row, and sends the reminder.
 *
 * Split out of {@see ScheduledReminders}, which decides what happens to a
 * reminder; this class does the I/O for it. A failed send or a lost write is
 * logged, never escalated, so one object cannot stop the sweep.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final readonly class ReminderLedger {

	/**
	 * Constructor.
	 *
	 * @param ScheduledNotificationDelivery $delivery The dispatcher, the dedupe state and the logger.
	 */
	public function __construct(
		private ScheduledNotificationDelivery $delivery,
	) {
	}//end __construct()

	/**
	 * The progress stored for the fire's rule on one object, or null when none is.
	 *
	 * A failing read is not caught here: the caller logs it for the object.
	 *
	 * @param ScheduledFire $fire   The fire.
	 * @param ObjectEntity  $object The object.
	 *
	 * @return ReminderProgress|null
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function stored(ScheduledFire $fire, ObjectEntity $object): ?ReminderProgress {
		return ReminderProgress::fromState(state: $this->delivery->dedupeMapper->findByKey(key: $this->keyFor(fire: $fire, object: $object)));
	}//end stored()

	/**
	 * Store the reminder's progress for a sweep that sent no reminder.
	 *
	 * @param ReminderHit      $hit      The fire and the object it matched.
	 * @param ReminderProgress $progress The progress to store.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function keep(ReminderHit $hit, ReminderProgress $progress): void {
		$this->record(hit: $hit, write: new ReminderWrite(progress: $progress, dispatched: false));
	}//end keep()

	/**
	 * Store the reminder's progress for a sweep that sent the reminder.
	 *
	 * @param ReminderHit      $hit      The fire and the object it matched.
	 * @param ReminderProgress $progress The progress to store, already marked as sent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function sent(ReminderHit $hit, ReminderProgress $progress): void {
		$this->record(hit: $hit, write: new ReminderWrite(progress: $progress, dispatched: true));
	}//end sent()

	/**
	 * Store the reminder's progress; a lost write is logged, not escalated.
	 *
	 * @param ReminderHit   $hit   The fire and the object it matched.
	 * @param ReminderWrite $write The progress to store, and whether this sweep sent a reminder.
	 *
	 * @return void
	 */
	private function record(ReminderHit $hit, ReminderWrite $write): void {
		$key = $this->keyFor(fire: $hit->fire, object: $hit->object);
		try {
			$seen = new DedupeSighting(fingerprint: $write->progress->fingerprint, now: $hit->fire->seenAt, dispatched: $write->dispatched);
			$this->delivery->dedupeMapper->recordReminder(key: $key, sighting: new ReminderSighting(progress: $write->progress, seen: $seen));
		} catch (\Throwable $e) {
			$this->warn(rule: $hit->fire->name, message: sprintf('state not stored for object %s: %s', $key->objectUuid, $e->getMessage()));
		}
	}//end record()

	/**
	 * Send the reminder; a failed dispatch is logged and reported as not sent.
	 *
	 * @param ObjectEntity                                               $object  The object.
	 * @param array{notificationName: string, reminderSequence: integer} $payload The dispatch context.
	 *
	 * @return boolean True when the dispatcher took the reminder.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function send(ObjectEntity $object, array $payload): bool {
		try {
			$this->delivery->dispatcher->dispatch($object, 'scheduled', $payload);
		} catch (\Throwable $e) {
			$this->warn(rule: $payload['notificationName'], message: sprintf('dispatch failed for object %s: %s', $object->getUuid(), $e->getMessage()));
			return false;
		}

		return true;
	}//end send()

	/**
	 * Log a warning about a rule's reminder.
	 *
	 * @param string $rule    The rule's name.
	 * @param string $message What happened, after the rule's name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function warn(string $rule, string $message): void {
		$this->delivery->logger->warning(sprintf('[ScheduledNotificationJob] reminder "%s" %s', $rule, $message));
	}//end warn()

	/**
	 * The dedupe triple of the fire's rule on one object.
	 *
	 * @param ScheduledFire $fire   The fire.
	 * @param ObjectEntity  $object The object.
	 *
	 * @return NotificationDedupeKey
	 */
	private function keyFor(ScheduledFire $fire, ObjectEntity $object): NotificationDedupeKey {
		return new NotificationDedupeKey(schemaId: $fire->schemaId, ruleKey: $fire->name, objectUuid: (string)$object->getUuid());
	}//end keyFor()
}//end class
