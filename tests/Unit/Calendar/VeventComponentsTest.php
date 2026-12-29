<?php

/**
 * Unit tests for VeventComponents: search results as the VEVENT components Nextcloud's CalDAV wrapper reads.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use OCA\OpenRegister\Calendar\CalDavWrapperSearch;
use OCA\OpenRegister\Calendar\VeventComponents;
use OCA\OpenRegister\Calendar\VeventSearchShape;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Reader;

class VeventComponentsTest extends TestCase {

	private VeventSearchShape $shape;

	private VeventComponents $components;

	protected function setUp(): void {
		parent::setUp();
		$this->shape      = new VeventSearchShape();
		$this->components = new VeventComponents();
	}

	public function testOnlyTheCalDavWrappersCallsWantComponents(): void {
		// Nextcloud's AppCalendar: getChildren() and getChild() by filename, then by UID.
		$this->assertTrue($this->components->wantsComponents(new CalDavWrapperSearch('', []), []));
		$this->assertTrue($this->components->wantsComponents(new CalDavWrapperSearch('u-1.ics', ['X-FILENAME']), []));
		$this->assertTrue($this->components->wantsComponents(new CalDavWrapperSearch('u-1', ['UID']), []));

		// The calendar manager always passes options; a pattern on the summary reads rows.
		$this->assertFalse($this->components->wantsComponents(new CalDavWrapperSearch('', []), ['types' => []]));
		$this->assertFalse($this->components->wantsComponents(new CalDavWrapperSearch('u-1', ['UID']), ['types' => []]));
		$this->assertFalse($this->components->wantsComponents(new CalDavWrapperSearch('bezwaar', []), []));
		$this->assertFalse($this->components->wantsComponents(new CalDavWrapperSearch('bezwaar', ['SUMMARY']), []));
		$this->assertFalse($this->components->wantsComponents(new CalDavWrapperSearch('u-1', ['UID', 'SUMMARY']), []));
	}

	public function testComponentsCarryTheSameLinesAsTheFeed(): void {
		$result = $this->shape->toSearchResult(
			[
				'BEGIN:VEVENT',
				'UID:openregister-9-a-termijn@openregister.app',
				'DTSTAMP:20260914T080000Z',
				'SUMMARY:Bezwaar\\, spoed',
				'DTSTART;VALUE=DATE:20261020',
				'DTEND;VALUE=DATE:20261021',
				'CATEGORIES:OpenRegister,DEADLINE',
				'ATTENDEE;PARTSTAT=ACCEPTED:mailto:a@example.org',
				'ATTENDEE;PARTSTAT=NEEDS-ACTION:mailto:b@example.org',
				'BEGIN:VALARM',
				'ACTION:DISPLAY',
				'TRIGGER;RELATED=START:-P3D',
				'DESCRIPTION:termijn',
				'END:VALARM',
				'END:VEVENT',
			],
			'openregister-schema-9'
		);
		$this->assertNotNull($result);

		$components = $this->components->components([$result], new CalDavWrapperSearch('', []));
		$this->assertCount(1, $components);
		$this->assertInstanceOf(VEvent::class, $components[0]);
		// AppCalendar groups by $object['UID'] and wraps the group in a VCalendar.
		$this->assertSame('openregister-9-a-termijn@openregister.app', (string)$components[0]['UID']);

		$ics = (new VCalendar($components))->serialize();
		$this->assertStringContainsString("DTSTART;VALUE=DATE:20261020\r\n", $ics);
		$this->assertStringContainsString("TRIGGER;RELATED=START:-P3D\r\n", $ics);
		$this->assertStringContainsString("CATEGORIES:OpenRegister,DEADLINE\r\n", $ics);
		$this->assertStringContainsString("SUMMARY:Bezwaar\\, spoed\r\n", $ics);
		$this->assertStringContainsString("ATTENDEE;PARTSTAT=ACCEPTED:mailto:a@example.org\r\n", $ics);
		$this->assertStringContainsString("ATTENDEE;PARTSTAT=NEEDS-ACTION:mailto:b@example.org\r\n", $ics);

		// The serialised calendar reads back as one valid event with its alarm.
		$read = Reader::read($ics);
		$this->assertSame([], array_values(array_filter(
			$read->validate(),
			static fn (array $warning): bool => $warning['level'] >= 3
		)));
		$this->assertCount(1, $read->VEVENT->select('VALARM'));
		$this->assertSame('-P3D', (string)$read->VEVENT->VALARM->TRIGGER);
	}

	public function testComponentsNarrowToTheSearchedUidOrFilename(): void {
		$one = $this->shape->toSearchResult(['BEGIN:VEVENT', 'UID:u-1', 'DTSTART:20261020T090000Z', 'END:VEVENT'], 'k');
		$two = $this->shape->toSearchResult(['BEGIN:VEVENT', 'UID:u-2', 'DTSTART:20261021T090000Z', 'END:VEVENT'], 'k');
		$this->assertNotNull($one);
		$this->assertNotNull($two);

		$this->assertCount(2, $this->components->components([$one, $two], new CalDavWrapperSearch('', [])));
		$byUid = $this->components->components([$one, $two], new CalDavWrapperSearch('u-2', ['UID']));
		$this->assertCount(1, $byUid);
		$this->assertSame('u-2', (string)$byUid[0]->UID);
		$byName = $this->components->components([$one, $two], new CalDavWrapperSearch('u-1.ics', ['X-FILENAME']));
		$this->assertCount(1, $byName);
		$this->assertSame('u-1', (string)$byName[0]->UID);
		$this->assertSame([], $this->components->components([$one, $two], new CalDavWrapperSearch('u-3', ['UID'])));
		$this->assertSame([], $this->components->components([$one, $two], new CalDavWrapperSearch('u-1', ['X-FILENAME'])));
	}
	/**
	 * A component answers ArrayAccess by property name, as AppCalendar reads it, and by index as sabre does.
	 *
	 * @return void
	 */
	public function testComponentsAnswerArrayAccessByNameAndIndex(): void {
		$one = $this->shape->toSearchResult(['BEGIN:VEVENT', 'UID:u-1', 'DTSTART:20261020T090000Z', 'END:VEVENT'], 'k');
		$this->assertNotNull($one);
		$event = $this->components->components([$one], new CalDavWrapperSearch('', []))[0];

		$this->assertTrue($event->offsetExists('UID'));
		$this->assertTrue(isset($event['DTSTART']));
		$this->assertFalse(isset($event['LOCATION']));
		$this->assertSame('u-1', (string)$event->offsetGet('UID'));
		$this->assertNull($event->offsetGet('LOCATION'));
		$this->assertTrue(isset($event[0]));
		$this->assertFalse(isset($event[1]));
		$this->assertSame($event, $event[0]);
	}
}
