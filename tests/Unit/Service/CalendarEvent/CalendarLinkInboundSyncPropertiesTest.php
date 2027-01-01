<?php

/**
 * CalendarLinkInboundSync: an empty calendar object, and event properties that are empty or absent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\CalendarEvent
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\CalendarEvent;

use OCA\OpenRegister\Service\CalendarEvent\CalendarLinkInboundSync;
use OCA\OpenRegister\Service\CalendarEvent\InboundCalendarObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Sabre\VObject\Reader;

#[CoversClass(\OCA\OpenRegister\Service\CalendarEvent\CalendarLinkInboundSync::class)]
#[UsesClass(\OCA\OpenRegister\Service\CalendarEvent\InboundCalendarObject::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class CalendarLinkInboundSyncPropertiesTest extends TestCase {

	/**
	 * An empty calendar object has no event, and is not parsed.
	 *
	 * @return void
	 */
	public function testAnEmptyObjectHasNoEvent(): void {
		$sync = (new ReflectionClass(CalendarLinkInboundSync::class))->newInstanceWithoutConstructor();

		$this->assertNull(
			(new ReflectionMethod(CalendarLinkInboundSync::class, 'veventOf'))->invoke($sync, new InboundCalendarObject(1, 'personal', 'e.ics', ''))
		);
	}//end testAnEmptyObjectHasNoEvent()

	/**
	 * An empty text property reads as none, an absent date as none, a present one as its moment.
	 *
	 * @return void
	 */
	public function testEmptyAndAbsentPropertiesReadAsNone(): void {
		$vevent = Reader::read(
			"BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:x\r\nSUMMARY:\r\nDTSTART:20261210T090000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
		)->VEVENT;
		$text = new ReflectionMethod(CalendarLinkInboundSync::class, 'text');
		$date = new ReflectionMethod(CalendarLinkInboundSync::class, 'date');

		$this->assertNull($text->invoke(null, $vevent, 'SUMMARY'));
		$this->assertNull($date->invoke(null, $vevent, 'DTEND'));
		$this->assertSame('2026-12-10T09:00:00+00:00', $date->invoke(null, $vevent, 'DTSTART')->format(DATE_ATOM));
	}//end testEmptyAndAbsentPropertiesReadAsNone()
}//end class
