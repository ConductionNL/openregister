<?php

/**
 * CalendarEventScan: finding the events in a calendar that mention a needle.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\CalendarEvent;

use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Service\CalendarEvent\CalendarEventScan;
use OCA\OpenRegister\Service\CalendarEvent\CalendarVevents;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers which calendar objects the scan keeps, skips and logs.
 */
class CalendarEventScanTest extends TestCase {

	/**
	 * A VEVENT calendar object for an object uuid.
	 *
	 * @param string $uid    The event UID.
	 * @param string $object The linked object uuid.
	 *
	 * @return string
	 */
	private static function vevent(string $uid, string $object): string {
		return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//t//t//EN\r\nBEGIN:VEVENT\r\nUID:" . $uid . "\r\nDTSTAMP:20260101T000000Z\r\n"
			. "DTSTART:20260105T090000Z\r\nX-OPENREGISTER-OBJECT:" . $object . "\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
	}

	public function testKeepsMatchingEventsSkipsOthersAndLogsBrokenOnes(): void {
		$objects = [
			'a.ics' => ['calendardata' => self::vevent('a', 'obj-1')],
			'b.ics' => ['calendardata' => self::vevent('b', 'obj-2')],
			'c.ics' => ['calendardata' => "BEGIN:VCALENDAR\r\nBEGIN:VTODO\r\nX-OPENREGISTER-OBJECT:obj-1\r\nEND:VTODO\r\nEND:VCALENDAR\r\n"],
			'd.ics' => ['calendardata' => "VEVENT obj-1 not a calendar at all"],
			'e.ics' => null,
		];
		$dav = $this->createMock(CalDavBackend::class);
		$dav->method('getCalendarObjects')->with(9)->willReturn(array_map(static fn (string $uri): array => ['uri' => $uri], array_keys($objects)));
		$dav->method('getCalendarObject')->willReturnCallback(static fn ($calendarId, string $uri) => $objects[$uri]);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringStartsWith('Failed to parse calendar event: '), ['uri' => 'd.ics']);

		$events = (new CalendarEventScan($dav, new CalendarVevents($dav), $logger))->parsedEventsIn(9, 'obj-1');

		$this->assertSame(['a.ics'], array_column($events, 'id'));
		$this->assertSame('obj-1', $events[0]['objectUuid']);
		$this->assertSame('9', (string)$events[0]['calendarId']);
	}
}
