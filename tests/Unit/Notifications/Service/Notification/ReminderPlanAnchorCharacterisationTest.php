<?php

/**
 * Characterisation of how a reminder plan reads its anchor and re-arms.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use DateTimeImmutable;
use OCA\OpenRegister\Notifications\Db\ReminderProgress;
use OCA\OpenRegister\Notifications\Service\Notification\ReminderDecision;
use OCA\OpenRegister\Notifications\Service\Notification\ReminderPlan;
use OCA\OpenRegister\Service\Flow\Timer\BusinessTime;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculator;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use PHPUnit\Framework\TestCase;

/**
 * Pins the anchor parsing and the progress a decision starts from.
 */
class ReminderPlanAnchorCharacterisationTest extends TestCase {

	private function plan(): ReminderPlan {
		return new ReminderPlan(
			reminder: [
				'anchor' => 'due',
				'offset' => ['value' => 1, 'unit' => 'calendarDays'],
				'repeat' => ['interval' => ['value' => 1, 'unit' => 'calendarDays'], 'max' => 2],
			],
			time: new BusinessTime(calendars: $this->createMock(WorkingCalendarService::class), calculator: new SlaCalculator())
		);
	}

	private static function amsterdam(): WorkingCalendar {
		return WorkingCalendar::fromArray(
			definition: [
				'slug'               => 'ams',
				'hoursPerWorkingDay' => 8,
				'workingWeekdays'    => [1, 2, 3, 4, 5],
				'dayStartsAt'        => '09:00',
				'timezone'           => 'Europe/Amsterdam',
			]
		);
	}

	public function testValuesThatHoldNoDateArmNothing(): void {
		$now = new DateTimeImmutable('2027-01-01T00:00:00Z');
		foreach ([null, 5, '', '   ', '2027-02-30', 'soon'] as $value) {
			$decision = $this->plan()->at(now: $now, calendar: null)->decide(anchorValue: $value, stored: null);
			self::assertSame(ReminderDecision::NO_ANCHOR, $decision->kind, var_export($value, true));
		}
	}

	public function testADateWithoutATimeIsMidnightInTheCalendarZoneOrUtc(): void {
		$now = new DateTimeImmutable('2027-01-01T00:00:00Z');

		$utc = $this->plan()->at(now: $now, calendar: null)->decide(anchorValue: ' 2027-03-01 ', stored: null);
		self::assertSame('2027-03-02T00:00:00+00:00', $utc->dueAt?->format(DATE_ATOM));

		$ams = $this->plan()->at(now: $now, calendar: self::amsterdam())->decide(anchorValue: '2027-03-01', stored: null);
		self::assertSame('2027-03-02T00:00:00+01:00', $ams->dueAt?->format(DATE_ATOM));

		$time = $this->plan()->at(now: $now, calendar: null)->decide(anchorValue: '2027-03-01T10:00:00Z', stored: null);
		self::assertSame('2027-03-02T10:00:00+00:00', $time->dueAt?->format(DATE_ATOM));
	}

	public function testTheSameAnchorKeepsTheStoredProgress(): void {
		$stored   = new ReminderProgress(fingerprint: sha1('2027-03-01'), sent: 1);
		$decision = $this->plan()->at(now: new DateTimeImmutable('2027-03-03T00:00:00Z'), calendar: null)->decide(anchorValue: '2027-03-01', stored: $stored);

		self::assertSame($stored, $decision->progress);
		self::assertFalse($decision->rearmed);
		self::assertSame(ReminderDecision::DUE, $decision->kind);
	}

	public function testAMovedAnchorStartsTheCountOver(): void {
		$stored   = new ReminderProgress(fingerprint: sha1('2027-03-01'), sent: 2);
		$decision = $this->plan()->at(now: new DateTimeImmutable('2027-03-03T00:00:00Z'), calendar: null)->decide(anchorValue: '2027-04-01', stored: $stored);

		self::assertNotSame($stored, $decision->progress);
		self::assertSame(0, $decision->progress?->sent);
		self::assertTrue($decision->rearmed);
		self::assertSame(ReminderDecision::WAIT, $decision->kind);
	}

	public function testEverySentReminderIsDoneWithoutRearming(): void {
		$stored   = new ReminderProgress(fingerprint: sha1('2027-03-01'), sent: 2);
		$decision = $this->plan()->at(now: new DateTimeImmutable('2027-03-03T00:00:00Z'), calendar: null)->decide(anchorValue: '2027-03-01', stored: $stored);

		self::assertSame(ReminderDecision::DONE, $decision->kind);
		self::assertFalse($decision->rearmed);
	}

	public function testDueExactlyAtTheMomentIsDue(): void {
		$decision = $this->plan()->at(now: new DateTimeImmutable('2027-03-02T00:00:00Z'), calendar: null)->decide(anchorValue: '2027-03-01', stored: null);

		self::assertSame(ReminderDecision::DUE, $decision->kind);
	}
}//end class
