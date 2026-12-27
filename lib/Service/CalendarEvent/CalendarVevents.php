<?php

/**
 * CalendarVevents
 *
 * Reads, writes and parses the VEVENTs stored in a CalDAV calendar.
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

use DateTime;
use Exception;
use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Service\CalendarObjectRef;
use OCA\OpenRegister\Service\LinkTarget;
use OCA\OpenRegister\Service\StoredEvent;
use Sabre\VObject\Document;
use Sabre\VObject\Reader;

/**
 * The VEVENT side of the calendar integration: reading a stored event, writing
 * a new linked event, and adding or stripping the OpenRegister link on an
 * existing one. Who may touch which calendar is decided by the caller.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\CalendarEvent
 *
 * @SuppressWarnings(PHPMD.StaticAccess)
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */
final class CalendarVevents {

	/**
	 * Reads parsed VEVENTs into event arrays and serialises new ones.
	 *
	 * @var VeventCodec
	 */
	private readonly VeventCodec $veventCodec;

	/**
	 * Constructor.
	 *
	 * @param CalDavBackend $calDavBackend CalDAV backend.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CalDavBackend $calDavBackend,
	) {
		$this->veventCodec = new VeventCodec();
	}//end __construct()

	/**
	 * The DTSTART a new event must carry, refusing data without one.
	 *
	 * @param array $data The event data.
	 *
	 * @return DateTime The start.
	 *
	 * @throws Exception When the data has no usable start.
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function requiredStart(array $data): DateTime {
		return $this->veventCodec->requiredStart(data: $data);
	}//end requiredStart()

	/**
	 * Write a new VEVENT carrying the link to the calendar.
	 *
	 * @param mixed  $calendarId The CalDAV calendar id.
	 * @param DateTime $dtstart    The event's start.
	 * @param array  $link       The register, schema, object and title the event links to.
	 * @param array  $data       The event data.
	 *
	 * @return array|null The created event.
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function create(mixed $calendarId, DateTime $dtstart, array $link, array $data): ?array {
		$uid = strtoupper(bin2hex(random_bytes(16)));
		$calendarData = $this->veventCodec->calendarDataOf(draft: new VeventDraft(uid: $uid, dtstart: $dtstart, data: $data, link: $link));
		$uri = $uid . '.ics';

		$this->calDavBackend->createCalendarObject($calendarId, $uri, $calendarData);

		return $this->toArray(stored: new StoredEvent(calendarId: (string)$calendarId, uri: $uri, calendarData: $calendarData));
	}//end create()

	/**
	 * Add the OpenRegister link properties to an existing VEVENT.
	 *
	 * @param CalendarObjectRef $event  The event to link.
	 * @param LinkTarget        $target The object it links to.
	 *
	 * @return array|null The updated event.
	 *
	 * @throws Exception When the event does not exist or is not a VEVENT.
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function link(CalendarObjectRef $event, LinkTarget $target): ?array {
		$vcalendar = $this->readVevent(calendarId: $event->calendarId, eventUri: $event->uri);
		$vevent = $this->veventOf(document: $vcalendar);
		$vevent->add('X-OPENREGISTER-REGISTER', (string)$target->registerId);
		$vevent->add('X-OPENREGISTER-SCHEMA', (string)$target->schemaId());
		$vevent->add('X-OPENREGISTER-OBJECT', $target->objectUuid);

		$calendarData = $vcalendar->serialize();
		$this->calDavBackend->updateCalendarObject($event->calendarId, $event->uri, $calendarData);

		return $this->toArray(stored: new StoredEvent(calendarId: (string)$event->calendarId, uri: $event->uri, calendarData: $calendarData));
	}//end link()

	/**
	 * Remove the OpenRegister link properties and links from an existing VEVENT.
	 *
	 * @param int    $calendarId The CalDAV calendar id.
	 * @param string $eventUri   The event URI.
	 *
	 * @return void
	 *
	 * @throws Exception When the event does not exist or is not a VEVENT.
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function unlink(int $calendarId, string $eventUri): void {
		$vcalendar = $this->readVevent(calendarId: $calendarId, eventUri: $eventUri);
		$this->stripOpenRegisterLink(vevent: $this->veventOf(document: $vcalendar));

		$this->calDavBackend->updateCalendarObject($calendarId, $eventUri, $vcalendar->serialize());
	}//end unlink()

	/**
	 * The event array of a stored calendar object, or null when it holds no VEVENT.
	 *
	 * @param StoredEvent $stored The stored calendar object.
	 *
	 * @return array|null The event.
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function toArray(StoredEvent $stored): ?array {
		$vevent = $this->veventOf(document: Reader::read($stored->calendarData));
		if ($vevent === null) {
			return null;
		}

		return $this->veventCodec->eventArrayAt(vevent: $vevent, address: new CalendarObjectAddress(calendarId: $stored->calendarId, uri: $stored->uri));
	}//end toArray()

	/**
	 * Read a stored calendar object that must hold a VEVENT.
	 *
	 * @param int    $calendarId The CalDAV calendar id.
	 * @param string $eventUri   The event URI.
	 *
	 * @return Document The parsed calendar.
	 *
	 * @throws Exception When the event does not exist or is not a VEVENT.
	 */
	private function readVevent(int $calendarId, string $eventUri): Document {
		$existing = $this->calDavBackend->getCalendarObject($calendarId, $eventUri);
		if ($existing === null) {
			throw new Exception('Calendar event not found');
		}

		$vcalendar = Reader::read($existing['calendardata']);
		if ($this->veventOf(document: $vcalendar) === null) {
			throw new Exception('Calendar object is not a VEVENT');
		}

		return $vcalendar;
	}//end readVevent()

	/**
	 * Strip the X-OPENREGISTER properties and OpenRegister LINKs from a VEVENT.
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
	 * The first VEVENT of a parsed calendar, or null.
	 *
	 * @param Document $document The parsed calendar.
	 *
	 * @return mixed The VEVENT component, or null.
	 */
	private function veventOf(Document $document): mixed {
		$events = $document->select('VEVENT');
		if ($events === []) {
			return null;
		}

		return current($events);
	}//end veventOf()
}//end class
