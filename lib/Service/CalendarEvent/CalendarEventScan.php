<?php

/**
 * CalendarEventScan
 *
 * Finds the parseable VEVENTs in a CalDAV calendar that mention a needle.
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
 * @spec openspec/specs/calendar-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\CalendarEvent;

use Exception;
use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Service\CalendarScanRun;
use OCA\OpenRegister\Service\StoredEvent;
use Psr\Log\LoggerInterface;

/**
 * Scans a calendar's objects for VEVENTs that mention a needle, skipping and
 * logging the ones that do not parse.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\CalendarEvent
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */
final class CalendarEventScan {

	/**
	 * Constructor.
	 *
	 * @param CalDavBackend   $calDavBackend CalDAV backend.
	 * @param CalendarVevents $vevents       Turns a stored object into an event array.
	 * @param LoggerInterface $logger        Logger for events that cannot be parsed.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CalDavBackend $calDavBackend,
		private readonly CalendarVevents $vevents,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Every parseable VEVENT in a calendar whose data mentions the needle.
	 *
	 * @param mixed  $calendarId The CalDAV calendar id.
	 * @param string $needle     Text the calendar object data must contain.
	 *
	 * @return array<int, array<string, mixed>> The parsed events.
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
	 * Parse one calendar object of a scan, or null when it does not match or fails to parse.
	 *
	 * @param CalendarScanRun $scan The scan.
	 * @param string          $uri  The calendar object URI.
	 *
	 * @return array|null The event.
	 */
	private function parseStoredEvent(CalendarScanRun $scan, string $uri): ?array {
		$calendarData = ($this->calDavBackend->getCalendarObject($scan->calendarId, $uri)['calendardata'] ?? null);
		if (empty($calendarData) === true || $this->mentionsAll(data: $calendarData, needles: [$scan->needle, 'VEVENT']) === false) {
			return null;
		}

		try {
			return $this->vevents->toArray(stored: new StoredEvent(calendarId: (string)$scan->calendarId, uri: $uri, calendarData: $calendarData));
		} catch (Exception $e) {
			$this->logParseFailure(e: $e, uri: $uri);
			return null;
		}
	}//end parseStoredEvent()


	/**
	 * Whether the data contains every needle.
	 *
	 * @param string        $data    The calendar data.
	 * @param array<string> $needles The needles.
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
}//end class
