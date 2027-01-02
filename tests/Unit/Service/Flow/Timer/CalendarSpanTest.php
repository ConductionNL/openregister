<?php

/**
 * CalendarSpan: the span a timer measures, held as immutable instants.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Service\Flow\Timer\CalendarSpan;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-suspended-deadline-holds-elapsed-time-not-a-moment
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\CalendarSpan::class)]
class CalendarSpanTest extends TestCase {

	private function calendar(): WorkingCalendar {
		return (new ReflectionClass(WorkingCalendar::class))->newInstanceWithoutConstructor();
	}

	public function testBothEndsBecomeImmutableInstantsOfTheSameMoment(): void {
		$from = new DateTime('2026-12-01 09:00:00', new DateTimeZone('Europe/Amsterdam'));
		$to   = new DateTime('2026-12-03 17:30:00', new DateTimeZone('Europe/Amsterdam'));
		$calendar = $this->calendar();

		$span = new CalendarSpan($from, $to, $calendar);

		$this->assertInstanceOf(DateTimeImmutable::class, $span->from);
		$this->assertInstanceOf(DateTimeImmutable::class, $span->to);
		$this->assertSame($from->getTimestamp(), $span->from->getTimestamp());
		$this->assertSame($to->getTimestamp(), $span->to->getTimestamp());
		$this->assertSame($calendar, $span->calendar);
	}

	public function testChangingTheOriginalsLaterDoesNotMoveTheSpan(): void {
		$from = new DateTime('2026-12-01 09:00:00 UTC');
		$span = new CalendarSpan($from, new DateTime('2026-12-02 09:00:00 UTC'), $this->calendar());

		$from->modify('+10 days');

		$this->assertSame('2026-12-01T09:00:00+00:00', $span->from->format('c'));
	}

	public function testDescribeNamesWhatIsMeasuredAndBothEnds(): void {
		$span = new CalendarSpan(
			new DateTimeImmutable('2026-12-01 09:00:00 UTC'),
			new DateTimeImmutable('2026-12-03 17:30:00 UTC'),
			$this->calendar()
		);

		$this->assertSame(
			'Measuring working time between 2026-12-01T09:00:00+00:00 and 2026-12-03T17:30:00+00:00',
			$span->describe('working time')
		);
	}
}
