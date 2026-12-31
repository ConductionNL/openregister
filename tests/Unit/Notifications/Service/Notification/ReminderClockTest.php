<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\BusinessCalendarInterface;
use OCA\OpenRegister\Notifications\Service\Notification\ReminderClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The sweep's moment and calendar that a reminder's due moment is computed with.
 *
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\ReminderClock::class)]
class ReminderClockTest extends TestCase {

	public function testItCarriesTheSweepMomentAndTheCalendar(): void {
		$now      = new DateTimeImmutable('2026-12-27T09:00:00+00:00');
		$calendar = $this->createMock(BusinessCalendarInterface::class);

		$clock = new ReminderClock(now: $now, calendar: $calendar);

		$this->assertSame($now, $clock->now);
		$this->assertSame($calendar, $clock->calendar);
	}

	public function testWithoutACalendarOnlyCalendarUnitsCount(): void {
		$now = new DateTimeImmutable('2026-12-27T09:00:00+00:00');

		$clock = new ReminderClock(now: $now);

		$this->assertSame($now, $clock->now);
		$this->assertNull($clock->calendar);
	}
}//end class
