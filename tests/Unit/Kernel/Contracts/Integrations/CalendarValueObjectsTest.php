<?php

/**
 * Tests of the calendar contract values: CalendarEventKey and CalendarPickerWindow keep what they are given, read-only.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations;

use DateTimeImmutable;
use Error;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CalendarEventKey;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CalendarPickerWindow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The calendar event key and picker window keep their values and refuse writes.
 */
#[CoversClass(CalendarEventKey::class)]
#[CoversClass(CalendarPickerWindow::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class CalendarValueObjectsTest extends TestCase {

	/**
	 * The event key keeps its calendar URI and event UID and refuses a later write.
	 *
	 * @return void
	 */
	public function testEventKeyKeepsCalendarAndUid(): void {
		$key = new CalendarEventKey(calendarUri: 'personal', eventUid: 'uid-1');

		$this->assertSame(expected: ['personal', 'uid-1'], actual: [$key->calendarUri, $key->eventUid]);

		$this->expectException(exception: Error::class);
		$key->eventUid = 'uid-2';
	}//end testEventKeyKeepsCalendarAndUid()

	/**
	 * The picker window lists from any start, at most 100 events, unless told otherwise.
	 *
	 * @return void
	 */
	public function testPickerWindowDefaultsAndValues(): void {
		$default = new CalendarPickerWindow();
		$this->assertNull(actual: $default->after);
		$this->assertSame(expected: 100, actual: $default->limit);

		$after  = new DateTimeImmutable('2026-12-01T00:00:00Z');
		$window = new CalendarPickerWindow(after: $after, limit: 0);
		$this->assertSame(expected: $after, actual: $window->after);
		$this->assertSame(expected: 0, actual: $window->limit);

		$this->expectException(exception: Error::class);
		$window->limit = 5;
	}//end testPickerWindowDefaultsAndValues()
}//end class
