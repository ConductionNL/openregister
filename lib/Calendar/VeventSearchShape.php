<?php

/**
 * VeventSearchShape — one generated VEVENT as an ICalendar::search() result.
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
 * @spec openspec/changes/platform-caldav-backend/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Calendar;

use DateTimeImmutable;
use DateTimeZone;
use Sabre\VObject\Component;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Throwable;

/**
 * Reads the unfolded iCalendar lines the feed's event generator produced for
 * one VEVENT and answers the array shape ICalendar::search() returns.
 *
 * The platform calendar renders nothing itself: it reads the very lines the
 * subscribable feed writes, so a date, an alarm or an attendee cannot differ
 * between the two surfaces. Properties are `[value, parameters]`; ATTENDEE is
 * a list of those, and a nested component (the VALARM) is a list of property
 * maps, as the platform's own CalDAV search answers them.
 *
 * @spec openspec/changes/platform-caldav-backend/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */
class VeventSearchShape {

	/**
	 * Properties that may occur more than once in one component.
	 *
	 * @var array<int, string>
	 */
	private const MULTI_VALUED = ['ATTENDEE'];

	/**
	 * Properties whose value is escaped TEXT.
	 *
	 * @var array<int, string>
	 */
	private const TEXT_VALUED = ['SUMMARY', 'DESCRIPTION', 'LOCATION', 'COMMENT'];

	/**
	 * The search result of one VEVENT, or null when the lines hold no VEVENT with a UID.
	 *
	 * @param array<int, string> $lines       The unfolded lines, BEGIN:VEVENT to END:VEVENT.
	 * @param string             $calendarKey The key and URI of the calendar the event is on.
	 *
	 * @return array{id: string, type: string, calendar-key: string, calendar-uri: string, objects: array<int, array<string, mixed>>}|null
	 *         The result, or null.
	 *
	 * @spec openspec/changes/platform-caldav-backend/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function toSearchResult(array $lines, string $calendarKey): ?array {
		$vevent = $this->component(lines: $lines, name: 'VEVENT');
		if ($vevent === null || isset($vevent['UID'][0]) === false || is_string($vevent['UID'][0]) === false) {
			return null;
		}

		return [
			'id' => $vevent['UID'][0],
			'type' => 'VEVENT',
			'calendar-key' => $calendarKey,
			'calendar-uri' => $calendarKey,
			'objects' => [$vevent],
		];
	}//end toSearchResult()

	/**
	 * Whether a search() call comes from Nextcloud's CalDAV wrapper of an app calendar.
	 *
	 * The platform reads one ICalendar::search() two ways. The calendar manager
	 * (searchForPrincipal) always passes options (at least `types`) and reads the
	 * result rows. The CalDAV wrapper (AppCalendar) passes no options, searches
	 * everything, a filename or a UID, and reads each result as a Sabre component
	 * (`$object['UID']`, `new VCalendar($results)`). Rows break the wrapper, so a
	 * calendar answers that call with components.
	 *
	 * @param string             $pattern          The searched value.
	 * @param array<int, string> $searchProperties The properties searched in.
	 * @param array              $options          The search options.
	 *
	 * @return bool True for the CalDAV wrapper's call: `search('')`, or a search on `UID` or `X-FILENAME` alone.
	 *
	 * @spec openspec/changes/platform-caldav-backend/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function wantsComponents(string $pattern, array $searchProperties, array $options): bool {
		if ($options !== []) {
			return false;
		}

		if ($searchProperties === []) {
			return $pattern === '';
		}

		return $searchProperties === ['UID'] || $searchProperties === ['X-FILENAME'];
	}//end wantsComponents()

	/**
	 * The search results as VEVENT components, narrowed the way the CalDAV wrapper searches.
	 *
	 * An empty pattern keeps every result; a `UID` search keeps the result with
	 * that UID; an `X-FILENAME` search keeps the result whose name `<UID>.ics` is.
	 *
	 * @param array<int, array<string, mixed>> $results          The search result rows.
	 * @param array<int, string>               $searchProperties The properties searched in.
	 * @param string                           $pattern          The searched value.
	 *
	 * @return array<int, Component> The VEVENT components.
	 *
	 * @spec openspec/changes/platform-caldav-backend/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function components(array $results, array $searchProperties, string $pattern): array {
		$components = [];
		foreach ($results as $result) {
			$vevent = ($result['objects'][0] ?? null);
			if (is_array($vevent) === false || $this->isWanted(vevent: $vevent, searchProperties: $searchProperties, pattern: $pattern) === false) {
				continue;
			}

			$document     = new VCalendar();
			$components[] = $this->toComponent(document: $document, name: (string)($result['type'] ?? 'VEVENT'), props: $vevent);
		}

		return $components;
	}//end components()

	/**
	 * Whether one VEVENT matches the wrapper's search.
	 *
	 * @param array<string, mixed> $vevent           The VEVENT properties.
	 * @param array<int, string>   $searchProperties The properties searched in.
	 * @param string               $pattern          The searched value.
	 *
	 * @return bool True when it matches.
	 */
	private function isWanted(array $vevent, array $searchProperties, string $pattern): bool {
		if ($pattern === '') {
			return true;
		}

		$uid = (string)($vevent['UID'][0] ?? '');
		if (in_array('UID', $searchProperties, true) === true && $uid === $pattern) {
			return true;
		}

		return in_array('X-FILENAME', $searchProperties, true) === true && $uid . '.ics' === $pattern;
	}//end isWanted()

	/**
	 * One component built from its property map: `[value, parameters]` pairs,
	 * lists of pairs for a repeated property, lists of maps for nested components.
	 *
	 * @param VCalendar            $document The document the component belongs to.
	 * @param string               $name     The component name.
	 * @param array<string, mixed> $props    The property map.
	 *
	 * @return Component The component.
	 */
	private function toComponent(VCalendar $document, string $name, array $props): Component {
		$component = $document->createComponent($name, [], false);
		if ($name === 'VEVENT') {
			$component = $this->newEvent(document: $document);
		}

		foreach ($props as $propName => $entry) {
			if (is_array($entry) === false || $entry === []) {
				continue;
			}

			if ($this->isComponentList(entry: $entry) === true) {
				foreach ($entry as $child) {
					$component->add($this->toComponent(document: $document, name: (string)$propName, props: $child));
				}

				continue;
			}

			$pairs = [$entry];
			if ($this->isPairList(entry: $entry) === true) {
				$pairs = $entry;
			}

			foreach ($pairs as $pair) {
				$component->add((string)$propName, $pair[0], (array)($pair[1] ?? []));
			}
		}//end foreach

		return $component;
	}//end toComponent()

	/**
	 * A VEVENT that also answers a property name as an array key.
	 *
	 * Nextcloud's AppCalendar groups the search results by `$object['UID']`.
	 * On a plain Sabre component that reads a numeric child list and warns
	 * "Undefined array key"; this event answers the UID property instead.
	 *
	 * @param VCalendar $document The document the event belongs to.
	 *
	 * @return VEvent The empty event.
	 */
	private function newEvent(VCalendar $document): VEvent {
		return new class($document, 'VEVENT', [], false) extends VEvent {
			/**
			 * Whether a property (by name) or a child (by index) exists.
			 *
			 * @param mixed $offset The property name or index.
			 *
			 * @return bool True when it exists.
			 */
			public function offsetExists($offset): bool {
				if (is_string($offset) === true) {
					return $this->__isset($offset);
				}

				return parent::offsetExists($offset);
			}//end offsetExists()

			/**
			 * The first property with that name, or the child at that index.
			 *
			 * @param mixed $offset The property name or index.
			 *
			 * @return mixed The property or child.
			 */
			public function offsetGet($offset): mixed {
				if (is_string($offset) === true) {
					return $this->__get($offset);
				}

				return parent::offsetGet($offset);
			}//end offsetGet()
		};
	}//end newEvent()

	/**
	 * Whether an entry is a list of nested components (each a property map with string keys).
	 *
	 * @param array $entry The entry.
	 *
	 * @return bool True for nested components.
	 */
	private function isComponentList(array $entry): bool {
		$first = ($entry[0] ?? null);

		return is_array($first) === true && $first !== [] && array_is_list($first) === false;
	}//end isComponentList()

	/**
	 * Whether an entry is a list of `[value, parameters]` pairs (a repeated property such as ATTENDEE).
	 *
	 * A single pair whose value is a list (CATEGORIES) is not: its second item is
	 * a parameter map, not a pair.
	 *
	 * @param array $entry The entry.
	 *
	 * @return bool True for a list of pairs.
	 */
	private function isPairList(array $entry): bool {
		foreach ($entry as $pair) {
			if (is_array($pair) === false || array_is_list($pair) === false || is_array($pair[1] ?? null) === false) {
				return false;
			}
		}

		return true;
	}//end isPairList()

	/**
	 * The instants a search result starts and ends, read from its DTSTART and DTEND.
	 *
	 * A VALUE=DATE value is a whole day in the tenant zone; a TZID value is a
	 * local time in that zone; a value ending in Z is UTC. An event without a
	 * readable DTEND ends where it starts.
	 *
	 * @param array<string, mixed> $vevent   The VEVENT properties of a search result.
	 * @param DateTimeZone         $timeZone The zone a date or a floating time is read in.
	 *
	 * @return array{start: DateTimeImmutable, end: DateTimeImmutable}|null The span, or null without a readable DTSTART.
	 *
	 * @spec openspec/changes/platform-caldav-backend/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function span(array $vevent, DateTimeZone $timeZone): ?array {
		$start = $this->instant(property: ($vevent['DTSTART'] ?? null), timeZone: $timeZone);
		if ($start === null) {
			return null;
		}

		$end = $this->instant(property: ($vevent['DTEND'] ?? null), timeZone: $timeZone);
		if ($end === null || $end < $start) {
			$end = $start;
		}

		return ['start' => $start, 'end' => $end];
	}//end span()

	/**
	 * The instant one date property names, or null when it is unreadable.
	 *
	 * @param mixed        $property The `[value, parameters]` pair.
	 * @param DateTimeZone $timeZone The fallback zone.
	 *
	 * @return DateTimeImmutable|null The instant.
	 */
	private function instant(mixed $property, DateTimeZone $timeZone): ?DateTimeImmutable {
		if (is_array($property) === false || is_string($property[0] ?? null) === false) {
			return null;
		}

		$value  = $property[0];
		$params = ($property[1] ?? []);
		$zone   = $this->zoneOf(params: $params, value: $value, fallback: $timeZone);
		$format = '!Ymd\THis';
		if (($params['VALUE'] ?? null) === 'DATE' || preg_match('/^\d{8}$/', $value) === 1) {
			$format = '!Ymd';
		}

		$parsed = DateTimeImmutable::createFromFormat($format, rtrim($value, 'Z'), $zone);
		if ($parsed === false) {
			return null;
		}

		return $parsed;
	}//end instant()

	/**
	 * The zone a date value is read in: UTC for a Z value, its TZID when it names a known one, else the fallback.
	 *
	 * @param mixed        $params   The property parameters.
	 * @param string       $value    The value.
	 * @param DateTimeZone $fallback The tenant zone.
	 *
	 * @return DateTimeZone The zone.
	 */
	private function zoneOf(mixed $params, string $value, DateTimeZone $fallback): DateTimeZone {
		if (str_ends_with($value, 'Z') === true) {
			return new DateTimeZone('UTC');
		}

		$tzid = (string)(((array)$params)['TZID'] ?? '');
		if ($tzid === '') {
			return $fallback;
		}

		try {
			return new DateTimeZone($tzid);
		} catch (Throwable $unknown) {
			unset($unknown);
			return $fallback;
		}
	}//end zoneOf()

	/**
	 * The properties of the first component of a name, with its nested components.
	 *
	 * @param array<int, string> $lines The unfolded lines.
	 * @param string             $name  The component name.
	 *
	 * @return array<string, mixed>|null The properties, or null when the component is absent or unterminated.
	 */
	private function component(array $lines, string $name): ?array {
		$stack = [];
		foreach ($lines as $line) {
			$result = $this->readLine(line: $line, stack: $stack, name: $name);
			if ($result['done'] !== null) {
				return $result['done'];
			}

			$stack = $result['stack'];
		}

		return null;
	}//end component()

	/**
	 * Apply one line to the component stack.
	 *
	 * @param string                                                     $line  The line.
	 * @param array<int, array{name: string, props: array<string, mixed>}> $stack The open components.
	 * @param string                                                     $name  The component sought.
	 *
	 * @return array{stack: array<int, array{name: string, props: array<string, mixed>}>, done: array<string, mixed>|null}
	 *         The new stack, and the sought component once it closes.
	 */
	private function readLine(string $line, array $stack, string $name): array {
		if (str_starts_with($line, 'BEGIN:') === true) {
			$stack[] = ['name' => strtoupper(substr($line, 6)), 'props' => []];
			return ['stack' => $stack, 'done' => null];
		}

		if (str_starts_with($line, 'END:') === true) {
			return $this->closeComponent(stack: $stack, name: $name);
		}

		if ($stack === []) {
			return ['stack' => $stack, 'done' => null];
		}

		$property = $this->property(line: $line);
		if ($property !== null) {
			$top = (count($stack) - 1);
			$stack[$top]['props'] = $this->withProperty(props: $stack[$top]['props'], property: $property);
		}

		return ['stack' => $stack, 'done' => null];
	}//end readLine()

	/**
	 * Close the innermost component: it is the result when it is the one sought, else it nests in its parent.
	 *
	 * @param array<int, array{name: string, props: array<string, mixed>}> $stack The open components.
	 * @param string                                                     $name  The component sought.
	 *
	 * @return array{stack: array<int, array{name: string, props: array<string, mixed>}>, done: array<string, mixed>|null}
	 *         The new stack, and the sought component when it just closed.
	 */
	private function closeComponent(array $stack, string $name): array {
		$closed = array_pop($stack);
		if ($closed === null) {
			return ['stack' => $stack, 'done' => null];
		}

		if ($closed['name'] === $name) {
			return ['stack' => $stack, 'done' => $closed['props']];
		}

		if ($stack !== []) {
			$top = (count($stack) - 1);
			$stack[$top]['props'][$closed['name']][] = $closed['props'];
		}

		return ['stack' => $stack, 'done' => null];
	}//end closeComponent()

	/**
	 * Properties with one more added: appended for a multi-valued property, set otherwise.
	 *
	 * @param array<string, mixed>                                $props    The properties so far.
	 * @param array{name: string, value: mixed, params: array<string, string>} $property The property.
	 *
	 * @return array<string, mixed> The properties.
	 */
	private function withProperty(array $props, array $property): array {
		$pair = [$property['value'], $property['params']];
		if (in_array($property['name'], self::MULTI_VALUED, true) === true) {
			$props[$property['name']][] = $pair;
			return $props;
		}

		$props[$property['name']] = $pair;

		return $props;
	}//end withProperty()

	/**
	 * One content line as a name, a value and its parameters; null when it has no colon.
	 *
	 * @param string $line The unfolded line.
	 *
	 * @return array{name: string, value: mixed, params: array<string, string>}|null The property.
	 */
	private function property(string $line): ?array {
		$colon = $this->firstUnquoted(text: $line, char: ':');
		if ($colon === null) {
			return null;
		}

		$head  = $this->splitUnquoted(text: substr($line, 0, $colon), char: ';');
		$name  = strtoupper((string)array_shift($head));
		$value = substr($line, ($colon + 1));

		return [
			'name' => $name,
			'value' => $this->typedValue(name: $name, value: $value),
			'params' => $this->parameters(parts: $head),
		];
	}//end property()

	/**
	 * A raw value as the search result carries it: TEXT unescaped, CATEGORIES as a list.
	 *
	 * @param string $name  The property name.
	 * @param string $value The raw value.
	 *
	 * @return mixed The value.
	 */
	private function typedValue(string $name, string $value): mixed {
		if ($name === 'CATEGORIES') {
			return array_map(
				fn (string $category): string => $this->unescape(text: $category),
				$this->splitUnescaped(text: $value)
			);
		}

		if (in_array($name, self::TEXT_VALUED, true) === true) {
			return $this->unescape(text: $value);
		}

		return $value;
	}//end typedValue()

	/**
	 * The `NAME=value` parameters of a property, unquoted.
	 *
	 * @param array<int, string> $parts The parts after the property name.
	 *
	 * @return array<string, string> The parameters.
	 */
	private function parameters(array $parts): array {
		$params = [];
		foreach ($parts as $part) {
			$equals = strpos($part, '=');
			if ($equals === false) {
				continue;
			}

			$params[strtoupper(substr($part, 0, $equals))] = trim(substr($part, ($equals + 1)), '"');
		}

		return $params;
	}//end parameters()

	/**
	 * The offset of the first occurrence of a character outside double quotes.
	 *
	 * @param string $text The text.
	 * @param string $char The character.
	 *
	 * @return int|null The offset, or null.
	 */
	private function firstUnquoted(string $text, string $char): ?int {
		$quoted = false;
		$length = strlen($text);
		for ($i = 0; $i < $length; $i++) {
			if ($text[$i] === '"') {
				$quoted = !$quoted;
				continue;
			}

			if ($text[$i] === $char && $quoted === false) {
				return $i;
			}
		}

		return null;
	}//end firstUnquoted()

	/**
	 * Split text on a character outside double quotes.
	 *
	 * @param string $text The text.
	 * @param string $char The separator.
	 *
	 * @return array<int, string> The parts.
	 */
	private function splitUnquoted(string $text, string $char): array {
		$parts  = [];
		$offset = $this->firstUnquoted(text: $text, char: $char);
		while ($offset !== null) {
			$parts[] = substr($text, 0, $offset);
			$text    = substr($text, ($offset + 1));
			$offset  = $this->firstUnquoted(text: $text, char: $char);
		}

		$parts[] = $text;

		return $parts;
	}//end splitUnquoted()

	/**
	 * Split a TEXT list on commas that are not escaped.
	 *
	 * @param string $text The list.
	 *
	 * @return array<int, string> The still-escaped items.
	 */
	private function splitUnescaped(string $text): array {
		return (array)preg_split('/(?<!\\\\),/', $text);
	}//end splitUnescaped()

	/**
	 * Undo RFC 5545 TEXT escaping.
	 *
	 * @param string $text The escaped text.
	 *
	 * @return string The text.
	 */
	private function unescape(string $text): string {
		// The strtr() call replaces the longest match first and never rescans, so `\\n` stays a backslash and an n.
		return strtr($text, ['\\\\' => '\\', '\\;' => ';', '\\,' => ',', '\\n' => "\n", '\\N' => "\n"]);
	}//end unescape()
}//end class
