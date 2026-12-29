<?php

/**
 * Unit tests for KeyedVEvent: a VEVENT that answers a property name as an array key.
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
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use OCA\OpenRegister\Calendar\KeyedVEvent;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VCalendar;

class KeyedVEventTest extends TestCase {

	private function event(): KeyedVEvent {
		$event = new KeyedVEvent(new VCalendar(), 'VEVENT', [], false);
		$event->add('UID', 'object-1');
		$event->add('SUMMARY', 'Inspection');

		return $event;
	}

	public function testAPropertyNameReadsTheProperty(): void {
		$event = $this->event();

		$this->assertTrue(isset($event['UID']));
		$this->assertSame('object-1', (string)$event['UID']);
		$this->assertSame('Inspection', (string)$event['SUMMARY']);
	}

	public function testAMissingPropertyNameIsNotSet(): void {
		$this->assertFalse(isset($this->event()['LOCATION']));
	}

	public function testAnIndexStillReadsAsOnAPlainSabreNode(): void {
		$event = $this->event();

		$this->assertTrue(isset($event[0]));
		$this->assertSame($event, $event[0], 'a node lists itself at index 0, as Sabre\VObject\Node does');
		$this->assertFalse(isset($event[1]));
	}
}
