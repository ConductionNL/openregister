<?php

/**
 * SourceTimezoneDesignator — what kind of timezone a source date string names.
 *
 * Naive, UTC, a fixed offset (a numeric offset or a zone abbreviation) or a
 * named Olson zone, read from the string itself because DateTime collapses the
 * difference after construction. Split out of CalendarEventTransformer, which
 * formats the VEVENT dates from it.
 *
 * @category Calendar
 * @package  OCA\OpenRegister\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/calendar-integration/spec.md
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Calendar;

/**
 * Classifies the timezone designator of a source date string.
 */
final class SourceTimezoneDesignator {

	/**
	 * Detect what kind of timezone designator (if any) the source string carries
	 *
	 * Returns one of:
	 * - `null`     when the string has no zone marker (naive)
	 * - `'utc'`    when the string ends in `Z` or `+00:00` / `-00:00`
	 * - `'offset'` when the string ends in a non-zero numeric offset
	 * - `'named'`  when the string includes an Olson-style name, bracketed or not
	 * - `'offset'` also for a zone abbreviation such as `CET` (a fixed offset)
	 *
	 * The detection is intentionally string-based because PHP's
	 * DateTime collapses every offset and naive input into something
	 * indistinguishable after construction.
	 *
	 * @param string $value The raw source string
	 *
	 * @return string|null One of `null|'utc'|'offset'|'named'`
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function classOf(string $value): ?string {
		$trimmed = trim($value);
		$suffix  = $this->suffixTimezone(trimmed: $trimmed);
		if ($suffix !== null) {
			return $suffix;
		}

		return $this->parsedTimezone(trimmed: $trimmed);
	}//end classOf()

	/**
	 * The timezone class a value's suffix names: `Z`, a `+hh:mm` offset or a bracketed Olson name.
	 *
	 * @param string $trimmed The trimmed source string
	 *
	 * @return string|null One of `'utc'|'offset'|'named'`, or null without such a suffix
	 */
	private function suffixTimezone(string $trimmed): string|null {
		if (preg_match('/[Zz]$/', $trimmed) === 1) {
			return 'utc';
		}

		if (preg_match('/([+-])(\d{2}):?(\d{2})$/', $trimmed, $matches) === 1) {
			return self::offsetKind(matches: $matches);
		}

		// Olson-style name appended in brackets (`...[Europe/Amsterdam]`):
		// not ISO-8601, so parseDate() reads the wall-clock in that zone.
		if (preg_match('/\[[A-Za-z_]+\/[A-Za-z_]+\]$/', $trimmed) === 1) {
			return 'named';
		}

		return null;
	}//end suffixTimezone()

	/**
	 * Whether a numeric offset suffix is UTC (+00:00) or another offset.
	 *
	 * @param array<int, string> $matches The offset match: sign, hours, minutes.
	 *
	 * @return string `utc` for a zero offset, else `offset`.
	 */
	private static function offsetKind(array $matches): string {
		if ((int)$matches[2] === 0 && (int)$matches[3] === 0) {
			return 'utc';
		}

		return 'offset';
	}//end offsetKind()

	/**
	 * The timezone class of a zone DateTime itself understands (`... Europe/Amsterdam`, `... CET`):
	 * an identifier keeps its name, an abbreviation is a fixed offset.
	 *
	 * @param string $trimmed The trimmed source string
	 *
	 * @return string|null One of `'utc'|'offset'|'named'`, or null without a zone
	 */
	private function parsedTimezone(string $trimmed): ?string {
		$parsed   = date_parse($trimmed);
		$zoneType = ($parsed['zone_type'] ?? null);
		if ($zoneType === 2) {
			return 'offset';
		}

		if ($zoneType !== 3) {
			return null;
		}

		if (strtoupper((string)($parsed['tz_id'] ?? '')) === 'UTC') {
			return 'utc';
		}

		return 'named';
	}//end parsedTimezone()
}//end class
