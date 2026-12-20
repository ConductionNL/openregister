<?php

/**
 * VeventComponents — ICalendar::search() results as Sabre VEVENT components.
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
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Calendar;

use Sabre\VObject\Component;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;

/**
 * Answers Nextcloud's CalDAV wrapper of an app calendar.
 *
 * The wrapper (AppCalendar) reads search() results as Sabre components and
 * wraps them in a VCalendar; the calendar manager reads the same call's
 * result rows. This turns the rows into components, property for property,
 * so the CalDAV calendar and the feed carry the same event.
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */
class VeventComponents {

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
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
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
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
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

			$this->addPairs(component: $component, name: (string)$propName, entry: $entry);
		}//end foreach

		return $component;
	}//end toComponent()

	/**
	 * Add a property's value pairs to a component.
	 *
	 * @param Component $component The component.
	 * @param string    $name      The property name.
	 * @param array     $entry     One pair, or a list of pairs.
	 *
	 * @return void
	 */
	private function addPairs(Component $component, string $name, array $entry): void {
		$pairs = [$entry];
		if ($this->isPairList(entry: $entry) === true) {
			$pairs = $entry;
		}

		foreach ($pairs as $pair) {
			$component->add($name, $pair[0], (array)($pair[1] ?? []));
		}
	}//end addPairs()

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
			 *
			 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
			 */
			#[\Override]
			public function offsetExists($offset): bool {
				if (is_string($offset) === true) {
					return $this->__isset(name: $offset);
				}

				return parent::offsetExists(offset: $offset);
			}//end offsetExists()

			/**
			 * The first property with that name, or the child at that index.
			 *
			 * @param mixed $offset The property name or index.
			 *
			 * @return mixed The property or child.
			 *
			 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
			 */
			#[\Override]
			public function offsetGet($offset): mixed {
				if (is_string($offset) === true) {
					return $this->__get(name: $offset);
				}

				return parent::offsetGet(offset: $offset);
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
}//end class
