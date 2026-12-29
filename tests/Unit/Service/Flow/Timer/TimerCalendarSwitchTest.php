<?php

/**
 * TimerCalendarSwitchTest: when an object moves to another record type, only a
 * timer whose calendar its record type named follows it, and the switch writes
 * the new calendar and scope onto the timer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-move-between-registers-and-schemas-without-changing-identity
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Service\Flow\Timer\TimerCalendarSwitch;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for TimerCalendarSwitch.
 */
class TimerCalendarSwitchTest extends TestCase {
	/**
	 * A timer with the given calendar and recorded calendar scope.
	 *
	 * @param string|null $calendarSlug The timer's calendar.
	 * @param array<mixed>|null $metadata The timer's metadata.
	 *
	 * @return FlowTimer The timer.
	 */
	private function timer(?string $calendarSlug, ?array $metadata): FlowTimer {
		$timer = new FlowTimer();
		$timer->setCalendarSlug($calendarSlug);
		$timer->setMetadata($metadata);

		return $timer;
	}//end timer()

	/**
	 * A timer whose calendar was named by its record type.
	 *
	 * @param string|null $calendarSlug The timer's calendar.
	 *
	 * @return FlowTimer The timer.
	 */
	private function recordTypeTimer(?string $calendarSlug = 'old-cal'): FlowTimer {
		return $this->timer(
			$calendarSlug,
			['workingCalendar' => ['scope' => 'recordType', 'recordType' => 'old-schema', 'person' => 'alice'], 'other' => 1]
		);

	}//end recordTypeTimer()

	/**
	 * A calendar written on the timer itself, or no recorded scope, does not follow the object.
	 *
	 * @return void
	 */
	public function testTimerNotNamedByItsRecordTypeNeedsNoSwitch(): void {
		$this->assertNull(TimerCalendarSwitch::forTimer($this->timer('own-cal', null), 'new-cal', 'new-schema'));
		$this->assertNull(
			TimerCalendarSwitch::forTimer(
				$this->timer('own-cal', ['workingCalendar' => ['scope' => 'timer']]),
				'new-cal',
				'new-schema'
			)
		);
		$this->assertNull(
			TimerCalendarSwitch::forTimer(
				$this->timer('own-cal', ['workingCalendar' => 'not-an-array']),
				'new-cal',
				'new-schema'
			)
		);

	}//end testTimerNotNamedByItsRecordTypeNeedsNoSwitch()

	/**
	 * A record-type timer whose target names the same calendar needs no switch.
	 *
	 * @return void
	 */
	public function testSameCalendarNeedsNoSwitch(): void {
		$this->assertNull(TimerCalendarSwitch::forTimer($this->recordTypeTimer('cal'), 'cal', 'new-schema'));

	}//end testSameCalendarNeedsNoSwitch()

	/**
	 * A blank calendar on the target counts as none; a timer already without one needs no switch.
	 *
	 * @return void
	 */
	public function testBlankTargetCalendarCountsAsNone(): void {
		$this->assertNull(TimerCalendarSwitch::forTimer($this->recordTypeTimer(null), '   ', 'new-schema'));

		$switch = TimerCalendarSwitch::forTimer($this->recordTypeTimer('old-cal'), '  ', 'new-schema');
		$this->assertNotNull($switch);
		$this->assertNull($switch->calendarSlug);
		$this->assertSame('new-schema', $switch->recordType);

	}//end testBlankTargetCalendarCountsAsNone()

	/**
	 * A record-type timer moving to a type with another calendar switches to it, keeping the
	 * rest of its metadata and scope.
	 *
	 * @return void
	 */
	public function testSwitchToTheTargetsCalendar(): void {
		$timer = $this->recordTypeTimer('old-cal');
		$switch = TimerCalendarSwitch::forTimer($timer, 'new-cal', 'new-schema');
		$this->assertNotNull($switch);
		$this->assertSame('new-cal', $switch->calendarSlug);

		$switch->applyTo($timer);

		$this->assertSame('new-cal', $timer->getCalendarSlug());
		$this->assertSame(
			['other' => 1, 'workingCalendar' => ['person' => 'alice', 'scope' => 'recordType', 'recordType' => 'new-schema']],
			$timer->getMetadata()
		);

	}//end testSwitchToTheTargetsCalendar()

	/**
	 * Without a target calendar the record-type part of the scope is removed, so the timer
	 * falls back to its unit or the instance; other scope entries stay.
	 *
	 * @return void
	 */
	public function testNoTargetCalendarDropsTheRecordTypeScope(): void {
		$timer = $this->recordTypeTimer('old-cal');
		$switch = TimerCalendarSwitch::forTimer($timer, null, 'new-schema');
		$this->assertNotNull($switch);

		$switch->applyTo($timer);

		$this->assertNull($timer->getCalendarSlug());
		$this->assertSame(['other' => 1, 'workingCalendar' => ['person' => 'alice']], $timer->getMetadata());

	}//end testNoTargetCalendarDropsTheRecordTypeScope()

	/**
	 * When nothing else was in the scope, the whole scope entry is removed.
	 *
	 * @return void
	 */
	public function testEmptyScopeIsRemoved(): void {
		$timer = $this->timer('old-cal', ['workingCalendar' => ['scope' => 'recordType', 'recordType' => 'old-schema']]);
		$switch = TimerCalendarSwitch::forTimer($timer, null, 'new-schema');
		$this->assertNotNull($switch);

		$switch->applyTo($timer);

		$this->assertSame([], $timer->getMetadata());

	}//end testEmptyScopeIsRemoved()

	/**
	 * Applied to a timer with no metadata or a malformed scope, the switch writes a clean scope.
	 *
	 * @return void
	 */
	public function testApplyToTimerWithoutUsableScope(): void {
		$switch = TimerCalendarSwitch::forTimer($this->recordTypeTimer('old-cal'), 'new-cal', 'new-schema');
		$this->assertNotNull($switch);

		$bare = $this->timer(null, null);
		$switch->applyTo($bare);
		$this->assertSame('new-cal', $bare->getCalendarSlug());
		$this->assertSame(['workingCalendar' => ['scope' => 'recordType', 'recordType' => 'new-schema']], $bare->getMetadata());

		$malformed = $this->timer(null, ['workingCalendar' => 'broken']);
		$switch->applyTo($malformed);
		$this->assertSame(['workingCalendar' => ['scope' => 'recordType', 'recordType' => 'new-schema']], $malformed->getMetadata());

	}//end testApplyToTimerWithoutUsableScope()
}//end class
