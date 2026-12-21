<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of VEVENT reading (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use ArrayObject;
use DateTime;
use OCA\OpenRegister\Service\CalendarVeventReader;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Reader;

/**
 * Reading the fields, attendees and calendar support of a VEVENT.
 */
class CalendarVeventReaderTest extends TestCase {

	private const ICS = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:ev-1\r\n"
		."SUMMARY:Hearing\r\nLOCATION:Room 2\r\nDTSTART:20260301T090000Z\r\nDTEND:20260301T100000Z\r\n"
		."ATTENDEE;CN=Ann;PARTSTAT=ACCEPTED:mailto:ann@example.test\r\nATTENDEE:MAILTO:bob@example.test\r\n"
		."END:VEVENT\r\nEND:VCALENDAR\r\n";

	/**
	 * The first VEVENT of the test calendar.
	 *
	 * @return mixed The VEVENT.
	 */
	private static function vevent(): mixed {
		return (new CalendarVeventReader())->firstVevent(document: Reader::read(data: self::ICS));
	}//end vevent()

	/**
	 * Summary, start, end and location are read from the event.
	 *
	 * @return void
	 */
	public function testLocatedFields(): void {
		$fields = (new CalendarVeventReader())->locatedFields(vevent: self::vevent());

		$this->assertSame(expected: 'Hearing', actual: $fields['summary']);
		$this->assertSame(expected: 'Room 2', actual: $fields['location']);
		$this->assertEquals(expected: new DateTime('2026-03-01T09:00:00Z'), actual: $fields['dtstart']);
		$this->assertEquals(expected: new DateTime('2026-03-01T10:00:00Z'), actual: $fields['dtend']);
	}//end testLocatedFields()

	/**
	 * A missing field reads as null.
	 *
	 * @return void
	 */
	public function testMissingFieldsAreNull(): void {
		$ics    = str_replace(search: ["LOCATION:Room 2\r\n", "DTEND:20260301T100000Z\r\n"], replace: '', subject: self::ICS);
		$reader = new CalendarVeventReader();

		$fields = $reader->locatedFields(vevent: $reader->firstVevent(document: Reader::read(data: $ics)));

		$this->assertNull(actual: $fields['location']);
		$this->assertNull(actual: $fields['dtend']);
	}//end testMissingFieldsAreNull()

	/**
	 * Attendees read as name, address without mailto in any case, and lower-cased status.
	 *
	 * @return void
	 */
	public function testAttendeeRows(): void {
		$this->assertSame(
			expected: [
				['name' => 'Ann', 'email' => 'ann@example.test', 'partstat' => 'accepted'],
				['name' => '', 'email' => 'bob@example.test', 'partstat' => 'needs-action'],
			],
			actual: (new CalendarVeventReader())->attendeeRows(vevent: self::vevent())
		);
	}//end testAttendeeRows()

	/**
	 * The event is matched by its UID only.
	 *
	 * @return void
	 */
	public function testHasUid(): void {
		$reader = new CalendarVeventReader();

		$this->assertTrue(condition: $reader->hasUid(vevent: self::vevent(), expectedUid: 'ev-1'));
		$this->assertFalse(condition: $reader->hasUid(vevent: self::vevent(), expectedUid: 'ev-2'));
		$this->assertFalse(condition: $reader->hasUid(vevent: null, expectedUid: 'ev-1'));

		$noUid = $reader->firstVevent(document: Reader::read(data: str_replace(search: "UID:ev-1\r\n", replace: '', subject: self::ICS)));
		$this->assertFalse(condition: $reader->hasUid(vevent: $noUid, expectedUid: ''));
	}//end testHasUid()

	/**
	 * A calendar without events has no first event.
	 *
	 * @return void
	 */
	public function testNoEventIsNull(): void {
		$empty = Reader::read(data: "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nEND:VCALENDAR\r\n");

		$this->assertNull(actual: (new CalendarVeventReader())->firstVevent(document: $empty));
	}//end testNoEventIsNull()

	/**
	 * The supported component set is read as a text, a list or an object with a value.
	 *
	 * @return void
	 */
	public function testCalendarSupportsVevent(): void {
		$reader = new CalendarVeventReader();
		$key    = '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set';
		$object = new class () {
			/**
			 * The component list.
			 *
			 * @return string[] The components.
			 */
			public function getValue(): array {
				return ['VTODO', 'vevent'];
			}//end getValue()
		};

		$this->assertTrue(condition: $reader->calendarSupportsVevent(calendar: [$key => 'VEVENT,VTODO']));
		$this->assertTrue(condition: $reader->calendarSupportsVevent(calendar: [$key => ['VTODO', 'VEVENT']]));
		$this->assertTrue(condition: $reader->calendarSupportsVevent(calendar: [$key => new ArrayObject(['VEVENT'])]));
		$this->assertTrue(condition: $reader->calendarSupportsVevent(calendar: [$key => $object]));
		$this->assertFalse(condition: $reader->calendarSupportsVevent(calendar: [$key => ['VTODO']]));
		$this->assertFalse(condition: $reader->calendarSupportsVevent(calendar: [$key => 'VTODO']));
		$this->assertFalse(condition: $reader->calendarSupportsVevent(calendar: [$key => 42]));
		$this->assertFalse(condition: $reader->calendarSupportsVevent(calendar: []));
	}//end testCalendarSupportsVevent()

	/**
	 * A readable date becomes a DateTime; null or an unreadable one is null.
	 *
	 * @return void
	 */
	public function testParseEventDateTime(): void {
		$reader = new CalendarVeventReader();

		$this->assertEquals(expected: new DateTime('2026-05-01 12:00'), actual: $reader->parseEventDateTime(value: '2026-05-01 12:00'));
		$this->assertNull(actual: $reader->parseEventDateTime(value: null));
		$this->assertNull(actual: $reader->parseEventDateTime(value: 'not a date'));
	}//end testParseEventDateTime()
}//end class
