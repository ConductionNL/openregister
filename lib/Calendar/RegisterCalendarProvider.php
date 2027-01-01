<?php

/**
 * OpenRegister Calendar Provider
 *
 * Implements ICalendarProvider to register virtual calendars
 * for OpenRegister schemas with calendar-enabled date fields.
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

use OCP\Calendar\ICalendar;
use OCP\Calendar\ICalendarProvider;

/**
 * Calendar provider that creates virtual calendars from OpenRegister schemas
 *
 * Registers one ICalendar per schema that has calendarProvider.enabled = true
 * in its configuration. These virtual calendars surface object date fields
 * as read-only events in the Nextcloud Calendar app.
 *
 * @package OCA\OpenRegister\Calendar
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */
class RegisterCalendarProvider implements ICalendarProvider {

	/**
	 * Cached calendar-enabled schemas (per-request)
	 *
	 * @var array|null
	 */
	private ?array $enabledSchemasCache = null;

	/**
	 * The principal's saved-view calendars, per principal (per-request).
	 *
	 * Nextcloud's CalDAV plugin lists a principal's calendars several times in
	 * one request (getWrappedCalendars, hasCalendarInCalendarHome,
	 * getCalendarInCalendarHome); each listing read the saved views again.
	 *
	 * @var array<string, array>
	 */
	private array $viewCalendarsCache = [];

	/**
	 * Constructor
	 *
	 * @param RegisterCalendarSources $sources       Schema/register/object lookup, transformer and logger
	 * @param DeclaredDateCalendars   $declaredDates The calendars of declared object dates and saved calendar views
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function __construct(
		private readonly RegisterCalendarSources $sources,
		private readonly DeclaredDateCalendars $declaredDates,
	) {
	}//end __construct()

	/**
	 * Get virtual calendars for the given principal
	 *
	 * Returns one RegisterCalendar per schema that has calendar provider enabled.
	 * Respects RBAC: anonymous/unauthenticated principals get no calendars.
	 *
	 * @param string $principalUri The principal URI (e.g., principals/users/admin)
	 * @param array $calendarUris Optional URI filter to return only specific calendars
	 *
	 * @return array<array-key, ICalendar> The ICalendar instances
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	#[\Override]
	public function getCalendars(string $principalUri, array $calendarUris = []): array {
		try {
			// Reject anonymous/unauthenticated principals.
			if ($this->isValidUserPrincipal(principalUri: $principalUri) === false) {
				return [];
			}

			return $this->calendarsFor(principalUri: $principalUri, calendarUris: $calendarUris);
		} catch (\Exception $e) {
			$this->logLoadFailure(what: 'calendars', exception: $e);
			return [];
		}//end try
	}//end getCalendars()

	/**
	 * The calendars of every calendar-enabled schema and every saved calendar view, narrowed to the requested URIs.
	 *
	 * @param string             $principalUri The user principal
	 * @param array<int, string> $calendarUris The requested calendar URIs; empty for all
	 *
	 * @return array<int, ICalendar> The calendars
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	private function calendarsFor(string $principalUri, array $calendarUris): array {
		return [
			...$this->schemaCalendars(principalUri: $principalUri, calendarUris: $calendarUris),
			...$this->requestedViewCalendars(principalUri: $principalUri, calendarUris: $calendarUris),
		];
	}//end calendarsFor()

	/**
	 * The calendars of the calendar-enabled schemas, narrowed to the requested URIs.
	 *
	 * @param string             $principalUri The user principal
	 * @param array<int, string> $calendarUris The requested calendar URIs; empty for all
	 *
	 * @return array<int, ICalendar>
	 */
	private function schemaCalendars(string $principalUri, array $calendarUris): array {
		$calendars = [];
		foreach ($this->getCalendarEnabledSchemas() as $schemaData) {
			$calendarUri = 'openregister-schema-' . $schemaData['schema']->getId();
			if ($this->isRequested(calendarUri: $calendarUri, calendarUris: $calendarUris) === false) {
				continue;
			}

			$calendars[] = $this->calendarFor(schemaData: $schemaData, principalUri: $principalUri);
		}

		return $calendars;
	}//end schemaCalendars()

	/**
	 * The principal's saved calendar views, read once per request, narrowed to the requested URIs.
	 *
	 * @param string             $principalUri The user principal
	 * @param array<int, string> $calendarUris The requested calendar URIs; empty for all
	 *
	 * @return array<int, ICalendar>
	 */
	private function requestedViewCalendars(string $principalUri, array $calendarUris): array {
		$calendars = [];
		$this->viewCalendarsCache[$principalUri] ??= $this->declaredDates->viewCalendars(principalUri: $principalUri);
		foreach ($this->viewCalendarsCache[$principalUri] as $viewCalendar) {
			if ($this->isRequested(calendarUri: $viewCalendar->getUri(), calendarUris: $calendarUris) === true) {
				$calendars[] = $viewCalendar;
			}
		}

		return $calendars;
	}//end requestedViewCalendars()

	/**
	 * Whether a calendar is among the requested URIs (every calendar is, when none are requested).
	 *
	 * @param string             $calendarUri  The calendar's URI
	 * @param array<int, string> $calendarUris The requested calendar URIs; empty for all
	 *
	 * @return bool True when the calendar is requested
	 */
	private function isRequested(string $calendarUri, array $calendarUris): bool {
		return empty($calendarUris) === true || in_array($calendarUri, $calendarUris, true) === true;
	}//end isRequested()

	/**
	 * The calendar of one calendar-enabled schema for a principal.
	 *
	 * A schema that declares date kinds renders through the feed's event
	 * generator; one that declares none keeps today's virtual calendar.
	 *
	 * @param array{schema: \OCA\OpenRegister\Db\Schema, config: array} $schemaData   The schema and its calendar configuration
	 * @param string                               $principalUri The user principal
	 *
	 * @return ICalendar The calendar
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	private function calendarFor(array $schemaData, string $principalUri): ICalendar {
		if ($this->declaredDates->declaresDates(schema: $schemaData['schema'], config: $schemaData['config']) === true) {
			return $this->declaredDates->schemaCalendar(
				definition: new CalendarDefinition(schema: $schemaData['schema'], config: $schemaData['config']),
				principalUri: $principalUri
			);
		}

		return new RegisterCalendar(
			definition: new CalendarDefinition(schema: $schemaData['schema'], config: $schemaData['config']),
			principalUri: $principalUri,
			sources: $this->sources
		);
	}//end calendarFor()

	/**
	 * Get all schemas that have calendar provider enabled
	 *
	 * Results are cached within the request to avoid repeated DB queries.
	 *
	 * @return array Array of ['schema' => Schema, 'config' => array] entries
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	private function getCalendarEnabledSchemas(): array {
		if ($this->enabledSchemasCache !== null) {
			return $this->enabledSchemasCache;
		}

		try {
			// Bypass multi-tenancy: a user with read access to a schema's
			// objects (which is checked downstream when each calendar event
			// is fetched) should see the calendar even if the schema's
			// organisation differs from the user's active organisation.
			// Per-object ACLs gate the actual event content.
			// Only schemas whose configuration has a calendarProvider section are
			// read and built (the instance's other schemas are not hydrated).
			$candidates = $this->sources->catalog->schemas()->findAllWithConfigurationKey(key: 'calendarProvider', _multitenancy: false);
			$this->enabledSchemasCache = $this->calendarEnabled(schemas: $candidates);
		} catch (\Exception $e) {
			$this->logLoadFailure(what: 'schemas', exception: $e);
			$this->enabledSchemasCache = [];
		}

		return $this->enabledSchemasCache;
	}//end getCalendarEnabledSchemas()

	/**
	 * The schemas that carry a calendar provider configuration, with that configuration.
	 *
	 * @param array<int, \OCA\OpenRegister\Db\Schema> $schemas The schemas
	 *
	 * @return array<int, array{schema: \OCA\OpenRegister\Db\Schema, config: array}> The calendar-enabled schemas
	 */
	private function calendarEnabled(array $schemas): array {
		$enabled = [];
		foreach ($schemas as $schema) {
			$calendarConfig = $schema->getCalendarProviderConfig();

			if ($calendarConfig === null) {
				continue;
			}

			$enabled[] = [
				'schema' => $schema,
				'config' => $calendarConfig,
			];
		}

		return $enabled;
	}//end calendarEnabled()

	/**
	 * Log a failure to load calendars or schemas; the provider then answers none.
	 *
	 * @param string     $what      What failed to load
	 * @param \Exception $exception The failure
	 *
	 * @return void
	 */
	private function logLoadFailure(string $what, \Exception $exception): void {
		$this->sources->logger->warning(
			'[RegisterCalendarProvider] Failed to load ' . $what . ': ' . $exception->getMessage(),
			['exception' => $exception]
		);
	}//end logLoadFailure()

	/**
	 * Check if a principal URI represents a valid authenticated user
	 *
	 * @param string $principalUri The principal URI
	 *
	 * @return bool True if the principal is a valid user
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	private function isValidUserPrincipal(string $principalUri): bool {
		return preg_match('/^principals\/users\/.+$/', $principalUri) === 1;
	}//end isValidUserPrincipal()
}//end class
