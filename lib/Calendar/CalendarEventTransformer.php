<?php

/**
 * OpenRegister Calendar Event Transformer
 *
 * Transforms ObjectEntity data into VEVENT-compatible arrays
 * for the Nextcloud Calendar app.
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
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IURLGenerator;

/**
 * Transforms OpenRegister objects into VEVENT-compatible arrays
 *
 * This class converts ObjectEntity instances into the array format expected
 * by Nextcloud's ICalendar::search() return type, following RFC 5545 VEVENT
 * conventions.
 *
 * @package OCA\OpenRegister\Calendar
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class CalendarEventTransformer {

	/**
	 * Default calendar color when not configured
	 *
	 * @var string
	 */
	public const DEFAULT_COLOR = '#0082C9';

	/**
	 * Constructor.
	 *
	 * @param IURLGenerator|null $urlGenerator Makes the event URL absolute (RFC 5545 URL is a URI).
	 */
	public function __construct(
		private readonly ?IURLGenerator $urlGenerator=null,
	) {
	}//end __construct()

	/**
	 * Transform an ObjectEntity into a VEVENT-compatible array
	 *
	 * @param ObjectEntity       $object   The object to transform
	 * @param CalendarDefinition $calendar The schema this object belongs to and its calendar configuration
	 *
	 * @return array|null The VEVENT array, or null if the object lacks required date data
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function transform(ObjectEntity $object, CalendarDefinition $calendar): ?array {
		if ($this->startValue(object: $object, calendar: $calendar) === null) {
			return null;
		}

		$calendarKey = 'openregister-schema-' . $calendar->schema->getId();
		return [
			'id' => $this->eventUid(object: $object, calendar: $calendar),
			'type' => 'VEVENT',
			'calendar-key' => $calendarKey,
			'calendar-uri' => $calendarKey,
			'objects' => [$this->veventProperties(object: $object, calendar: $calendar)],
		];
	}//end transform()

	/**
	 * The object's start value, when the calendar declares a start field and the object fills it.
	 *
	 * @param ObjectEntity       $object   The object
	 * @param CalendarDefinition $calendar The calendar the object appears on
	 *
	 * @return mixed The start value, or null when there is no (non-empty) start
	 */
	private function startValue(ObjectEntity $object, CalendarDefinition $calendar): mixed {
		$dtstartField = $calendar->config['dtstart'] ?? null;
		if ($dtstartField === null) {
			return null;
		}

		$dtstartValue = $object->getObject()[$dtstartField] ?? null;
		if (empty($dtstartValue) === true) {
			return null;
		}

		return $dtstartValue;
	}//end startValue()

	/**
	 * The stable event UID of an object on a schema calendar.
	 *
	 * @param ObjectEntity       $object   The object
	 * @param CalendarDefinition $calendar The calendar the object appears on
	 *
	 * @return string The UID
	 */
	private function eventUid(ObjectEntity $object, CalendarDefinition $calendar): string {
		return 'openregister-' . $calendar->schema->getId() . '-' . $object->getUuid();
	}//end eventUid()

	/**
	 * The VEVENT properties of an object with a start value.
	 *
	 * @param ObjectEntity       $object   The object
	 * @param CalendarDefinition $calendar The calendar the object appears on
	 *
	 * @return array<string, array> The properties, each as [value, parameters]
	 */
	private function veventProperties(ObjectEntity $object, CalendarDefinition $calendar): array {
		$veventProperties  = $this->identityProperties(object: $object, calendar: $calendar);
		$veventProperties += $this->timeProperties(objectData: $object->getObject(), calendar: $calendar);
		$veventProperties += $this->optionalProperties(objectData: $object->getObject(), calendarConfig: $calendar->config);
		$veventProperties['URL'] = [$this->objectUrl(object: $object, calendar: $calendar), []];

		return $veventProperties;
	}//end veventProperties()

	/**
	 * The UID and SUMMARY properties of an object's event.
	 *
	 * @param ObjectEntity       $object   The object
	 * @param CalendarDefinition $calendar The calendar the object appears on
	 *
	 * @return array<string, array> The properties, each as [value, parameters]
	 */
	private function identityProperties(ObjectEntity $object, CalendarDefinition $calendar): array {
		return [
			'UID' => [$this->eventUid(object: $object, calendar: $calendar), []],
			'SUMMARY' => [$this->summary(object: $object, calendar: $calendar), []],
		];
	}//end identityProperties()

	/**
	 * The DTSTART, DTEND, STATUS, TRANSP and CATEGORIES properties of an object's event.
	 *
	 * @param array              $objectData The object data, with a start value
	 * @param CalendarDefinition $calendar   The calendar the object appears on
	 *
	 * @return array<string, array> The properties, each as [value, parameters]
	 */
	private function timeProperties(array $objectData, CalendarDefinition $calendar): array {
		return [
			'DTSTART' => $this->formatDateValue(value: $objectData[$calendar->config['dtstart']], allDay: $calendar->allDay()),
			'DTEND' => $this->buildDtend(objectData: $objectData, calendar: $calendar),
			'STATUS' => [$this->resolveStatus(objectData: $objectData, calendarConfig: $calendar->config), []],
			'TRANSP' => ['TRANSPARENT', []],
			'CATEGORIES' => [['OpenRegister', $calendar->schema->getTitle() ?? 'Schema'], []],
		];
	}//end timeProperties()

	/**
	 * The event title: the calendar's title template filled from the object, or the object UUID.
	 *
	 * @param ObjectEntity       $object   The object
	 * @param CalendarDefinition $calendar The calendar the object appears on
	 *
	 * @return string The title
	 */
	private function summary(ObjectEntity $object, CalendarDefinition $calendar): string {
		return $this->interpolateTemplate(
			template: $calendar->config['titleTemplate'] ?? $object->getUuid(),
			objectData: $object->getObject()
		);
	}//end summary()

	/**
	 * The URL of the object in OpenRegister.
	 *
	 * @param ObjectEntity       $object   The object
	 * @param CalendarDefinition $calendar The calendar the object appears on
	 *
	 * @return string The URL: absolute through the URL generator (public address,
	 *                index.php when pretty URLs are off), the bare path without one.
	 */
	private function objectUrl(ObjectEntity $object, CalendarDefinition $calendar): string {
		if ($this->urlGenerator !== null) {
			return $this->urlGenerator->linkToRouteAbsolute(
				'openregister.ui.objectDetail',
				[
					'register' => (string)$object->getRegister(),
					'schema'   => (string)$calendar->schema->getId(),
					'id'       => (string)$object->getUuid(),
				]
			);
		}

		return '/apps/openregister/objects/' . $object->getRegister() . '/' . $calendar->schema->getId() . '/' . $object->getUuid();
	}//end objectUrl()

	/**
	 * The optional DESCRIPTION and LOCATION properties, each present only when configured and non-empty.
	 *
	 * @param array $objectData     The object data
	 * @param array $calendarConfig The calendar provider configuration
	 *
	 * @return array<string, array{0: mixed, 1: array}> The properties.
	 */
	private function optionalProperties(array $objectData, array $calendarConfig): array {
		$properties  = [];
		$description = $this->configuredDescription(objectData: $objectData, calendarConfig: $calendarConfig);
		if ($description !== null) {
			$properties['DESCRIPTION'] = [$description, []];
		}

		$location = $this->configuredLocation(objectData: $objectData, calendarConfig: $calendarConfig);
		if ($location !== null) {
			$properties['LOCATION'] = [$location, []];
		}

		return $properties;
	}//end optionalProperties()

	/**
	 * The event description: the calendar's description template filled from the object, when one is configured.
	 *
	 * @param array $objectData     The object data
	 * @param array $calendarConfig The calendar provider configuration
	 *
	 * @return string|null The description, or null without a (non-empty) template.
	 */
	private function configuredDescription(array $objectData, array $calendarConfig): ?string {
		if (empty($calendarConfig['descriptionTemplate']) === true) {
			return null;
		}

		return $this->interpolateTemplate(template: $calendarConfig['descriptionTemplate'], objectData: $objectData);
	}//end configuredDescription()

	/**
	 * The object's location, when a location field is configured and the object fills it.
	 *
	 * @param array $objectData     The object data
	 * @param array $calendarConfig The calendar provider configuration
	 *
	 * @return mixed The location value, or null.
	 */
	private function configuredLocation(array $objectData, array $calendarConfig): mixed {
		if (empty($calendarConfig['locationField']) === true) {
			return null;
		}

		$locationValue = ($objectData[$calendarConfig['locationField']] ?? null);
		if (empty($locationValue) === true) {
			return null;
		}

		return $locationValue;
	}//end configuredLocation()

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
	 * Build DTEND value from configuration
	 *
	 * @param array              $objectData The object data
	 * @param CalendarDefinition $calendar   The calendar configuration (dtstart/dtend fields, all-day mode)
	 *
	 * @return array The formatted [value, params] array for DTEND
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	private function buildDtend(array $objectData, CalendarDefinition $calendar): array {
		$configured = $this->configuredDtend(objectData: $objectData, calendar: $calendar);
		if ($configured !== null) {
			return $configured;
		}

		return $this->defaultDtend(dtstartValue: $objectData[$calendar->dtstartField()], allDay: $calendar->allDay());
	}//end buildDtend()

	/**
	 * DTEND from the calendar's end field, when it is configured and the object fills it.
	 *
	 * @param array              $objectData The object data
	 * @param CalendarDefinition $calendar   The calendar the object appears on
	 *
	 * @return array|null [value, parameters], or null when there is no end value
	 */
	private function configuredDtend(array $objectData, CalendarDefinition $calendar): ?array {
		$calendarConfig = $calendar->config;
		if (empty($calendarConfig['dtend']) === true) {
			return null;
		}

		$dtendValue = $objectData[$calendarConfig['dtend']] ?? null;
		if (empty($dtendValue) === true) {
			return null;
		}

		return $this->formatDateValue(value: $dtendValue, allDay: $calendar->allDay());
	}//end configuredDtend()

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
	 */
	private function defaultDtend(string $dtstartValue, bool $allDay): array {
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

	/**
	 * Interpolate a template string with object data
	 *
	 * Replaces {property} placeholders with values from object data.
	 * Missing properties are replaced with empty strings.
	 *
	 * Matches Mustache-style `{{ key }}` tokens, the convention of the
	 * notification dispatcher's interpolate() helper. The earlier single-brace
	 * `{key}` pattern silently corrupted any template that used the standard
	 * `{{...}}` form: `{{title}}` rendered as `}`, because the regex consumed the
	 * leading `{{title}` greedily and left the trailing `}` behind.
	 *
	 * @param string $template The template string with {property} placeholders
	 * @param array $objectData The object data array
	 *
	 * @return string The interpolated string
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function interpolateTemplate(string $template, array $objectData): string {
		return preg_replace_callback(
			'/\{\{\s*([a-zA-Z0-9_.-]+)\s*\}\}/',
			fn (array $matches): string => $this->templateValue(value: $objectData[$matches[1]] ?? ''),
			$template
		) ?? $template;
	}//end interpolateTemplate()

	/**
	 * The text a template token renders: an array as JSON, anything else as a string.
	 *
	 * @param mixed $value The object's value for the token's key ('' when absent)
	 *
	 * @return string The rendered text
	 */
	private function templateValue(mixed $value): string {
		if (is_array($value) === true) {
			return (string)json_encode($value);
		}

		return (string)$value;
	}//end templateValue()

	/**
	 * Resolve the VEVENT STATUS from object data using status mapping
	 *
	 * @param array $objectData The object data
	 * @param array $calendarConfig The calendar configuration
	 *
	 * @return string The VEVENT STATUS value (CONFIRMED, CANCELLED, TENTATIVE)
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	private function resolveStatus(array $objectData, array $calendarConfig): string {
		if (empty($calendarConfig['statusMapping']) === true || empty($calendarConfig['statusField']) === true) {
			return 'CONFIRMED';
		}

		$statusValue = $objectData[$calendarConfig['statusField']] ?? null;

		if ($statusValue === null) {
			return 'CONFIRMED';
		}

		return $calendarConfig['statusMapping'][$statusValue] ?? 'CONFIRMED';
	}//end resolveStatus()
}//end class
