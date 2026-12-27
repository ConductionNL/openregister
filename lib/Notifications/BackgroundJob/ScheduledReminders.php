<?php

/**
 * The reminder step of the scheduled notification sweep.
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
use OCA\OpenRegister\Notifications\Db\NotificationDedupeKey;
use OCA\OpenRegister\Notifications\Db\ReminderProgress;
use OCA\OpenRegister\Notifications\Service\Notification\ReminderDecision;
use OCA\OpenRegister\Notifications\Service\Notification\ReminderPlan;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterTarget;

/**
 * Arms, sends, repeats and stops the reminder of one scheduled rule on one object.
 *
 * Called by {@see ScheduledNotificationJob} for every object a rule with a
 * `reminder` block matches, in place of the fingerprint dedupe a plain
 * scheduled rule uses (design D-4). The stop condition is evaluated before
 * the send (D-5): when it holds, nothing is sent and the condition is
 * recorded on the rule's dedupe row, which then never re-arms.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class ScheduledReminders {

	/**
	 * Constructor.
	 *
	 * @param ScheduledObjectSources $sources The filter evaluator and the working calendars.
	 * @param ScheduledNotificationDelivery $delivery The dispatcher, the dedupe state and the logger.
	 */
	public function __construct(
		private readonly ScheduledObjectSources $sources,
		private readonly ScheduledNotificationDelivery $delivery,
	) {
	}//end __construct()

	/**
	 * Run the reminder of the fire's rule for one object the rule matched.
	 *
	 * @param ScheduledFire $fire The rule's fire, carrying the `reminder` block.
	 * @param ObjectEntity $object The object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function onMatch(ScheduledFire $fire, ObjectEntity $object): void {
		$evaluated = $this->evaluate(fire: $fire, object: $object);
		if ($evaluated === null) {
			return;
		}

		[$plan, $stored, $decision] = $evaluated;
		if ($decision->kind === ReminderDecision::DUE) {
			$this->due(fire: $fire, object: $object, plan: $plan, decision: $decision);
			return;
		}

		$this->keepSeen(fire: $fire, object: $object, decision: $decision, stored: $stored);
	}//end onMatch()

	/**
	 * Build the plan, read the stored progress and decide what the reminder does now.
	 *
	 * Null when the object has no uuid or the reminder could not be evaluated (logged).
	 *
	 * @param ScheduledFire $fire The fire.
	 * @param ObjectEntity $object The object.
	 *
	 * @return array{0: ReminderPlan, 1: ReminderProgress|null, 2: ReminderDecision}|null Plan, stored progress, decision.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function evaluate(ScheduledFire $fire, ObjectEntity $object): ?array {
		if ((string)$object->getUuid() === '') {
			return null;
		}

		$plan = new ReminderPlan(reminder: $fire->reminder, time: $this->sources->requireBusinessTime());
		try {
			$stored = ReminderProgress::fromState(state: $this->delivery->dedupeMapper->findByKey(key: $this->keyFor(fire: $fire, object: $object)));
			return [$plan, $stored, $this->decide(fire: $fire, object: $object, plan: $plan, stored: $stored)];
		} catch (\Throwable $e) {
			$this->warnNotEvaluated(fire: $fire, object: $object, error: $e);
			return null;
		}
	}//end evaluate()

	/**
	 * Log that the reminder could not be evaluated for the object.
	 *
	 * @param ScheduledFire $fire The fire.
	 * @param ObjectEntity $object The object.
	 * @param \Throwable $error Why it could not be evaluated.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function warnNotEvaluated(ScheduledFire $fire, ObjectEntity $object, \Throwable $error): void {
		$this->delivery->logger->warning(
			sprintf(
				'[ScheduledNotificationJob] reminder "%s" on object %s not evaluated: %s',
				$fire->name,
				(string)$object->getUuid(),
				$error->getMessage()
			)
		);
	}//end warnNotEvaluated()

	/**
	 * The plan's decision for the object, against its anchor value and the organisation's calendar.
	 *
	 * @param ScheduledFire $fire The fire.
	 * @param ObjectEntity $object The object.
	 * @param ReminderPlan $plan The plan.
	 * @param ReminderProgress|null $stored The progress stored before this sweep.
	 *
	 * @return ReminderDecision The decision.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function decide(ScheduledFire $fire, ObjectEntity $object, ReminderPlan $plan, ?ReminderProgress $stored): ReminderDecision {
		$calendar = $this->sources->calendarForPlan(plan: $plan, organisation: $object->getOrganisation());
		$data = (array)($object->getObject());
		return $plan->decide(anchorValue: ($data[$plan->anchor()] ?? null), stored: $stored, now: $fire->nowDt, calendar: $calendar);
	}//end decide()

	/**
	 * Not due: keep a stored row seen, so the retention sweep never forgets
	 * a reminder that was sent or stopped and lets it fire again.
	 *
	 * @param ScheduledFire $fire The fire.
	 * @param ObjectEntity $object The object.
	 * @param ReminderDecision $decision The decision that was not due.
	 * @param ReminderProgress|null $stored The progress stored before this sweep.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function keepSeen(ScheduledFire $fire, ObjectEntity $object, ReminderDecision $decision, ?ReminderProgress $stored): void {
		if ($decision->progress !== null && ($stored !== null || $decision->rearmed === true)) {
			$this->record(key: $this->keyFor(fire: $fire, object: $object), fire: $fire, progress: $decision->progress, dispatched: false);
		}
	}//end keepSeen()

	/**
	 * Evaluate the stop condition, then send the due reminder or record the stop.
	 *
	 * @param ScheduledFire $fire The fire.
	 * @param ObjectEntity $object The object.
	 * @param ReminderPlan $plan The plan.
	 * @param ReminderDecision $decision The due decision.
	 *
	 * @return void
	 */
	private function due(ScheduledFire $fire, ObjectEntity $object, ReminderPlan $plan, ReminderDecision $decision): void {
		$progress = $decision->progress;
		if ($progress === null) {
			return;
		}

		if ($this->stopConditionHolds(fire: $fire, object: $object, plan: $plan) === true) {
			$this->recordStop(fire: $fire, object: $object, plan: $plan, progress: $progress);
			return;
		}

		if ($this->dispatchReminder(fire: $fire, object: $object, sequence: $decision->sequence()) === true) {
			$sent = new ReminderProgress(fingerprint: $progress->fingerprint, sent: $decision->sequence());
			$this->record(key: $this->keyFor(fire: $fire, object: $object), fire: $fire, progress: $sent, dispatched: true);
			$fire->dispatched++;
		}
	}//end due()

	/**
	 * Whether the plan's stop condition holds for the object now.
	 *
	 * @param ScheduledFire $fire The fire.
	 * @param ObjectEntity $object The object.
	 * @param ReminderPlan $plan The plan.
	 *
	 * @return bool True when the reminder must stop instead of being sent.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function stopConditionHolds(ScheduledFire $fire, ObjectEntity $object, ReminderPlan $plan): bool {
		$stopWhen = $plan->stopWhen();
		if ($stopWhen === null) {
			return false;
		}

		$target = new ScheduledFilterTarget(objectData: (array)($object->getObject()), now: $fire->nowDt, types: $fire->types);
		return $this->sources->filterEvaluator->matchesTarget(filter: $stopWhen, target: $target) === true;
	}//end stopConditionHolds()

	/**
	 * Record that the reminder stopped, keeping how many were sent.
	 *
	 * @param ScheduledFire $fire The fire.
	 * @param ObjectEntity $object The object.
	 * @param ReminderPlan $plan The plan, which names the stop reason.
	 * @param ReminderProgress $progress The progress the stop builds on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function recordStop(ScheduledFire $fire, ObjectEntity $object, ReminderPlan $plan, ReminderProgress $progress): void {
		$stopped = new ReminderProgress(fingerprint: $progress->fingerprint, sent: $progress->sent, stopped: $plan->stopReason());
		$this->record(key: $this->keyFor(fire: $fire, object: $object), fire: $fire, progress: $stopped, dispatched: false);
		$fire->deduplicated++;
	}//end recordStop()

	/**
	 * Send the reminder; a failed send is logged and leaves the progress as it was.
	 *
	 * @param ScheduledFire $fire The fire.
	 * @param ObjectEntity $object The object.
	 * @param int $sequence Which reminder of the plan this is.
	 *
	 * @return bool True when the reminder was handed to the dispatcher.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function dispatchReminder(ScheduledFire $fire, ObjectEntity $object, int $sequence): bool {
		try {
			$this->delivery->dispatcher->dispatch($object, 'scheduled', ['notificationName' => $fire->name, 'reminderSequence' => $sequence]);
			return true;
		} catch (\Throwable $e) {
			$this->delivery->logger->warning(
				sprintf('[ScheduledNotificationJob] reminder "%s" dispatch failed for object %s: %s', $fire->name, (string)$object->getUuid(), $e->getMessage())
			);
			return false;
		}
	}//end dispatchReminder()

	/**
	 * The dedupe triple of the fire's rule and the object.
	 *
	 * @param ScheduledFire $fire The fire.
	 * @param ObjectEntity $object The object.
	 *
	 * @return NotificationDedupeKey The key.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function keyFor(ScheduledFire $fire, ObjectEntity $object): NotificationDedupeKey {
		return new NotificationDedupeKey(schemaId: $fire->schemaId, ruleKey: $fire->name, objectUuid: (string)$object->getUuid());
	}//end keyFor()

	/**
	 * Store the reminder's progress; a lost write is logged, not escalated.
	 *
	 * @param NotificationDedupeKey $key The triple.
	 * @param ScheduledFire $fire The fire.
	 * @param ReminderProgress $progress The progress.
	 * @param boolean $dispatched Whether this sweep sent a reminder.
	 *
	 * @return void
	 */
	private function record(NotificationDedupeKey $key, ScheduledFire $fire, ReminderProgress $progress, bool $dispatched): void {
		try {
			$this->delivery->dedupeMapper->recordReminder(key: $key, progress: $progress, now: $fire->seenAt, dispatched: $dispatched);
		} catch (\Throwable $e) {
			$this->delivery->logger->warning(
				sprintf('[ScheduledNotificationJob] reminder "%s" state not stored for object %s: %s', $fire->name, $key->objectUuid, $e->getMessage())
			);
		}
	}//end record()
}//end class
