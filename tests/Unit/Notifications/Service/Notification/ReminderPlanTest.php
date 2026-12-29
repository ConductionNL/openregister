<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Flow\Timer\BusinessTime;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculator;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use OCA\OpenRegister\Notifications\Db\ReminderProgress;
use OCA\OpenRegister\Notifications\Service\Notification\ReminderDecision;
use OCA\OpenRegister\Notifications\Service\Notification\ReminderPlan;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use PHPUnit\Framework\TestCase;

/**
 * A reminder's schedule, driven by an explicit clock.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
class ReminderPlanTest extends TestCase {

	private const CHASE = [
		'anchor' => 'requestedOn',
		'offset' => ['value' => 7, 'unit' => 'calendarDays'],
		'repeat' => ['interval' => ['value' => 7, 'unit' => 'calendarDays'], 'max' => 3],
		'stopWhen' => ['attachment' => ['operator' => 'exists']],
	];

	private static function at(string $when): DateTimeImmutable {
		return new DateTimeImmutable($when);
	}//end at()

	private static function calendar(): WorkingCalendar {
		return WorkingCalendar::fromArray(
			definition: ['slug' => 'werkdagen', 'hoursPerWorkingDay' => 8, 'workingWeekdays' => [1, 2, 3, 4, 5], 'dayStartsAt' => '09:00', 'timezone' => 'UTC']
		);
	}//end calendar()

	private function time(): BusinessTime {
		return new BusinessTime(calendars: $this->createMock(WorkingCalendarService::class), calculator: new SlaCalculator());
	}//end time()

	public function testAReminderCountsBusinessDaysBeforeTheHearing(): void {
		$plan = new ReminderPlan(reminder: ['anchor' => 'hearingDate', 'offset' => ['value' => -3, 'unit' => 'businessDays']], time: $this->time());

		// Hearing on Monday 15 March 2027: three business days before is Wednesday 10 March.
		$decision = $plan->at(now: self::at('2027-03-10T12:00:00Z'), calendar: self::calendar())->decide(anchorValue: '2027-03-15', stored: null);

		$this->assertTrue($plan->needsCalendar());
		$this->assertSame(ReminderDecision::DUE, $decision->kind);
		$this->assertSame('2027-03-10', $decision->dueAt?->format('Y-m-d'));
		$this->assertSame(1, $decision->sequence());
	}//end testAReminderCountsBusinessDaysBeforeTheHearing()

	public function testNotYetDueWaits(): void {
		$plan     = new ReminderPlan(reminder: self::CHASE, time: $this->time());
		$decision = $plan->at(now: self::at('2027-03-07T23:59:00Z'), calendar: null)->decide(anchorValue: '2027-03-01', stored: null);

		$this->assertSame(ReminderDecision::WAIT, $decision->kind);
		$this->assertSame('2027-03-08T00:00:00+00:00', $decision->dueAt?->format(DATE_ATOM));
	}//end testNotYetDueWaits()

	public function testBindingAClockGivesACopyAndAnUnboundPlanDecidesAgainstNow(): void {
		$plan  = new ReminderPlan(reminder: self::CHASE, time: $this->time());
		$bound = $plan->at(now: self::at('3000-01-01T00:00:00Z'));

		$this->assertNotSame($plan, $bound);
		$this->assertSame(ReminderDecision::DUE, $bound->decide(anchorValue: '2999-01-01', stored: null)->kind);
		// The plan itself stays unbound: today is long before 2999, so the reminder waits.
		$this->assertSame(ReminderDecision::WAIT, $plan->decide(anchorValue: '2999-01-01', stored: null)->kind);
	}//end testBindingAClockGivesACopyAndAnUnboundPlanDecidesAgainstNow()

	public function testAChaseRunsThreeTimesSevenDaysApartAndStops(): void {
		$plan   = new ReminderPlan(reminder: self::CHASE, time: $this->time());
		$stored = null;
		$sent   = [];
		// A daily sweep for a month while the condition stays unmet.
		for ($day = 0; $day < 31; $day++) {
			$now      = self::at('2027-03-01T06:00:00Z')->modify(sprintf('+%d days', $day));
			$decision = $plan->at(now: $now, calendar: null)->decide(anchorValue: '2027-03-01', stored: $stored);
			$stored   = $decision->progress;
			if ($decision->kind === ReminderDecision::DUE) {
				$sent[] = $now->format('Y-m-d') . '#' . $decision->sequence();
				$stored = new ReminderProgress(fingerprint: $stored->fingerprint, sent: $decision->sequence());
			}
		}

		$this->assertSame(['2027-03-08#1', '2027-03-15#2', '2027-03-22#3'], $sent);
		$this->assertSame(ReminderDecision::DONE, $plan->at(now: self::at('2027-04-30T00:00:00Z'), calendar: null)->decide(anchorValue: '2027-03-01', stored: $stored)->kind);
	}//end testAChaseRunsThreeTimesSevenDaysApartAndStops()

	public function testWithoutARepeatOneReminderIsSent(): void {
		$plan   = new ReminderPlan(reminder: ['anchor' => 'd', 'offset' => ['value' => 1, 'unit' => 'calendarDays']], time: $this->time());
		$sent   = new ReminderProgress(fingerprint: sha1('2027-03-01'), sent: 1);

		$this->assertSame(1, $plan->total());
		$this->assertSame(ReminderDecision::DONE, $plan->at(now: self::at('2027-06-01T00:00:00Z'), calendar: null)->decide(anchorValue: '2027-03-01', stored: $sent)->kind);
	}//end testWithoutARepeatOneReminderIsSent()

	public function testAMovedAnchorReArmsFromTheNewDate(): void {
		$plan   = new ReminderPlan(reminder: self::CHASE, time: $this->time());
		$stored = new ReminderProgress(fingerprint: sha1('2027-03-01'), sent: 3);

		// The hearing moved two weeks later: the count starts over from the new date.
		$decision = $plan->at(now: self::at('2027-03-16T00:00:00Z'), calendar: null)->decide(anchorValue: '2027-03-15', stored: $stored);

		$this->assertSame(ReminderDecision::WAIT, $decision->kind);
		$this->assertTrue($decision->rearmed);
		$this->assertSame(0, $decision->progress?->sent);
		$this->assertSame(sha1('2027-03-15'), $decision->progress?->fingerprint);
		$this->assertSame('2027-03-22', $decision->dueAt?->format('Y-m-d'));
	}//end testAMovedAnchorReArmsFromTheNewDate()

	public function testAStoppedReminderDoesNotReArm(): void {
		$plan    = new ReminderPlan(reminder: self::CHASE, time: $this->time());
		$stopped = new ReminderProgress(fingerprint: sha1('2027-03-01'), sent: 1, stopped: $plan->stopReason());

		foreach (['2027-03-01', '2027-04-01'] as $anchor) {
			$decision = $plan->at(now: self::at('2027-05-01T00:00:00Z'), calendar: null)->decide(anchorValue: $anchor, stored: $stopped);
			$this->assertSame(ReminderDecision::STOPPED, $decision->kind);
			$this->assertSame($stopped, $decision->progress);
		}
	}//end testAStoppedReminderDoesNotReArm()

	public function testAClearedAnchorArmsNothing(): void {
		$plan = new ReminderPlan(reminder: self::CHASE, time: $this->time());

		foreach ([null, '', 'someday', '2027-02-30', 12] as $value) {
			$this->assertSame(ReminderDecision::NO_ANCHOR, $plan->at(now: self::at('2027-05-01T00:00:00Z'), calendar: null)->decide(anchorValue: $value, stored: null)->kind);
		}
	}//end testAClearedAnchorArmsNothing()

	public function testTheStopReasonNamesTheCondition(): void {
		$plan = new ReminderPlan(reminder: self::CHASE, time: $this->time());

		$this->assertSame('stopWhen {"attachment":{"operator":"exists"}}', $plan->stopReason());
		$this->assertSame(['attachment' => ['operator' => 'exists']], $plan->stopWhen());
		$this->assertFalse($plan->needsCalendar());
	}//end testTheStopReasonNamesTheCondition()

	public function testTheAnchorIsTheDeclaredPropertyOrEmpty(): void {
		$this->assertSame('requestedOn', (new ReminderPlan(reminder: self::CHASE, time: $this->time()))->anchor());
		$this->assertSame('', (new ReminderPlan(reminder: ['offset' => ['value' => 1, 'unit' => 'calendarDays']], time: $this->time()))->anchor());
	}//end testTheAnchorIsTheDeclaredPropertyOrEmpty()

	public function testAMissingOrEmptyStopConditionIsNone(): void {
		$missing = new ReminderPlan(reminder: ['anchor' => 'd'], time: $this->time());
		$empty   = new ReminderPlan(reminder: ['anchor' => 'd', 'stopWhen' => []], time: $this->time());
		$scalar  = new ReminderPlan(reminder: ['anchor' => 'd', 'stopWhen' => 'attachment'], time: $this->time());

		$this->assertNull($missing->stopWhen());
		$this->assertNull($empty->stopWhen());
		$this->assertNull($scalar->stopWhen());
		$this->assertSame('stopWhen null', $empty->stopReason());
	}//end testAMissingOrEmptyStopConditionIsNone()

	public function testBusinessDaysWithoutACalendarAreRefused(): void {
		$plan = new ReminderPlan(reminder: ['anchor' => 'd', 'offset' => ['value' => -3, 'unit' => 'businessDays']], time: $this->time());

		$this->expectException(\Throwable::class);
		$plan->at(now: self::at('2027-03-15T00:00:00Z'), calendar: null)->decide(anchorValue: '2027-03-15', stored: null);
	}//end testBusinessDaysWithoutACalendarAreRefused()
}//end class
