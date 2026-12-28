<?php

/**
 * DeclaredDateSearchFilter — which generated events a calendar search matches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Calendar
 * @package  OCA\OpenRegister\Calendar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-the-platform-calendar-is-read-only-and-resolved-per-principal-req-pcb-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Calendar;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Service\Calendar\ObjectDateEvents;
use Throwable;

/**
 * Decides whether a generated event matches a calendar search: its summary
 * holds the pattern and its span overlaps the timerange.
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-the-platform-calendar-is-read-only-and-resolved-per-principal-req-pcb-002
 */
class DeclaredDateSearchFilter {

	/**
	 * Constructor.
	 *
	 * @param VeventSearchShape $shape Reads a generated VEVENT's span.
	 */
	public function __construct(
		private readonly VeventSearchShape $shape,
	) {
	}//end __construct()

	/**
	 * Whether an event matches the search's pattern and timerange.
	 *
	 * @param array<string, mixed> $vevent The VEVENT properties.
	 * @param ObjectDateEvents     $events The generated events, for their zone.
	 * @param CalendarSearchQuery  $query  The search.
	 *
	 * @return bool True on a match.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-the-platform-calendar-is-read-only-and-resolved-per-principal-req-pcb-002
	 */
	public function matches(array $vevent, ObjectDateEvents $events, CalendarSearchQuery $query): bool {
		return $this->matchesPattern(vevent: $vevent, pattern: $query->pattern) === true
			&& $this->withinTimerange(vevent: $vevent, events: $events, options: $query->options) === true;
	}//end matches()

	/**
	 * Whether an event's summary contains the pattern ('' matches every event).
	 *
	 * @param array<string, mixed> $vevent  The VEVENT properties.
	 * @param string               $pattern The pattern.
	 *
	 * @return bool True on a match.
	 */
	private function matchesPattern(array $vevent, string $pattern): bool {
		if ($pattern === '') {
			return true;
		}

		$summary = ($vevent['SUMMARY'][0] ?? '');

		return is_string($summary) === true && stripos($summary, $pattern) !== false;
	}//end matchesPattern()

	/**
	 * Whether an event overlaps the search timerange (every event does when none is given).
	 *
	 * @param array<string, mixed> $vevent  The VEVENT properties.
	 * @param ObjectDateEvents     $events  The generated events, for their zone.
	 * @param array<string, mixed> $options The search options.
	 *
	 * @return bool True when the event is in range.
	 */
	private function withinTimerange(array $vevent, ObjectDateEvents $events, array $options): bool {
		$timerange = ($options['timerange'] ?? null);
		if (is_array($timerange) === false || $timerange === []) {
			return true;
		}

		$span = $this->shape->span(vevent: $vevent, timeZone: $events->timeZone);
		if ($span === null) {
			return false;
		}

		return $this->spanOverlaps(span: $span, timerange: $timerange);
	}//end withinTimerange()

	/**
	 * Whether an event's span overlaps the timerange; an absent or unreadable bound is open.
	 *
	 * @param array<string, mixed> $span      The event's start and end.
	 * @param array<string, mixed> $timerange The search timerange.
	 *
	 * @return bool
	 */
	private function spanOverlaps(array $span, array $timerange): bool {
		$from  = $this->bound(value: ($timerange['start'] ?? null));
		$until = $this->bound(value: ($timerange['end'] ?? null));

		return ($from === null || $span['end'] >= $from) && ($until === null || $span['start'] <= $until);
	}//end spanOverlaps()

	/**
	 * A timerange bound as an instant, or null when absent or unreadable.
	 *
	 * @param mixed $value The bound.
	 *
	 * @return DateTimeImmutable|null The instant.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DateTimeImmutable::createFromInterface is the PHP conversion.
	 */
	private function bound(mixed $value): DateTimeImmutable|null {
		if ($value instanceof DateTimeInterface) {
			return DateTimeImmutable::createFromInterface($value);
		}

		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable $unreadable) {
			unset($unreadable);
			return null;
		}
	}//end bound()
}//end class
