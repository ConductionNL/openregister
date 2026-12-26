<?php

/**
 * Working days between two moments on a working calendar: the report engine's DATEDIFF_WORKDAYS.
 *
 * The count is the working days after the earlier date up to and including the
 * later one, each date taken on the calendar's own wall clock. Friday to the
 * next Tuesday with Monday a holiday is 1; the same day is 0; a later date
 * before the earlier one counts negative.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

use Closure;
use DateTimeInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportWorkdaysInterface;

/**
 * Answers the report engine's working-day count from the instance's working calendars.
 *
 * The calendar is resolved on every `counter()` call, so a holiday an
 * administrator adds counts from the next report on.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class WorkdayCount implements ReportWorkdaysInterface {
	/**
	 * Constructor.
	 *
	 * @param WorkingCalendarService $calendars The instance's working calendars.
	 */
	public function __construct(
		private readonly WorkingCalendarService $calendars,
	) {
	}//end __construct()

	/**
	 * A counter on the named calendar, or on the instance's default one.
	 *
	 * @param string|null $calendar The calendar's slug, or null for the default.
	 *
	 * @return Closure(DateTimeInterface, DateTimeInterface): int `fn($later, $earlier)`.
	 *
	 * @throws \OCA\OpenRegister\Exception\FlowTimerValidationException When the calendar does not exist.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function counter(?string $calendar): Closure {
		$resolved = $this->calendars->resolve(calendarSlug: $calendar, organisation: null);

		return static fn (DateTimeInterface $later, DateTimeInterface $earlier): int => self::between(
			calendar: $resolved,
			later: $later,
			earlier: $earlier
		);
	}//end counter()

	/**
	 * The working days after `$earlier` up to and including `$later`.
	 *
	 * @param WorkingDaysInterface $calendar The calendar.
	 * @param DateTimeInterface    $later    The later moment.
	 * @param DateTimeInterface    $earlier  The earlier moment.
	 *
	 * @return int Negative when `$later` is before `$earlier`.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public static function between(WorkingDaysInterface $calendar, DateTimeInterface $later, DateTimeInterface $earlier): int {
		$to = $calendar->local(moment: $later)->setTime(12, 0);
		$from = $calendar->local(moment: $earlier)->setTime(12, 0);
		if ($to < $from) {
			return -self::between(calendar: $calendar, later: $earlier, earlier: $later);
		}

		$count = 0;
		for ($day = $from->modify('+1 day'); $day <= $to; $day = $day->modify('+1 day')) {
			if ($calendar->isWorkingDay(moment: $day) === true) {
				$count++;
			}
		}

		return $count;
	}//end between()
}//end class
