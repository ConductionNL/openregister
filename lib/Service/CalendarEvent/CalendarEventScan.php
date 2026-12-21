<?php

/**
 * CalendarEventScan
 *
 * Reads the VEVENTs stored in a calendar into event arrays.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\CalendarEvent
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-webhookeventlistener-must-extract-structured-payloads-from-all-event-types
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\CalendarEvent;

use Exception;
use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Service\CalendarObjectRef;
use OCA\OpenRegister\Service\CalendarScanRun;
use OCA\OpenRegister\Service\StoredEvent;
use Psr\Log\LoggerInterface;
use Sabre\VObject\Document;
use Sabre\VObject\Parser\MimeDir;

/**
 * Reads the VEVENTs stored in a calendar into event arrays.
 *
 * Moved out of CalendarEventService, which uses it.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\CalendarEvent
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */
final class CalendarEventScan {

	/**
	 * Reads parsed VEVENTs into event arrays.
	 *
	 * @var VeventCodec
	 */
	private readonly VeventCodec $veventCodec;

	/**
	 * Constructor.
	 *
	 * @param CalDavBackend   $calDavBackend CalDAV backend
	 * @param LoggerInterface $logger        Logs events that fail to parse
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CalDavBackend $calDavBackend,
		private readonly LoggerInterface $logger,
	) {
		$this->veventCodec = new VeventCodec();
	}//end __construct()

	/**
	 * Parse every VEVENT in a calendar whose raw data mentions a needle.
	 *
	 * Objects that are missing, empty, do not mention the needle or are not
	 * VEVENTs are skipped; one that fails to parse is logged and skipped.
	 *
	 * @param mixed  $calendarId The calendar ID.
	 * @param string $needle     Text the raw iCalendar data must contain.
	 *
	 * @return list<array<string, mixed>> The parsed events.
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function parsedEventsIn(mixed $calendarId, string $needle): array {
		$events = [];
		$scan   = new CalendarScanRun(calendarId: $calendarId, needle: $needle);
		foreach ($this->calDavBackend->getCalendarObjects($calendarId) as $calendarObject) {
			$event = $this->parseStoredEvent(scan: $scan, uri: $calendarObject['uri']);
			if ($event !== null) {
				$events[] = $event;
			}
		}

		return $events;
	}//end parsedEventsIn()

	/**
	 * Parse one stored calendar object into an event array, if it is a VEVENT mentioning the needle.
	 *
	 * @param CalendarScanRun $scan The calendar being scanned and the text the raw iCalendar data must contain.
	 * @param string          $uri  The calendar object URI.
	 *
	 * @return array<string, mixed>|null The event, or null when skipped.
	 */
	private function parseStoredEvent(CalendarScanRun $scan, string $uri): ?array {
		$calendarData = ($this->calDavBackend->getCalendarObject($scan->calendarId, $uri)['calendardata'] ?? null);
		if (empty($calendarData) === true || $this->mentionsAll(data: $calendarData, needles: [$scan->needle, 'VEVENT']) === false) {
			return null;
		}

		try {
			return $this->veventToArray(stored: new StoredEvent(calendarId: (string)$scan->calendarId, uri: $uri, calendarData: $calendarData));
		} catch (Exception $e) {
			$this->logParseFailure(e: $e, uri: $uri);
			return null;
		}
	}//end parseStoredEvent()

	/**
	 * Whether a string contains every needle.
	 *
	 * @param string       $data    The haystack.
	 * @param list<string> $needles The needles.
	 *
	 * @return bool
	 */
	private function mentionsAll(string $data, array $needles): bool {
		foreach ($needles as $needle) {
			if (strpos($data, $needle) === false) {
				return false;
			}
		}

		return true;
	}//end mentionsAll()

	/**
	 * Log a calendar object that could not be turned into an event.
	 *
	 * @param Exception $e   The failure.
	 * @param string    $uri The calendar object URI.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function logParseFailure(Exception $e, string $uri): void {
		$this->logger->warning('Failed to parse calendar event: ' . $e->getMessage(), ['uri' => $uri]);
	}//end logParseFailure()

	/**
	 * Load a stored calendar object that must hold a VEVENT.
	 *
	 * @param int    $calendarId The calendar ID.
	 * @param string $eventUri   The event URI.
	 *
	 * @return Document The parsed calendar object.
	 *
	 * @throws Exception If the event is not found or is not a VEVENT.
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function readVevent(int $calendarId, string $eventUri): Document {
		$existing = $this->calDavBackend->getCalendarObject($calendarId, $eventUri);
		if ($existing === null) {
			throw new Exception('Calendar event not found');
		}

		$vcalendar = (new MimeDir())->parse($existing['calendardata']);
		if ($this->veventOf(document: $vcalendar) === null) {
			throw new Exception('Calendar object is not a VEVENT');
		}

		return $vcalendar;
	}//end readVevent()

	/**
	 * Parse a VEVENT iCalendar string into a JSON-friendly array.
	 *
	 * @param StoredEvent $stored The calendar ID, calendar object URI and raw iCalendar string.
	 *
	 * @return array|null Event array or null if not a VEVENT
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function veventToArray(StoredEvent $stored): ?array {
		$vevent = $this->veventOf(document: (new MimeDir())->parse($stored->calendarData));
		if ($vevent === null) {
			return null;
		}

		return $this->veventCodec->eventArrayAt(vevent: $vevent, address: new CalendarObjectAddress(calendarId: $stored->calendarId, uri: $stored->uri));
	}//end veventToArray()

	/**
	 * The first VEVENT of a parsed iCalendar document, or null when it has none.
	 *
	 * @param Document $document The parsed document.
	 *
	 * @return mixed The VEVENT component.
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function veventOf(Document $document): mixed {
		$events = $document->select('VEVENT');
		if ($events === []) {
			return null;
		}

		return current($events);
	}//end veventOf()

	/**
	 * The event array of a VEVENT just written to a calendar object.
	 *
	 * @param CalendarObjectRef $event        The calendar and object URI it was written to
	 * @param string            $calendarData The iCalendar data written
	 *
	 * @return array|null The event, or null when the data holds no VEVENT
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function eventAt(CalendarObjectRef $event, string $calendarData): ?array {
		return $this->veventToArray(stored: new StoredEvent(calendarId: (string)$event->calendarId, uri: $event->uri, calendarData: $calendarData));
	}//end eventAt()
}//end class
