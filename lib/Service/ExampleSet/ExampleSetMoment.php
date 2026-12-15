<?php

/**
 * OpenRegister Example Set Moment
 *
 * The day, or the moment on a day, that a `{{date:…}}` or `{{datetime:…}}`
 * placeholder names, counted from the install day, or from the first day of a
 * quarter counted from the install day's own (`{{date:q-1+14}}`), or of a month
 * (`{{date:m-1+14}}`); and the yyyy-mm a `{{month:m-1}}` placeholder names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Days and moments counted from the install day.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
 */
class ExampleSetMoment {
	/**
	 * The first given weekday on or after a day.
	 *
	 * @param DateTimeImmutable $day     The day.
	 * @param string            $weekday `mon` to `sun`.
	 *
	 * @return DateTimeImmutable
	 */
	private function onOrAfter(DateTimeImmutable $day, string $weekday): DateTimeImmutable {
		$wanted = (int) array_search($weekday, ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], true) + 1;
		$days   = ((($wanted - (int) $day->format('N')) + 7) % 7);

		return $day->add(new DateInterval('P'.$days.'D'));
	}//end onOrAfter()

	/**
	 * A day, or a moment on a day, counted from the install day.
	 *
	 * @param array{kind: string, rest: string} $parts `date` or `datetime`, and the number of days (or a quarter and
	 *                                                 a day in it, `q-1+14`), optionally a weekday, and for a
	 *                                                 moment the time as HH:MM.
	 * @param mixed                             $today The install day.
	 *
	 * @return string|null `2026-10-05`, or for a moment its UTC instant, `2026-10-05T07:12:00+00:00` for 09:12 in
	 *                     Amsterdam; null when malformed. A database datetime column keeps the wall time and drops
	 *                     the offset, and Nextcloud reads it back as UTC, so a moment in any other offset would move.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
	 */
	public function dayOrMoment(array $parts, mixed $today): ?string {
		if (($today instanceof DateTimeImmutable) === false) {
			return null;
		}

		return $this->dayOrMomentOn(parts: $parts, today: $today);
	}//end dayOrMoment()

	/**
	 * A `date:` or `datetime:` placeholder on a known install day, or null when it does not parse.
	 *
	 * @param array{kind: string, rest: string} $parts The placeholder's kind and the rest after the colon.
	 * @param DateTimeImmutable                 $today The install day.
	 *
	 * @return string|null
	 */
	private function dayOrMomentOn(array $parts, DateTimeImmutable $today): ?string {
		if (preg_match($this->momentPattern(kind: $parts['kind']), $parts['rest'], $match) !== 1) {
			return null;
		}

		$day = $this->dayOf(today: $today, match: $match);
		if ($parts['kind'] === 'date') {
			return $day->format('Y-m-d');
		}

		return $day->setTime((int) $match['hour'], (int) $match['minute'])->setTimezone(new DateTimeZone('UTC'))->format('c');
	}//end dayOrMomentOn()

	/**
	 * The pattern a day (`date`) or a moment (`datetime`) placeholder's reference must match.
	 *
	 * @param string $kind `date` or `datetime`.
	 *
	 * @return string
	 */
	private function momentPattern(string $kind): string {
		$day = '(?:q(?<quarter>[+-]\d{1,2})(?<inQuarter>[+-]\d{1,3})|m(?<month>[+-]\d{1,2})(?<inMonth>[+-]\d{1,2})|(?<days>[+-]?\d{1,4}))'
			.'(?:@(?<weekday>mon|tue|wed|thu|fri|sat|sun))?';
		if ($kind === 'datetime') {
			return '/^'.$day.' (?<hour>[01]\d|2[0-3]):(?<minute>[0-5]\d)$/';
		}

		return '/^'.$day.'$/';
	}//end momentPattern()

	/**
	 * The day a matched reference names: the install day moved by the number of days, or a day of a quarter
	 * counted from the install day's own (`q-1+14`: the fifteenth day of the last full quarter), then to the
	 * weekday when named.
	 *
	 * @param DateTimeImmutable         $today The install day.
	 * @param array<int|string, string> $match The reference matched against momentPattern().
	 *
	 * @return DateTimeImmutable
	 *
	 * @spec openspec/changes/example-set-quarter-dates/specs/example-sets/spec.md#requirement-a-date-may-be-anchored-to-a-quarter-req-exs-026
	 */
	private function dayOf(DateTimeImmutable $today, array $match): DateTimeImmutable {
		$day = $today->modify(sprintf('%+d days', (int) ($match['days'] ?? 0)));
		if (($match['quarter'] ?? '') !== '') {
			$day = $this->quarterStart(today: $today, quarters: (int) $match['quarter'])
				->modify(sprintf('%+d days', (int) $match['inQuarter']));
		}

		if (($match['month'] ?? '') !== '') {
			$day = $this->monthStart(today: $today, months: (int) $match['month'])
				->modify(sprintf('%+d days', (int) $match['inMonth']));
		}

		if (($match['weekday'] ?? '') !== '') {
			$day = $this->onOrAfter(day: $day, weekday: $match['weekday']);
		}

		return $day;
	}//end dayOf()

	/**
	 * The first day of the quarter some quarters from the install day's own.
	 *
	 * @param DateTimeImmutable $today    The install day.
	 * @param int               $quarters Quarters to move: -1 is the last full quarter.
	 *
	 * @return DateTimeImmutable The quarter's first day, at the install day's time.
	 *
	 * @spec openspec/changes/example-set-quarter-dates/specs/example-sets/spec.md#requirement-a-date-may-be-anchored-to-a-quarter-req-exs-026
	 */
	private function quarterStart(DateTimeImmutable $today, int $quarters): DateTimeImmutable {
		$month = (int) $today->format('n');
		$first = $today->setDate((int) $today->format('Y'), ((intdiv(($month - 1), 3) * 3) + 1), 1);

		return $first->modify(sprintf('%+d months', ($quarters * 3)));
	}//end quarterStart()

	/**
	 * The first day of the month some months from the install day's own.
	 *
	 * @param DateTimeImmutable $today  The install day.
	 * @param int               $months Months to move: -1 is the last full month.
	 *
	 * @return DateTimeImmutable The month's first day, at the install day's time.
	 *
	 * @spec openspec/changes/example-set-month-dates/specs/example-sets/spec.md#requirement-a-date-may-be-anchored-to-a-month-req-exs-027
	 */
	private function monthStart(DateTimeImmutable $today, int $months): DateTimeImmutable {
		$first = $today->setDate((int) $today->format('Y'), (int) $today->format('n'), 1);

		return $first->modify(sprintf('%+d months', $months));
	}//end monthStart()

	/**
	 * The month a `{{month:m<±n>}}` placeholder names, as yyyy-mm: the month `n` months from the install day's own.
	 *
	 * @param string $rest  The reference after the colon, such as `m-1`.
	 * @param mixed  $today The install day.
	 *
	 * @return string|null `2026-09`, or null without an install day or when malformed.
	 *
	 * @spec openspec/changes/example-set-month-dates/specs/example-sets/spec.md#requirement-a-placeholder-may-name-a-month-req-exs-028
	 */
	public function month(string $rest, mixed $today): ?string {
		if (($today instanceof DateTimeImmutable) === false || preg_match('/^m(?<month>[+-]\d{1,2})$/', $rest, $match) !== 1) {
			return null;
		}

		return $this->monthStart(today: $today, months: (int) $match['month'])->format('Y-m');
	}//end month()
}//end class
