<?php

/**
 * OpenRegister calendar VEVENT reader
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use Exception;
use Sabre\VObject\Component;
use Sabre\VObject\Document;

/**
 * Reads what the calendar link service caches and shows from a VEVENT and
 * from a CalDAV calendar row: its fields, its UID, its attendees, and whether
 * a calendar holds events at all.
 *
 * @spec openspec/specs/integration-calendar/spec.md
 */
final class CalendarVeventReader {

	/**
	 * The cacheable fields of a VEVENT: summary, start, end and location.
	 *
	 * @param Component $vevent The VEVENT.
	 *
	 * @return array{summary:?string, dtstart:?DateTime, dtend:?DateTime, location:?string}
	 *
	 * @spec openspec/specs/integration-calendar/spec.md
	 */
	public function locatedFields(Component $vevent): array {
		return [
			'summary' => $this->veventText(vevent: $vevent, name: 'SUMMARY'),
			'dtstart' => $this->veventDateTime(vevent: $vevent, name: 'DTSTART'),
			'dtend' => $this->veventDateTime(vevent: $vevent, name: 'DTEND'),
			'location' => $this->veventText(vevent: $vevent, name: 'LOCATION'),
		];
	}//end locatedFields()

	/**
	 * Whether the parsed VEVENT exists and carries the expected UID.
	 *
	 * @param mixed  $vevent      The parsed VEVENT, or null.
	 * @param string $expectedUid UID to match.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/integration-calendar/spec.md
	 */
	public function hasUid(mixed $vevent, string $expectedUid): bool {
		return $vevent !== null && isset($vevent->UID) === true && (string)$vevent->UID === $expectedUid;
	}//end hasUid()

	/**
	 * A date-time property of a VEVENT; null when the event does not have it.
	 *
	 * @param Component $vevent The VEVENT.
	 * @param string    $name   Property name, such as DTSTART.
	 *
	 * @return DateTime|null The value.
	 */
	private function veventDateTime(Component $vevent, string $name): ?DateTime {
		if (isset($vevent->{$name}) === false) {
			return null;
		}

		return DateTime::createFromInterface($vevent->{$name}->getDateTime());
	}//end veventDateTime()

	/**
	 * A text property of a VEVENT; null when the event does not have it.
	 *
	 * @param Component $vevent The VEVENT.
	 * @param string    $name   Property name, such as LOCATION.
	 *
	 * @return string|null The value.
	 */
	private function veventText(Component $vevent, string $name): ?string {
		if (isset($vevent->{$name}) === false) {
			return null;
		}

		return (string)$vevent->{$name};
	}//end veventText()

	/**
	 * The first VEVENT of a parsed iCalendar document, or null when it has none.
	 *
	 * @param Document $document The parsed document.
	 *
	 * @return mixed The VEVENT component.
	 *
	 * @spec openspec/specs/integration-calendar/spec.md
	 */
	public function firstVevent(Document $document): mixed {
		$events = $document->select('VEVENT');
		if ($events === []) {
			return null;
		}

		return current($events);
	}//end firstVevent()

	/**
	 * The ATTENDEE properties of a VEVENT as name/email/partstat rows.
	 *
	 * @param Component $vevent The VEVENT.
	 *
	 * @return list<array{name:string,email:string,partstat:string}>
	 *
	 * @spec openspec/specs/integration-calendar/spec.md
	 */
	public function attendeeRows(Component $vevent): array {
		$attendees = [];
		foreach ($vevent->select('ATTENDEE') as $attendee) {
			$attendees[] = [
				'name' => (string)($attendee['CN'] ?? ''),
				'email' => str_ireplace('mailto:', '', (string)$attendee),
				'partstat' => strtolower((string)($attendee['PARTSTAT'] ?? 'needs-action')),
			];
		}

		return $attendees;
	}//end attendeeRows()

	/**
	 * Decide whether a CalDAV calendar row supports VEVENT.
	 *
	 * @param array<string,mixed> $calendar Row from CalDavBackend::getCalendarsForUser().
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/integration-calendar/spec.md
	 */
	public function calendarSupportsVevent(array $calendar): bool {
		$components = $calendar['{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set'] ?? null;
		if ($components === null) {
			return false;
		}

		return match (true) {
			is_object($components) === true && method_exists($components, 'getValue') === true
				=> $this->componentListContainsVevent(components: $components->getValue()),
			is_string($components) === true => stripos($components, 'VEVENT') !== false,
			is_iterable($components) === true => $this->componentListContainsVevent(components: $components),
			default => false,
		};
	}//end calendarSupportsVevent()

	/**
	 * Check whether an iterable list of component names contains 'VEVENT'.
	 *
	 * @param iterable<mixed> $components List of component name strings.
	 *
	 * @return bool
	 */
	private function componentListContainsVevent(iterable $components): bool {
		foreach ($components as $comp) {
			if (strtoupper((string)$comp) === 'VEVENT') {
				return true;
			}
		}

		return false;
	}//end componentListContainsVevent()

	/**
	 * Parse a possibly-null event date/time value into a DateTime object.
	 *
	 * Returns null when the value is absent or cannot be parsed.
	 *
	 * @param mixed $value Raw date/time string or null from the event array.
	 *
	 * @return DateTime|null
	 *
	 * @spec openspec/specs/integration-calendar/spec.md
	 */
	public function parseEventDateTime(mixed $value): ?DateTime {
		if ($value === null) {
			return null;
		}

		try {
			return new DateTime((string)$value);
		} catch (Exception $e) {
			return null;
		}
	}//end parseEventDateTime()
}//end class
