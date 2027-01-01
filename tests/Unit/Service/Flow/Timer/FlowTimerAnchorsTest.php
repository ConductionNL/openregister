<?php

/**
 * Unit tests for FlowTimerAnchors: where an anchored timer falls once its offset is applied.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAnchors;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerScope;
use OCA\OpenRegister\Service\Flow\Timer\SlaAddition;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculatorInterface;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerAnchors::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowTimer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerScope::class)]
final class FlowTimerAnchorsTest extends TestCase {

	/**
	 * The addition the calculator was last asked for.
	 *
	 * @var SlaAddition|null
	 */
	private ?SlaAddition $asked = null;

	/**
	 * A working calendar on weekdays, eight hours a day.
	 *
	 * @param string $slug The calendar slug.
	 *
	 * @return WorkingCalendar The calendar.
	 */
	private function calendar(string $slug): WorkingCalendar {
		return WorkingCalendar::fromArray(['slug' => $slug, 'workingWeekdays' => [1, 2, 3, 4, 5], 'hoursPerWorkingDay' => 8, 'rules' => []]);
	}//end calendar()

	/**
	 * A calculator that records the addition it is asked for and answers a fixed instant.
	 *
	 * @return SlaCalculatorInterface The calculator.
	 */
	private function calculator(): SlaCalculatorInterface {
		$calculator = $this->createMock(SlaCalculatorInterface::class);
		$calculator->method('add')->willReturnCallback(function (SlaAddition $addition): DateTimeImmutable {
			$this->asked = $addition;
			return new DateTimeImmutable('2027-01-08T09:00:00+00:00');
		});
		return $calculator;
	}//end calculator()

	/**
	 * A timer anchored on 4 January 2027 with the given offset.
	 *
	 * @param integer|null $offset The anchor offset.
	 *
	 * @return FlowTimer The timer.
	 */
	private function timer(?int $offset): FlowTimer {
		$timer = new FlowTimer();
		$timer->setAnchorAt(new DateTime('2027-01-04T09:00:00+00:00'));
		$timer->setAnchorOffset($offset);
		$timer->setAnchorOffsetUnit('workingDays');
		$timer->setCalendarSlug('nl');
		$timer->setOrganisation('org-1');
		return $timer;
	}//end timer()

	/**
	 * The shifted due date adds the timer's offset to its anchor, on the timer's own calendar.
	 *
	 * @return void
	 */
	public function testShiftedAddsTheOffsetOnTheTimersCalendar(): void {
		$calendars = $this->createMock(WorkingCalendarService::class);
		$calendar  = $this->calendar('nl');
		$calendars->expects($this->once())->method('resolve')->with('nl', 'org-1')->willReturn($calendar);

		$due = (new FlowTimerAnchors($this->calculator(), $calendars))->shifted($this->timer(4));

		$this->assertSame('2027-01-08T09:00:00+00:00', $due->format(DATE_ATOM));
		$this->assertSame('2027-01-04T09:00:00+00:00', $this->asked->start->format(DATE_ATOM));
		$this->assertSame(4.0, $this->asked->value);
		$this->assertSame('workingDays', $this->asked->unit);
		$this->assertSame($calendar, $this->asked->calendar());
	}//end testShiftedAddsTheOffsetOnTheTimersCalendar()

	/**
	 * A moved anchor carries the prior offset onto the new anchor, on the scope's calendar.
	 *
	 * @return void
	 */
	public function testMovedCarriesThePriorOffsetToTheNewAnchor(): void {
		$anchors = new FlowTimerAnchors($this->calculator(), $this->createMock(WorkingCalendarService::class));
		$act     = new FlowTimerAct(
			actor: 'alice',
			now: new DateTimeImmutable('2027-01-05T10:00:00+00:00'),
			when: new DateTime('2027-01-06T12:00:00+00:00')
		);

		$calendar = $this->calendar('be');
		$due      = $anchors->moved(new FlowTimerScope($this->timer(2), $calendar), $act);

		$this->assertSame('2027-01-08T09:00:00+00:00', $due->format(DATE_ATOM));
		$this->assertSame('2027-01-06T12:00:00+00:00', $this->asked->start->format(DATE_ATOM));
		$this->assertSame(2.0, $this->asked->value);
		$this->assertSame($calendar, $this->asked->calendar());
	}//end testMovedCarriesThePriorOffsetToTheNewAnchor()

	/**
	 * A timer without an offset is due at the new anchor itself, without asking the calculator.
	 *
	 * @return void
	 */
	public function testMovedWithoutAnOffsetIsDueAtTheNewAnchor(): void {
		$calculator = $this->createMock(SlaCalculatorInterface::class);
		$calculator->expects($this->never())->method('add');
		$anchors = new FlowTimerAnchors($calculator, $this->createMock(WorkingCalendarService::class));
		$act     = new FlowTimerAct(actor: null, now: new DateTimeImmutable('2027-01-05T10:00:00+00:00'), when: new DateTime('2027-01-06T12:00:00+00:00'));

		$due = $anchors->moved(new FlowTimerScope($this->timer(null), $this->calendar('nl')), $act);

		$this->assertSame('2027-01-06T12:00:00+00:00', $due->format(DATE_ATOM));
	}//end testMovedWithoutAnOffsetIsDueAtTheNewAnchor()
}//end class
