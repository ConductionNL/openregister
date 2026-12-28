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
use OCA\OpenRegister\Notifications\Db\DedupeSighting;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeKey;
use OCA\OpenRegister\Notifications\Db\ReminderProgress;
use OCA\OpenRegister\Notifications\Db\ReminderSighting;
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
	 * @param ScheduledObjectSources        $sources  The filter evaluator and the working calendars.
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
	 * @param ScheduledFire $fire   The rule's fire, carrying the `reminder` block.
	 * @param ObjectEntity  $object The object.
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
			$this->due(hit: new ReminderHit(fire: $fire, object: $object), due: new ReminderDue(plan: $plan, decision: $decision));
			return;
		}

		if ($this->keepsSeen(decision: $decision, stored: $stored) === true) {
			$this->record(hit: new ReminderHit(fire: $fire, object: $object), write: new ReminderWrite(progress: $decision->progress, dispatched: false));
		}
	}//end onMatch()

	/**
	 * The rule's plan, the stored progress and the decision for one object.
	 *
	 * Null for an object without a UUID, and for one whose reminder could not be
	 * evaluated (logged). A missing business-time service is not caught here.
	 *
	 * @param ScheduledFire $fire   The fire.
	 * @param ObjectEntity  $object The object.
	 *
	 * @return array{0: ReminderPlan, 1: ReminderProgress|null, 2: ReminderDecision}|null
	 */
	private function evaluate(ScheduledFire $fire, ObjectEntity $object): ?array {
		if ((string)$object->getUuid() === '') {
			return null;
		}

		$plan = new ReminderPlan(reminder: $fire->reminder, time: $this->sources->requireBusinessTime());
		try {
			$stored   = ReminderProgress::fromState(state: $this->delivery->dedupeMapper->findByKey(key: $this->keyFor(fire: $fire, object: $object)));
			$calendar = $this->sources->calendarForPlan(plan: $plan, organisation: $object->getOrganisation());
			$decision = $plan->decide(anchorValue: $this->anchorOf(plan: $plan, object: $object), stored: $stored, now: $fire->nowDt, calendar: $calendar);
		} catch (\Throwable $e) {
			$this->warn(rule: $fire->name, message: sprintf('on object %s not evaluated: %s', (string)$object->getUuid(), $e->getMessage()));
			return null;
		}

		return [$plan, $stored, $decision];
	}//end evaluate()

	/**
	 * The value of the plan's anchor property on the object, or null without one.
	 *
	 * @param ReminderPlan $plan   The plan.
	 * @param ObjectEntity $object The object.
	 *
	 * @return mixed
	 */
	private function anchorOf(ReminderPlan $plan, ObjectEntity $object): mixed {
		return ((array)$object->getObject())[$plan->anchor()] ?? null;
	}//end anchorOf()

	/**
	 * Whether a reminder that is not due keeps its row seen.
	 *
	 * A stored row, or one the decision re-armed, is touched every sweep, so the
	 * retention sweep never forgets a reminder that was sent or stopped and lets
	 * it fire again.
	 *
	 * @param ReminderDecision      $decision The decision.
	 * @param ReminderProgress|null $stored   The stored progress, if any.
	 *
	 * @return boolean
	 *
	 * @psalm-assert-if-true   ReminderProgress $decision->progress
	 * @phpstan-assert-if-true ReminderProgress $decision->progress
	 */
	private function keepsSeen(ReminderDecision $decision, ?ReminderProgress $stored): bool {
		return $decision->progress !== null && ($stored !== null || $decision->rearmed === true);
	}//end keepsSeen()

	/**
	 * Evaluate the stop condition, then send the due reminder or record the stop.
	 *
	 * @param ReminderHit $hit The fire and the object it matched.
	 * @param ReminderDue $due The plan and the due decision, carrying its progress.
	 *
	 * @return void
	 */
	private function due(ReminderHit $hit, ReminderDue $due): void {
		$progress = $due->decision->progress;
		if ($progress === null) {
			return;
		}

		if ($this->stopped(hit: $hit, due: $due) === true) {
			return;
		}

		$sequence = $due->decision->sequence();
		if ($this->send(object: $hit->object, payload: ['notificationName' => $hit->fire->name, 'reminderSequence' => $sequence]) === true) {
			$this->record(hit: $hit, write: new ReminderWrite(progress: $progress->sentAs(sequence: $sequence), dispatched: true));
			$hit->fire->dispatched++;
		}
	}//end due()

	/**
	 * Record a due reminder whose plan's stop condition holds as stopped, and count it.
	 *
	 * @param ReminderHit $hit The fire and the object it matched.
	 * @param ReminderDue $due The plan and the due decision; its progress is not null.
	 *
	 * @return boolean True when the reminder stopped and was recorded so.
	 */
	private function stopped(ReminderHit $hit, ReminderDue $due): bool {
		if ($this->stops(plan: $due->plan, target: $this->targetFor(fire: $hit->fire, object: $hit->object)) === false) {
			return false;
		}

		$progress = $due->decision->progress?->stoppedBy(reason: $due->plan->stopReason());
		if ($progress !== null) {
			$this->record(hit: $hit, write: new ReminderWrite(progress: $progress, dispatched: false));
		}

		$hit->fire->deduplicated++;
		return true;
	}//end stopped()

	/**
	 * Whether the plan's stop condition holds for the object; never without one.
	 *
	 * @param ReminderPlan          $plan   The plan.
	 * @param ScheduledFilterTarget $target The object as the filter sees it.
	 *
	 * @return boolean
	 */
	private function stops(ReminderPlan $plan, ScheduledFilterTarget $target): bool {
		$stopWhen = $plan->stopWhen();

		return $stopWhen !== null && $this->sources->filterEvaluator->matchesTarget(filter: $stopWhen, target: $target) === true;
	}//end stops()

	/**
	 * Send the reminder; a failed dispatch is logged and reported as not sent.
	 *
	 * @param ObjectEntity                                                    $object  The object.
	 * @param array{notificationName: string, reminderSequence: integer} $payload The dispatch context.
	 *
	 * @return boolean True when the dispatcher took the reminder.
	 */
	private function send(ObjectEntity $object, array $payload): bool {
		try {
			$this->delivery->dispatcher->dispatch($object, 'scheduled', $payload);
		} catch (\Throwable $e) {
			$this->warn(rule: $payload['notificationName'], message: sprintf('dispatch failed for object %s: %s', $object->getUuid(), $e->getMessage()));
			return false;
		}

		return true;
	}//end send()

	/**
	 * Store the reminder's progress; a lost write is logged, not escalated.
	 *
	 * @param ReminderHit   $hit   The fire and the object it matched.
	 * @param ReminderWrite $write The progress, and whether this sweep sent a reminder.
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

	/**
	 * The object as the stop condition's filter sees it.
	 *
	 * @param ScheduledFire $fire   The fire.
	 * @param ObjectEntity  $object The object.
	 *
	 * @return ScheduledFilterTarget
	 */
	private function targetFor(ScheduledFire $fire, ObjectEntity $object): ScheduledFilterTarget {
		return new ScheduledFilterTarget(objectData: (array)($object->getObject()), now: $fire->nowDt, types: $fire->types);
	}//end targetFor()

	/**
	 * Log a warning about a rule's reminder.
	 *
	 * @param string $rule    The rule's name.
	 * @param string $message What happened, after the rule's name.
	 *
	 * @return void
	 */
	private function warn(string $rule, string $message): void {
		$this->delivery->logger->warning(sprintf('[ScheduledNotificationJob] reminder "%s" %s', $rule, $message));
	}//end warn()
}//end class
