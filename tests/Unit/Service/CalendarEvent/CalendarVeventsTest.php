<?php

/**
 * CalendarVevents: writing, linking and unlinking stored VEVENTs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\CalendarEvent;

use DateTime;
use Exception;
use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Service\CalendarEvent\CalendarVevents;
use OCA\OpenRegister\Service\CalendarObjectRef;
use OCA\OpenRegister\Service\LinkTarget;
use OCA\OpenRegister\Service\StoredEvent;
use PHPUnit\Framework\TestCase;

/**
 * Covers the VEVENT reads and writes the calendar service delegates.
 */
class CalendarVeventsTest extends TestCase {

	private const LINKED = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//t//t//EN\r\nBEGIN:VEVENT\r\nUID:ev-1\r\nDTSTAMP:20260101T000000Z\r\n"
		. "DTSTART:20260105T090000Z\r\nSUMMARY:Hoorzitting\r\nX-OPENREGISTER-REGISTER:3\r\nX-OPENREGISTER-SCHEMA:4\r\n"
		. "X-OPENREGISTER-OBJECT:obj-9\r\nLINK;LINKREL=related:https://example.org/apps/openregister/obj-9\r\n"
		. "LINK;LINKREL=related:https://example.org/other\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

	public function testCreateWritesALinkedEventAndReturnsIt(): void {
		$dav = $this->createMock(CalDavBackend::class);
		$written = null;
		$dav->expects($this->once())->method('createCalendarObject')->willReturnCallback(
			function ($calendarId, $uri, $data) use (&$written) {
				$written = [$calendarId, $uri, $data];
				return '';
			}
		);

		$event = (new CalendarVevents($dav))->create(5, new DateTime('2026-01-05T09:00:00Z'), ['registerId' => 3, 'schemaId' => 4, 'objectUuid' => 'obj-9', 'objectTitle' => 'Zaak'], ['summary' => 'Hoorzitting']);

		$this->assertSame(5, $written[0]);
		$this->assertMatchesRegularExpression('/^[0-9A-F]{32}\.ics$/', $written[1]);
		$this->assertStringContainsString('X-OPENREGISTER-OBJECT:obj-9', $written[2]);
		$this->assertSame('obj-9', $event['objectUuid']);
		$this->assertSame('5', (string)$event['calendarId']);
		$this->assertSame($written[1], $event['id']);
	}

	public function testRequiredStartRefusesDataWithoutStart(): void {
		$this->expectException(Exception::class);
		(new CalendarVevents($this->createMock(CalDavBackend::class)))->requiredStart(['summary' => 'x']);
	}

	public function testUnlinkStripsOnlyTheOpenRegisterParts(): void {
		$dav = $this->createMock(CalDavBackend::class);
		$dav->method('getCalendarObject')->willReturn(['calendardata' => self::LINKED]);
		$saved = null;
		$dav->expects($this->once())->method('updateCalendarObject')->willReturnCallback(
			function ($calendarId, $uri, $data) use (&$saved) {
				$saved = $data;
				return '';
			}
		);

		(new CalendarVevents($dav))->unlink(5, 'ev.ics');

		$this->assertStringNotContainsString('X-OPENREGISTER', $saved);
		$this->assertStringNotContainsString('apps/openregister', $saved);
		$this->assertStringContainsString('https://example.org/other', $saved);
		$this->assertStringContainsString('SUMMARY:Hoorzitting', $saved);
	}

	public function testLinkAddsTheObjectProperties(): void {
		$plain = str_replace(["X-OPENREGISTER-REGISTER:3\r\n", "X-OPENREGISTER-SCHEMA:4\r\n", "X-OPENREGISTER-OBJECT:obj-9\r\n"], '', self::LINKED);
		$dav = $this->createMock(CalDavBackend::class);
		$dav->method('getCalendarObject')->willReturn(['calendardata' => $plain]);
		$dav->expects($this->once())->method('updateCalendarObject');

		$target = (new LinkTarget(objectUuid: 'obj-7', registerId: 3))->inSchema(4);
		$event = (new CalendarVevents($dav))->link(new CalendarObjectRef(calendarId: 5, uri: 'ev.ics'), $target);

		$this->assertSame('obj-7', $event['objectUuid']);
		$this->assertSame('5', (string)$event['calendarId']);
	}

	public function testMissingOrNonVeventObjectIsRefused(): void {
		$dav = $this->createMock(CalDavBackend::class);
		$dav->method('getCalendarObject')->willReturnOnConsecutiveCalls(null, ['calendardata' => "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VTODO\r\nUID:t\r\nEND:VTODO\r\nEND:VCALENDAR\r\n"]);
		$vevents = new CalendarVevents($dav);

		foreach (['Calendar event not found', 'Calendar object is not a VEVENT'] as $message) {
			try {
				$vevents->unlink(5, 'ev.ics');
				$this->fail('expected a refusal');
			} catch (Exception $e) {
				$this->assertSame($message, $e->getMessage());
			}
		}
	}

	public function testToArrayIsNullWithoutVevent(): void {
		$todo = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VTODO\r\nUID:t\r\nEND:VTODO\r\nEND:VCALENDAR\r\n";
		$this->assertNull((new CalendarVevents($this->createMock(CalDavBackend::class)))->toArray(new StoredEvent('5', 't.ics', $todo)));
	}

}
