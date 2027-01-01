<?php

/**
 * A working-hours clock that measures the time between two moments.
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
 * @spec openspec/changes/report-status-history-working-clock/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Counts only the seconds that fall on a working day between the start and end hour.
 *
 * Declared as `{days: [1..7], from: "09:00", to: "17:00", timezone: "Europe/Amsterdam"}`;
 * days are ISO week days (1 is Monday), `days` defaults to Monday to Friday and
 * `timezone` to UTC.
 *
 * @spec openspec/changes/report-status-history-working-clock/specs/rapportage-bi-export/spec.md
 */
final class ReportWorkingClock {
	/**
	 * Constructor.
	 *
	 * @param list<int>    $days     The ISO week days that count (1 is Monday).
	 * @param int          $from     Seconds after midnight that a working day starts.
	 * @param int          $to       Seconds after midnight that a working day ends.
	 * @param DateTimeZone $timezone The zone the hours are read in.
	 */
	private function __construct(
		private readonly array $days,
		private readonly int $from,
		private readonly int $to,
		private readonly DateTimeZone $timezone,
	) {
	}//end __construct()

	/**
	 * The clock a `workingClock` declares.
	 *
	 * @param mixed $value The raw `workingClock`.
	 *
	 * @return self|null Null when the value is null (calendar time).
	 *
	 * @throws InvalidArgumentException When the declaration is not a usable clock.
	 */
	public static function fromDeclaration(mixed $value): ?self {
		if ($value === null) {
			return null;
		}

		if (is_array($value) === false) {
			throw new InvalidArgumentException('`workingClock` MUST be a map with `days`, `from` and `to`.');
		}

		$days = self::daysOf(value: ($value['days'] ?? [1, 2, 3, 4, 5]));
		$from = self::secondsOf(value: ($value['from'] ?? '09:00'));
		$to   = self::secondsOf(value: ($value['to'] ?? '17:00'));
		if ($to <= $from) {
			throw new InvalidArgumentException('`workingClock.to` MUST be later than `workingClock.from`.');
		}

		try {
			$zone = new DateTimeZone((string)($value['timezone'] ?? 'UTC'));
		} catch (\Exception) {
			throw new InvalidArgumentException('`workingClock.timezone` is not a known time zone.');
		}

		return new self(days: $days, from: $from, to: $to, timezone: $zone);
	}//end fromDeclaration()

	/**
	 * The working seconds between two moments.
	 *
	 * @param int $start The start, as a timestamp.
	 * @param int $end   The end, as a timestamp.
	 *
	 * @return int Zero when the end is not after the start.
	 */
	public function secondsBetween(int $start, int $end): int {
		if ($end <= $start) {
			return 0;
		}

		$day   = (new DateTimeImmutable('@'.$start))->setTimezone($this->timezone)->setTime(0, 0);
		$total = 0;
		while ($day->getTimestamp() < $end) {
			if (in_array(needle: (int)$day->format('N'), haystack: $this->days, strict: true) === true) {
				$open   = $day->modify('+'.$this->from.' seconds')->getTimestamp();
				$close  = $day->modify('+'.$this->to.' seconds')->getTimestamp();
				$total += max(0, (min($end, $close) - max($start, $open)));
			}

			$day = $day->modify('+1 day')->setTime(0, 0);
		}

		return $total;
	}//end secondsBetween()

	/**
	 * The week days of a declaration.
	 *
	 * @param mixed $value The raw `days`.
	 *
	 * @return list<int>
	 *
	 * @throws InvalidArgumentException When it is not a non-empty list of 1 to 7.
	 */
	private static function daysOf(mixed $value): array {
		$valid = (is_array($value) === true && $value !== []);
		foreach ((is_array($value) === true ? $value : []) as $day) {
			$valid = ($valid === true && is_int($day) === true && $day >= 1 && $day <= 7);
		}

		if ($valid === false) {
			throw new InvalidArgumentException('`workingClock.days` MUST be a list of week days from 1 (Monday) to 7 (Sunday).');
		}

		return array_values($value);
	}//end daysOf()

	/**
	 * Seconds after midnight of an `HH:MM` time.
	 *
	 * @param mixed $value The raw time.
	 *
	 * @return int
	 *
	 * @throws InvalidArgumentException When it is not `HH:MM` (24:00 is allowed as an end).
	 */
	private static function secondsOf(mixed $value): int {
		if (is_string($value) === false || preg_match('/^(\d{1,2}):([0-5]\d)$/', $value, $parts) !== 1 || (int)$parts[1] > 24 || ((int)$parts[1] === 24 && (int)$parts[2] > 0)) {
			throw new InvalidArgumentException('`workingClock` hours MUST be written as HH:MM.');
		}

		return (((int)$parts[1] * 3600) + ((int)$parts[2] * 60));
	}//end secondsOf()
}//end class
