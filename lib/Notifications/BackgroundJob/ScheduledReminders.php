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
use OCA\OpenRegister\Notifications\Db\ReminderProgress;
use OCA\OpenRegister\Notifications\Service\Notification\ReminderDecision;
use OCA\OpenRegister\Notifications\Service\Notification\ReminderPlan;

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
	 * The stored state and the dispatch of the reminders.
	 *
	 * @var ReminderLedger
	 */
	private readonly ReminderLedger $ledger;

	/**
	 * Constructor.
	 *
	 * @param ScheduledObjectSources        $sources  The filter evaluator and the working calendars.
	 * @param ScheduledNotificationDelivery $delivery The dispatcher, the dedupe state and the logger.
	 */
	public function __construct(
		private readonly ScheduledObjectSources $sources,
		ScheduledNotificationDelivery $delivery,
	) {
		$this->ledger = new ReminderLedger(delivery: $delivery);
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
			$this->ledger->keep(hit: new ReminderHit(fire: $fire, object: $object), progress: $decision->progress);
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
			[$stored, $decision] = $this->decide(fire: $fire, object: $object, plan: $plan);
		} catch (\Throwable $e) {
			$this->ledger->warn(rule: $fire->name, message: sprintf('on object %s not evaluated: %s', (string)$object->getUuid(), $e->getMessage()));
			return null;
		}

		return [$plan, $stored, $decision];
	}//end evaluate()

	/**
	 * Decide one object's reminder: its stored progress, and what the plan says to do now.
	 *
	 * @param ScheduledFire $fire   The firing rule and the moment it fires.
	 * @param ObjectEntity  $object The object.
	 * @param ReminderPlan  $plan   The reminder's plan.
	 *
	 * @return array{0: ReminderProgress|null, 1: ReminderDecision}
	 *
	 * @throws \Throwable When the progress, the calendar or the decision cannot be read.
	 */
	private function decide(ScheduledFire $fire, ObjectEntity $object, ReminderPlan $plan): array {
		$stored   = $this->ledger->stored(fire: $fire, object: $object);
		$calendar = $this->sources->calendarForPlan(plan: $plan, organisation: $object->getOrganisation());
		$decision = $plan->at(now: $fire->nowDt, calendar: $calendar)
			->decide(anchorValue: $this->anchorOf(plan: $plan, object: $object), stored: $stored);

		return [$stored, $decision];
	}//end decide()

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
		if ($this->ledger->send(object: $hit->object, payload: ['notificationName' => $hit->fire->name, 'reminderSequence' => $sequence]) === true) {
			$this->ledger->sent(hit: $hit, progress: $progress->sentAs(sequence: $sequence));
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
		if ($this->sources->stopHolds(plan: $due->plan, hit: $hit) === false) {
			return false;
		}

		$progress = $due->decision->progress?->stoppedBy(reason: $due->plan->stopReason());
		if ($progress !== null) {
			$this->ledger->keep(hit: $hit, progress: $progress);
		}

		$hit->fire->deduplicated++;
		return true;
	}//end stopped()
}//end class
