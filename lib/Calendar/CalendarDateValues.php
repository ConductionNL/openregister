<?php

/**
 * OpenRegister CalendarDateValues
 *
 * The iCalendar date values of a calendar event: DTSTART from an object's
 * date, and the default DTEND one hour or one day later.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Calendar
 * @package  OCA\OpenRegister\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Calendar;

use DateInterval;
use DateTime;
use DateTimeZone;
use Exception;

/**
 * Formats an object's date values as iCalendar DTSTART and DTEND values.
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */
class CalendarDateValues {

	/**
	 * Format a date value into iCalendar format
	 *
	 * Honours timezone information present in the source string per
	 * RFC 5545:
	 *
	 * - All-day values emit a `DATE` form (no time, no zone).
	 * - Source strings carrying a non-UTC named zone (e.g. parsed from
	 *   `Europe/Amsterdam` context) emit the local-time form with a
	 *   `TZID` parameter.
	 * - Source strings carrying a non-UTC numeric offset are converted
	 *   to the equivalent UTC instant and emitted with the `Z` suffix
	 *   (this preserves the correct moment in time; the original offset
	 *   label is lost because RFC 5545 TZID values must reference named
	 *   timezones, not bare offsets).
	 * - Source strings that are already UTC (suffix `Z` or `+00:00`) or
	 *   naive (no zone designator at all) emit the `Z` suffix unchanged,
	 *   matching the historical default.
	 *
	 * Malformed input falls back to the naive-UTC encoding so that
	 * downstream `ICalendar::search()` consumers never receive a
	 * partially-built VEVENT.
	 *
	 * @param string $value The date/datetime string
	 * @param bool $allDay Whether this is an all-day event
	 *
	 * @return array The formatted [value, params] array
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function formatDateValue(string $value, bool $allDay): array {
		try {
			$date = $this->parseDate(value: $value);
		} catch (Exception $e) {
			return $this->placeholderDate(allDay: $allDay);
		}

		if ($allDay === true) {
			return [$date->format('Ymd'), ['VALUE' => 'DATE']];
		}

		return $this->dateTimeValue(date: $date, value: $value);
	}//end formatDateValue()

	/**
	 * The placeholder for malformed date input.
	 *
	 * Malformed input falls back to a safe placeholder so the VEVENT is still
	 * serialisable; consumers will treat it as a naive UTC value.
	 *
	 * @param bool $allDay Whether to emit a DATE rather than a DATE-TIME
	 *
	 * @return array [value, parameters] for the Unix epoch
	 */
	/**
	 * Parse a source string, honouring a bracketed zone name (`...[Europe/Amsterdam]`).
	 *
	 * DateTime refuses the bracket suffix, so the zone is split off and given as
	 * the zone the remaining wall-clock is read in. An offset in the remaining
	 * string fixes the instant (RFC 9557), which is then shown in the bracketed zone.
	 *
	 * @param string $value The raw source string
	 *
	 * @return DateTime The parsed date
	 *
	 * @throws Exception When the string or the zone cannot be parsed
	 */
	private function parseDate(string $value): DateTime {
		if (preg_match('/^(.*)\[([A-Za-z_]+\/[A-Za-z_]+)\]$/', trim($value), $matches) === 1) {
			$zone = new DateTimeZone($matches[2]);
			return (new DateTime($matches[1], $zone))->setTimezone($zone);
		}

		return new DateTime($value);
	}//end parseDate()

	/**
	 * The placeholder start of an event without a readable date: the Unix epoch.
	 *
	 * @param bool $allDay Whether the event is an all-day event (a DATE rather than a DATE-TIME).
	 *
	 * @return array{0: string, 1: array<string, string>} The formatted value and its iCalendar parameters.
	 */
	private function placeholderDate(bool $allDay): array {
		$fallback = new DateTime('@0');
		if ($allDay === true) {
			return [$fallback->format('Ymd'), ['VALUE' => 'DATE']];
		}

		return [$fallback->format('Ymd\THis\Z'), ['VALUE' => 'DATE-TIME']];
	}//end placeholderDate()

	/**
	 * Format a parsed moment as an iCalendar DATE-TIME, keeping its zone class.
	 *
	 * - Naive input or explicit UTC: the `Z` form. A naive input's wall-clock is
	 *   intentionally NOT shifted: DateTime reads the string as UTC by default,
	 *   which matches the historical contract.
	 * - A named non-UTC zone (e.g. `Europe/Amsterdam`): local time with a TZID
	 *   parameter, so calendar clients can render the original wall-clock
	 *   alongside the correct instant.
	 * - A non-UTC numeric offset: the equivalent UTC instant with `Z`. This fixes
	 *   the earlier behaviour where a literal `Z` was appended to a non-UTC
	 *   wall-clock, silently mis-stating the event's actual moment.
	 *
	 * @param DateTime $date  The parsed moment
	 * @param string   $value The source text, whose zone notation decides the form
	 *
	 * @return array [value, parameters]
	 */
	private function dateTimeValue(DateTime $date, string $value): array {
		$sourceZone = (new SourceTimezoneDesignator())->classOf(value: $value);
		if ($sourceZone === null || $sourceZone === 'utc') {
			return [$date->format('Ymd\THis\Z'), ['VALUE' => 'DATE-TIME']];
		}

		if ($sourceZone !== 'offset') {
			return $this->localTimeWithZone(date: $date);
		}

		$utcDate = clone $date;
		$utcDate->setTimezone(new DateTimeZone('UTC'));
		return [$utcDate->format('Ymd\THis\Z'), ['VALUE' => 'DATE-TIME']];
	}//end dateTimeValue()

	/**
	 * Format a moment as local wall-clock time with its named zone as TZID.
	 *
	 * @param DateTime $date The parsed moment in a named zone
	 *
	 * @return array [value, parameters]
	 */
	private function localTimeWithZone(DateTime $date): array {
		$tzName = $date->getTimezone()->getName();
		return [
			$date->format('Ymd\THis'),
			[
				'VALUE' => 'DATE-TIME',
				'TZID' => $tzName,
			],
		];
	}//end localTimeWithZone()

	/**
	 * Default DTEND: one day after an all-day start, one hour after a timed start.
	 *
	 * We round-trip through the ISO-8601 representation so `formatDateValue()`
	 * re-detects the source timezone and emits a TZID-correct value (DTEND must
	 * not silently flip to UTC `Z` when DTSTART carried an offset). A malformed
	 * start produces a safe placeholder, so the transformer still returns a
	 * usable VEVENT.
	 *
	 * @param string $dtstartValue The start value
	 * @param bool   $allDay       Whether the event is all-day
	 *
	 * @return array [value, parameters]
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function defaultDtend(string $dtstartValue, bool $allDay): array {
		try {
			$date = $this->parseDate(value: $dtstartValue);
		} catch (Exception $e) {
			return $this->formatDateValue(value: $dtstartValue, allDay: $allDay);
		}

		if ($allDay === true) {
			$date->add(new DateInterval('P1D'));
			return [$date->format('Ymd'), ['VALUE' => 'DATE']];
		}

		return $this->oneHourLater(date: $date, dtstartValue: $dtstartValue);
	}//end defaultDtend()

	/**
	 * DTEND one hour after a timed start, in the start's own timezone class.
	 *
	 * @param DateTime $date         The parsed start
	 * @param string   $dtstartValue The start value as given
	 *
	 * @return array [value, parameters]
	 */
	private function oneHourLater(DateTime $date, string $dtstartValue): array {
		$date->add(new DateInterval('PT1H'));

		// A named zone ends in the same zone as it starts.
		if ((new SourceTimezoneDesignator())->classOf(value: $dtstartValue) === 'named') {
			return $this->localTimeWithZone(date: $date);
		}

		// Emit the recomputed instant in ISO-8601 with the original zone
		// information preserved (`c` is `Y-m-d\TH:i:sP`) so that
		// `formatDateValue()` re-detects the same timezone class as the
		// source value.
		return $this->formatDateValue(value: $date->format('c'), allDay: false);
	}//end oneHourLater()
}//end class
