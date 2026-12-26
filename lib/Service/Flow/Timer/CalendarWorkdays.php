<?php

/**
 * Working days between two moments on one working calendar.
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

use DateTimeInterface;

/**
 * Counts working days on one calendar.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class CalendarWorkdays {
	/**
	 * Constructor.
	 *
	 * @param WorkingDaysInterface $calendar The calendar that says which dates are working days.
	 */
	public function __construct(
		private readonly WorkingDaysInterface $calendar,
	) {
	}//end __construct()

	/**
	 * The working days after `$earlier` up to and including `$later`, each date on the calendar's wall clock.
	 *
	 * @param DateTimeInterface $later   The later moment.
	 * @param DateTimeInterface $earlier The earlier moment.
	 *
	 * @return int Negative when `$later` is before `$earlier`.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function between(DateTimeInterface $later, DateTimeInterface $earlier): int {
		$to = $this->calendar->local(moment: $later)->setTime(12, 0);
		$from = $this->calendar->local(moment: $earlier)->setTime(12, 0);
		if ($to < $from) {
			return -$this->between(later: $earlier, earlier: $later);
		}

		$count = 0;
		for ($day = $from->modify('+1 day'); $day <= $to; $day = $day->modify('+1 day')) {
			if ($this->calendar->isWorkingDay(moment: $day) === true) {
				$count++;
			}
		}

		return $count;
	}//end between()
}//end class
