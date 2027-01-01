<?php

/**
 * Tail tests for VeventCodec: an alarm that is not a display alarm.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/integration-calendar/spec.md#requirement-created-events-can-carry-a-reminder-req-cal-inb-005
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\CalendarEvent;

use OCA\OpenRegister\Service\CalendarEvent\CalendarObjectAddress;
use OCA\OpenRegister\Service\CalendarEvent\VeventCodec;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Reader;

/**
 * The reminder is read from the first DISPLAY alarm; others are passed over.
 */
#[CoversClass(\OCA\OpenRegister\Service\CalendarEvent\VeventCodec::class)]
#[UsesClass(\OCA\OpenRegister\Service\CalendarEvent\CalendarObjectAddress::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class VeventCodecTailTest extends TestCase {

	/**
	 * An AUDIO alarm before the DISPLAY alarm does not set the reminder.
	 *
	 * @return void
	 */
	public function testANonDisplayAlarmIsSkipped(): void {
		$vevent = Reader::read(
			"BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:uid-9\r\nSUMMARY:Hearing\r\nDTSTART:20270301T090000Z\r\n"
			."BEGIN:VALARM\r\nACTION:AUDIO\r\nTRIGGER:-PT5M\r\nEND:VALARM\r\n"
			."BEGIN:VALARM\r\nACTION:DISPLAY\r\nTRIGGER:-PT30M\r\nDESCRIPTION:x\r\nEND:VALARM\r\n"
			."END:VEVENT\r\nEND:VCALENDAR\r\n"
		)->VEVENT;

		$event = (new VeventCodec())->eventArrayAt($vevent, new CalendarObjectAddress('cal-1', 'uid-9.ics'));

		$this->assertSame(30, $event['reminderMinutesBefore']);
	}//end testANonDisplayAlarmIsSkipped()
}//end class
