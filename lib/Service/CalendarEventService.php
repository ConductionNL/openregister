<?php

/**
 * CalendarEventService
 *
 * Service that wraps CalDAV VEVENT operations for linking calendar events to OpenRegister objects.
 * Events are stored as standard VEVENT items in the user's Nextcloud calendar with
 * X-OPENREGISTER-* properties for linking and an RFC 9253 LINK property.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-webhookeventlistener-must-extract-structured-payloads-from-all-event-types
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Exception;
use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Kernel\Contracts\Core\UserCalendarEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectCalendarLinkInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarEventsInterface;
use OCA\OpenRegister\Service\CalendarEvent\CalendarEventDeepLinks;
use OCA\OpenRegister\Service\CalendarEvent\CalendarEventScan;
use OCA\OpenRegister\Service\CalendarEvent\UserCalendarSelector;
use OCA\OpenRegister\Service\CalendarEvent\VeventCodec;
use OCA\OpenRegister\Service\CalendarEvent\VeventDraft;
use OCA\OpenRegister\Service\CalendarEvent\CalendarObjectAddress;

/**
 * CalendarEventService wraps CalDAV VEVENT operations for OpenRegister objects.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */
class CalendarEventService implements ObjectCalendarEventsInterface, ObjectCalendarLinkInterface, UserCalendarEventsInterface {

	/**
	 * CalDAV backend.
	 *
	 * @var CalDavBackend
	 */
	private readonly CalDavBackend $calDavBackend;

	/**
	 * User session and logger.
	 *
	 * @var LinkSessionRuntime
	 */
	private readonly LinkSessionRuntime $runtime;

	/**
	 * Builds the Calendar app link to an event.
	 *
	 * @var CalendarEventDeepLinks
	 */
	private readonly CalendarEventDeepLinks $deepLinks;

	/**
	 * Reads the VEVENTs stored in a calendar.
	 *
	 * @var CalendarEventScan
	 */
	private readonly CalendarEventScan $scan;

	/**
	 * Chooses and pins the calendar events are written to.
	 *
	 * @var UserCalendarSelector
	 */
	private readonly UserCalendarSelector $calendarSelector;

	/**
	 * Serialises new VEVENTs.
	 *
	 * @var VeventCodec
	 */
	private readonly VeventCodec $veventCodec;

	/**
	 * Constructor.
	 *
	 * @param CalDavBackend          $calDavBackend CalDAV backend
	 * @param LinkSessionRuntime     $runtime       User session and logger
	 * @param UserCalendarSelector   $calendars     Chooses and pins the calendar events are written to
	 * @param CalendarEventDeepLinks $deepLinks     Builds the Calendar app link to an event
	 *
	 * @return void
	 */
	public function __construct(
		CalDavBackend $calDavBackend,
		LinkSessionRuntime $runtime,
		UserCalendarSelector $calendars,
		CalendarEventDeepLinks $deepLinks,
	) {
		$this->calDavBackend = $calDavBackend;
		$this->runtime = $runtime;
		$this->deepLinks = $deepLinks;
		$this->scan = new CalendarEventScan(calDavBackend: $calDavBackend, logger: $runtime->logger);
		$this->calendarSelector = $calendars;
		$this->veventCodec = new VeventCodec();
	}//end __construct()

	/**
	 * Get all calendar events linked to a specific OpenRegister object.
	 *
	 * @param string $objectUuid The UUID of the OpenRegister object
	 *
	 * @return array Array of event arrays in JSON-friendly format
	 *
	 * @throws Exception If no user is logged in or no calendar found
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	#[\Override]
	public function getEventsForObject(string $objectUuid): array {
		$calendar = $this->findUserCalendar();

		$events = [];
		foreach ($this->scan->parsedEventsIn(calendarId: $calendar['id'], needle: $objectUuid) as $event) {
			if ($event['objectUuid'] !== $objectUuid) {
				continue;
			}

			$linked = $this->withDeepLink(event: $event, calendarUri: ($calendar['uri'] ?? null));
			if ($linked !== null) {
				$events[] = $linked;
			}
		}

		return $events;
	}//end getEventsForObject()

	/**
	 * Add the Calendar-app deep link to an event, when one resolves.
	 *
	 * A failure here drops the event with the same warning a parse failure
	 * gives, as it always has.
	 *
	 * @param array       $event       The parsed event.
	 * @param string|null $calendarUri The CalDAV calendar URI owning the event.
	 *
	 * @return array|null The event, or null when building the link failed.
	 */
	private function withDeepLink(array $event, ?string $calendarUri): ?array {
		try {
			$deepLink = $this->deepLinks->buildEventDeepLink(calendarUri: $calendarUri, objectUri: $event['id']);
		} catch (Exception $e) {
			$this->scan->logParseFailure(e: $e, uri: $event['id']);
			return null;
		}

		if ($deepLink !== null) {
			$event['url'] = $deepLink;
		}

		return $event;
	}//end withDeepLink()

	/**
	 * Get all VEVENTs across the acting user's VEVENT-supporting calendars.
	 *
	 * Read-only directory listing that mirrors {@see \OCA\OpenRegister\Service\TaskService::listUserTasks()}
	 * for events: it enumerates every calendar the user owns (not just the pinned
	 * one), skips non-VEVENT objects, and returns the parsed event arrays sorted by
	 * start date (soonest first, undated last). Backs the `calendar-event-source`
	 * ObjectSourceProvider.
	 *
	 * @param int $limit Maximum number of events to return.
	 * @param int $offset Number of events to skip.
	 *
	 * @return array{results: array<int, array<string, mixed>>, total: int} Events with total count.
	 *
	 * @throws Exception If no user is logged in.
	 *
	 * @spec openspec/changes/virtual-schema-semantic-providers/tasks.md#task-5.1
	 */
	#[\Override]
	public function getAllUserEvents(int $limit = 200, int $offset = 0): array {
		$principal = 'principals/users/' . $this->currentUserId();

		$allEvents = [];
		foreach ($this->calDavBackend->getCalendarsForUser($principal) as $calendar) {
			if ($this->calendarSelector->calendarSupportsVevent(calendar: $calendar) === true) {
				$allEvents = array_merge($allEvents, $this->scan->parsedEventsIn(calendarId: $calendar['id'], needle: 'VEVENT'));
			}
		}

		$allEvents = $this->sortedByStart(events: $allEvents);

		return [
			'results' => array_slice($allEvents, $offset, $limit),
			'total' => count($allEvents),
		];
	}//end getAllUserEvents()

	/**
	 * Events sorted by start date, soonest first and undated last.
	 *
	 * @param list<array<string, mixed>> $events The events.
	 *
	 * @return list<array<string, mixed>> The sorted events.
	 */
	private function sortedByStart(array $events): array {
		usort(
			array: $events,
			callback: fn ($a, $b) => strcmp(($a['dtstart'] ?? '9999-12-31'), ($b['dtstart'] ?? '9999-12-31'))
		);

		return $events;
	}//end sortedByStart()

	/**
	 * Create a new CalDAV event linked to an OpenRegister object.
	 *
	 * @param int $registerId The register ID
	 * @param int $schemaId The schema ID
	 * @param string $objectUuid The object UUID
	 * @param string $objectTitle The object title for the LINK label
	 * @param array $data Event data: summary, dtstart, dtend, location, description, attendees
	 *
	 * @return array|null The created event in JSON-friendly format
	 *
	 * @throws Exception If no user or calendar found, or if the data carries no
	 *                   usable dtstart
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function createEvent(int $registerId, int $schemaId, string $objectUuid, string $objectTitle, array $data): ?array {
		$link = ['registerId' => $registerId, 'schemaId' => $schemaId, 'objectUuid' => $objectUuid, 'objectTitle' => $objectTitle];
		return $this->createTaggedEvent(link: $link, data: $data);
	}//end createEvent()

	/**
	 * Write a new VEVENT tagged with its object to the user's calendar.
	 *
	 * @param array{registerId:int, schemaId:int, objectUuid:string, objectTitle:string} $link The object it is linked to.
	 * @param array<string,mixed>                                                         $data Event data.
	 *
	 * @return array|null The created event.
	 *
	 * @throws Exception When the data has no usable start, or no user or calendar.
	 */
	private function createTaggedEvent(array $link, array $data): ?array {
		// A VEVENT without DTSTART is not merely incomplete, it is unreachable.
		// Its firstoccurence is NULL so it matches no time-range query and no
		// calendar view can show it, and Sabre's ITip plugin then rejects both
		// DELETE and PUT on it with "An event MUST have a DTSTART property".
		// Nothing removes such a row but a SQL delete.
		//
		// The guard lives here rather than in the controllers because this is
		// the one place a VEVENT is serialised, and both callers reach it:
		// CalendarEventsController and TaskEventsController each validated only
		// the summary. Both turn a thrown Exception into a 400.
		//
		// VTODOs are a separate matter and are not written here: a task carries
		// DUE and no DTSTART, and is correct that way.
		$dtstart = $this->veventCodec->requiredStart(data: $data);
		$calendarId = $this->findUserCalendar()['id'];

		$uid = strtoupper(bin2hex(random_bytes(16)));
		$calendarData = $this->veventCodec->calendarDataOf(draft: new VeventDraft(uid: $uid, dtstart: $dtstart, data: $data, link: $link));
		$uri = $uid . '.ics';

		$this->calDavBackend->createCalendarObject($calendarId, $uri, $calendarData);

		return $this->scan->eventAt(event: new CalendarObjectRef(calendarId: (int)$calendarId, uri: $uri), calendarData: $calendarData);
	}//end createTaggedEvent()

	/**
	 * Link an existing calendar event to an object by adding X-OPENREGISTER-* properties.
	 *
	 * @param CalendarObjectRef $event  The stored event.
	 * @param LinkTarget        $target The object, register and schema.
	 *
	 * @return array|null The updated event.
	 *
	 * @throws Exception When the event does not exist or is not a VEVENT.
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function linkEventTo(CalendarObjectRef $event, LinkTarget $target): ?array {
		$vcalendar = $this->scan->readVevent(calendarId: $event->calendarId, eventUri: $event->uri);
		$vevent = $this->scan->veventOf(document: $vcalendar);
		$vevent->add('X-OPENREGISTER-REGISTER', (string)$target->registerId);
		$vevent->add('X-OPENREGISTER-SCHEMA', (string)$target->schemaId());
		$vevent->add('X-OPENREGISTER-OBJECT', $target->objectUuid);

		$calendarData = $vcalendar->serialize();
		$this->calDavBackend->updateCalendarObject($event->calendarId, $event->uri, $calendarData);

		return $this->scan->eventAt(event: $event, calendarData: $calendarData);
	}//end linkEventTo()

	/**
	 * Refuse an event that is not one of the caller's events on the given object.
	 *
	 * @param string                $objectUuid The object the caller addressed.
	 * @param CalendarObjectAddress $event      The calendar and event the caller named.
	 *
	 * @return void
	 *
	 * @throws Exception With code 404 when it is not.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	#[\Override]
	public function requireEventOf(string $objectUuid, CalendarObjectAddress $event): void {
		if (in_array([$event->calendarId, $event->uri], $this->heldEvents(objectUuid: $objectUuid), true) === false) {
			throw new Exception('Calendar event not found', 404);
		}
	}//end requireEventOf()

	/**
	 * The caller's events on an object, each as its calendar ID (a string) and event URI.
	 *
	 * @param string $objectUuid The object UUID.
	 *
	 * @return list<array{0: string, 1: mixed}> One [calendarId, eventUri] pair per event.
	 */
	private function heldEvents(string $objectUuid): array {
		return array_map(
			static fn (array $event): array => [(string)$event['calendarId'], $event['id']],
			$this->getEventsForObject(objectUuid: $objectUuid)
		);
	}//end heldEvents()

	/**
	 * Unlink an event from an object (remove X-OPENREGISTER-* properties).
	 *
	 * @param string $calendarId The calendar ID
	 * @param string $eventUri The event URI
	 *
	 * @return void
	 *
	 * @throws Exception If the event is not found
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	#[\Override]
	public function unlinkEvent(string $calendarId, string $eventUri): void {
		$calendarIdInt = (int)$calendarId;
		$vcalendar = $this->scan->readVevent(calendarId: $calendarIdInt, eventUri: $eventUri);
		$this->stripOpenRegisterLink(vevent: $this->scan->veventOf(document: $vcalendar));

		$this->calDavBackend->updateCalendarObject($calendarIdInt, $eventUri, $vcalendar->serialize());
	}//end unlinkEvent()

	/**
	 * Remove the X-OPENREGISTER-* properties and every LINK mentioning openregister from a VEVENT.
	 *
	 * @param mixed $vevent The VEVENT component.
	 *
	 * @return void
	 */
	private function stripOpenRegisterLink(mixed $vevent): void {
		unset($vevent->{'X-OPENREGISTER-REGISTER'});
		unset($vevent->{'X-OPENREGISTER-SCHEMA'});
		unset($vevent->{'X-OPENREGISTER-OBJECT'});

		foreach ($vevent->select('LINK') as $link) {
			if (strpos((string)$link, 'openregister') !== false) {
				$vevent->remove($link);
			}
		}
	}//end stripOpenRegisterLink()

	/**
	 * Delete an event from the calendar outright.
	 *
	 * The counterpart to {@see unlinkEvent()}, and genuinely different from it:
	 * unlink strips the OpenRegister properties and leaves the meeting on the
	 * user's calendar, this removes the meeting.
	 *
	 * The distinction had been lost. `CalendarEventsController::destroy()`, the
	 * endpoint behind the leaf's "Delete meeting" row action, called
	 * `unlinkEvent()` and answered `{"success": true}`, so cancelling a hearing
	 * left the hearing on everybody's calendar while the case confirmed the
	 * deletion. The two row actions did the same thing.
	 *
	 * @param string $calendarId The calendar ID
	 * @param string $eventUri The event URI
	 *
	 * @return void
	 *
	 * @throws Exception If the event is not found
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	#[\Override]
	public function deleteEvent(string $calendarId, string $eventUri): void {
		$calendarIdInt = (int)$calendarId;
		$this->refuseSomebodyElsesCalendar(calendarId: $calendarIdInt);

		$existing = $this->calDavBackend->getCalendarObject($calendarIdInt, $eventUri);

		if ($existing === null) {
			throw new Exception('Calendar event not found');
		}

		$this->calDavBackend->deleteCalendarObject($calendarIdInt, $eventUri);
	}//end deleteEvent()

	/**
	 * Refuse a calendar the session user does not own.
	 *
	 * The id comes from a link row any reader of the object can see, so holding
	 * it says nothing about the calendar.
	 *
	 * @param int $calendarId The calendar id.
	 *
	 * @return void
	 *
	 * @throws Exception With code 404 when it is not the caller's.
	 */
	private function refuseSomebodyElsesCalendar(int $calendarId): void {
		$user = $this->runtime->userSession->getUser();
		$calendar = $this->calDavBackend->getCalendarById($calendarId);
		if ($user === null || ($calendar['principaluri'] ?? null) !== 'principals/users/' . $user->getUID()) {
			throw new Exception('Calendar event not found', 404);
		}
	}//end refuseSomebodyElsesCalendar()

	/**
	 * Unlink all events for an object (used during cleanup).
	 *
	 * @param string $objectUuid The object UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function unlinkEventsForObject(string $objectUuid): void {
		$events = $this->getEventsForObject(objectUuid: $objectUuid);

		foreach ($events as $event) {
			try {
				$this->unlinkEvent(calendarId: $event['calendarId'], eventUri: $event['id']);
			} catch (Exception $e) {
				$this->runtime->logger->warning(
					'Failed to unlink event ' . $event['id'] . ' from object ' . $objectUuid . ': ' . $e->getMessage()
				);
			}
		}
	}//end unlinkEventsForObject()

	/**
	 * Find the calendar OpenRegister should target for the current user.
	 *
	 * Resolution order:
	 *   1. The URI pinned in the user's IConfig (`openregister`/`events_calendar_uri`).
	 *      If present AND the underlying calendar still exists AND supports
	 *      VEVENT, that calendar is returned. This guarantees that a write
	 *      via {@see createEvent()} and a subsequent read via
	 *      {@see getEventsForObject()} always touch the same calendar even
	 *      when `CalDavBackend::getCalendarsForUser()` returns rows in a
	 *      different order across calls.
	 *   2. Fallback to the first VEVENT-supporting calendar in the list and
	 *      persist its URI as the pin for future calls. A user's `personal`
	 *      calendar is preferred when present so the pin lands on a sensible
	 *      default rather than on whichever VEVENT calendar happens to be
	 *      first (e.g. `contact_birthdays`).
	 *
	 * The pin is stored under `openregister`/`events_calendar_uri` and can
	 * be reset by clearing that user-value if a user wants OR to retarget
	 * (e.g. via `occ user:setting … --delete`).
	 *
	 * @return array Calendar data with 'id' and 'uri' keys
	 *
	 * @throws Exception If no user or calendar found
	 */
	private function findUserCalendar(): array {
		$userId = $this->currentUserId();
		$calendars = $this->calDavBackend->getCalendarsForUser('principals/users/' . $userId);

		return $this->calendarSelector->select(userId: $userId, calendars: $calendars);
	}//end findUserCalendar()

	/**
	 * The UID of the session user.
	 *
	 * @return string The user id.
	 *
	 * @throws Exception If no user is logged in.
	 */
	private function currentUserId(): string {
		$user = $this->runtime->userSession->getUser();
		if ($user === null) {
			throw new Exception('No user logged in');
		}

		return $user->getUID();
	}//end currentUserId()
}//end class
