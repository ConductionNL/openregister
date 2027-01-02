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
	 * The week days that count (1 is Monday).
	 *
	 * @var list<int>
	 */
	private readonly array $days;

	/**
	 * Seconds after midnight that a working day starts.
	 *
	 * @var int
	 */
	private readonly int $from;

	/**
	 * Seconds after midnight that a working day ends.
	 *
	 * @var int
	 */
	private readonly int $to;

	/**
	 * The zone the hours are read in.
	 *
	 * @var DateTimeZone
	 */
	private readonly DateTimeZone $timezone;

	/**
	 * Constructor: the clock a `workingClock` declares.
	 *
	 * @param mixed $declaration The raw `workingClock` map.
	 *
	 * @throws InvalidArgumentException When the declaration is not a usable clock.
	 */
	public function __construct(mixed $declaration) {
		if (is_array($declaration) === false) {
			throw new InvalidArgumentException('`workingClock` MUST be a map with `days`, `from` and `to`.');
		}

		$this->days = self::daysOf(value: ($declaration['days'] ?? [1, 2, 3, 4, 5]));
		$this->from = self::secondsOf(value: ($declaration['from'] ?? '09:00'));
		$this->to   = self::secondsOf(value: ($declaration['to'] ?? '17:00'));
		if ($this->to <= $this->from) {
			throw new InvalidArgumentException('`workingClock.to` MUST be later than `workingClock.from`.');
		}

		$this->timezone = self::zoneOf(name: (string)($declaration['timezone'] ?? 'UTC'));
	}//end __construct()

	/**
	 * The working seconds between two moments.
	 *
	 * @param int $start The start, as a timestamp.
	 * @param int $end   The end, as a timestamp.
	 *
	 * @return int Zero when the end is not after the start.
	 *
	 * @spec openspec/changes/report-status-history-working-clock/specs/rapportage-bi-export/spec.md
	 */
	public function secondsBetween(int $start, int $end): int {
		if ($end <= $start) {
			return 0;
		}

		$day   = (new DateTimeImmutable('@'.$start))->setTimezone($this->timezone)->setTime(0, 0);
		$total = 0;
		while ($day->getTimestamp() < $end) {
			$total += $this->overlapOn(day: $day, window: [$start, $end]);
			$day    = $day->modify('+1 day')->setTime(0, 0);
		}

		return $total;
	}//end secondsBetween()

	/**
	 * The working seconds of one day that fall inside a window; zero on a day that does not count.
	 *
	 * @param DateTimeImmutable $day    The day, at midnight in the clock's zone.
	 * @param array{0: int, 1: int} $window The start and end of the window, as timestamps.
	 *
	 * @return int
	 */
	private function overlapOn(DateTimeImmutable $day, array $window): int {
		if (in_array(needle: (int)$day->format('N'), haystack: $this->days, strict: true) === false) {
			return 0;
		}

		$open  = $day->modify('+'.$this->from.' seconds')->getTimestamp();
		$close = $day->modify('+'.$this->to.' seconds')->getTimestamp();

		return max(0, (min($window[1], $close) - max($window[0], $open)));
	}//end overlapOn()

	/**
	 * The time zone of a declaration.
	 *
	 * @param string $name The zone name.
	 *
	 * @return DateTimeZone
	 *
	 * @throws InvalidArgumentException When the zone is unknown.
	 */
	private static function zoneOf(string $name): DateTimeZone {
		try {
			return new DateTimeZone($name);
		} catch (\Exception) {
			throw new InvalidArgumentException('`workingClock.timezone` is not a known time zone.');
		}
	}//end zoneOf()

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
		$days  = array_map(intval(...), array_values(array_filter([$value], is_array(...))[0] ?? []));
		$valid = ($days !== [] && array_diff($days, [1, 2, 3, 4, 5, 6, 7]) === []);

		if ($valid === false) {
			throw new InvalidArgumentException('`workingClock.days` MUST be a list of week days from 1 (Monday) to 7 (Sunday).');
		}

		return $days;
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
		$parts = [];
		$valid = (is_string($value) === true && preg_match('/^(\d{1,2}):([0-5]\d)$/', $value, $parts) === 1);
		$total = 0;
		if ($valid === true) {
			$total = (((int)$parts[1] * 3600) + ((int)$parts[2] * 60));
		}

		if ($valid === false || $total > 86400) {
			throw new InvalidArgumentException('`workingClock` hours MUST be written as HH:MM.');
		}

		return $total;
	}//end secondsOf()
}//end class
