<?php

/**
 * ReportPeriodMonths — the months of a report period an object's own date range covers.
 *
 * `MONTHS_IN_PERIOD(startDate, endDate)` in a per-object expression: a month of
 * the period counts when the object's range overlaps any day of it. An empty
 * start or end is open, so an object without an end date runs to the end of the
 * period. For a calendar year the result is 0 to 12.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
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

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;

/**
 * Counts the months of a period that a date range overlaps.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportPeriodMonths {
	/**
	 * A date at the start of a value, with or without a time after it.
	 *
	 * @var string
	 */
	private const DATE_SHAPE = '/^(\d{4})-(\d{2})-(\d{2})/';

	/**
	 * The months of the period that a date range overlaps.
	 *
	 * @param array{0: mixed, 1: mixed} $range  The range's first and last day; an empty one is open.
	 * @param ReportPeriod              $period The report period.
	 *
	 * @return integer|null The number of months, or null when a bound is filled but not a date.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public static function count(array $range, ReportPeriod $period): ?int {
		$first = self::dayOf(value: $range[0], open: $period->from);
		$last  = self::dayOf(value: $range[1], open: $period->to);
		if ($first === null || $last === null) {
			return null;
		}

		return self::monthsFrom(first: max($first, $period->from), last: min($last, $period->to));
	}//end count()

	/**
	 * The calendar months from one day to another, both counted; 0 when the first is later.
	 *
	 * @param string $first The first day, `Y-m-d`.
	 * @param string $last  The last day, `Y-m-d`.
	 *
	 * @return integer
	 */
	private static function monthsFrom(string $first, string $last): int {
		if ($first > $last) {
			return 0;
		}

		$gap = (new DateTimeImmutable(substr($first, 0, 7).'-01'))->diff(new DateTimeImmutable(substr($last, 0, 7).'-01'));

		return (($gap->y * 12) + $gap->m + 1);
	}//end monthsFrom()

	/**
	 * A bound as `Y-m-d`: the open value when it is empty, null when it is not a date.
	 *
	 * @param mixed  $value The bound as the object holds it.
	 * @param string $open  The day an empty bound stands for.
	 *
	 * @return string|null
	 */
	private static function dayOf(mixed $value, string $open): ?string {
		if ($value === null || $value === '') {
			return $open;
		}

		if ($value instanceof \DateTimeInterface) {
			return $value->format('Y-m-d');
		}

		return self::parsedDay(value: $value);
	}//end dayOf()

	/**
	 * The calendar day at the start of a text value, null when it does not start with a real date.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function parsedDay(mixed $value): ?string {
		if (is_string($value) === false || preg_match(self::DATE_SHAPE, $value, $parts) !== 1) {
			return null;
		}

		if (checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) === false) {
			return null;
		}

		return $parts[0];
	}//end parsedDay()
}//end class
