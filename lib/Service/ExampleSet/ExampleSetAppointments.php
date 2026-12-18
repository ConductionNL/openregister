<?php

/**
 * OpenRegister Example Set Appointments
 *
 * The appointments an example set puts on its objects: a fragment's
 * `appointments` part names the object, the account whose calendar holds the
 * appointment, its summary, start, end, place and the people invited. The
 * event is written to that calendar and linked to the object as a linked
 * appointment is; remove deletes the event and the link.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-appointments-on-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use DateTime;
use DateTimeZone;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectLinkSeedsInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\TaskSeedInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\TrustedObjectReadInterface;
use OCP\IUserManager;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Checks, writes, proves and deletes the appointments of an example set.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-appointments-on-its-objects
 */
class ExampleSetAppointments extends ExampleSetEngineRows {
	/**
	 * The appointment fields a fragment may set.
	 */
	public const FIELDS = ['object', 'owner', 'calendar', 'summary', 'start', 'end', 'location', 'description', 'attendees', 'public'];

	/**
	 * The fields of an appointment's `public` block: what the person the object is about reads (calendar-link-public-words).
	 */
	public const PUBLIC_FIELDS = ['summary', 'location'];

	/**
	 * The fields an appointment needs, with what each holds.
	 */
	private const REQUIRED = [
		'object'  => 'the object it is on',
		'owner'   => 'the account whose calendar holds it',
		'summary' => 'a summary',
		'start'   => 'a start',
	];

	/**
	 * The DAV app's CalDAV backend, by name: the DAV app is not part of OCP.
	 */
	private const CALDAV = 'OCA\\DAV\\CalDAV\\CalDavBackend';

	/**
	 * The participation states an invitee may have, by the word a fragment uses.
	 */
	public const STATES = ['invited' => 'NEEDS-ACTION', 'accepted' => 'ACCEPTED', 'declined' => 'DECLINED', 'tentative' => 'TENTATIVE'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out the CalDAV backend, the link mapper and the object finder on first use.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The fragment and record part appointments live in.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-appointments-on-its-objects
	 */
	#[\Override]
	public function part(): string {
		return 'appointments';
	}//end part()

	/**
	 * The word for one appointment, in messages.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-appointments-on-its-objects
	 */
	#[\Override]
	public function noun(): string {
		return 'appointment';
	}//end noun()

	/**
	 * Why a filled appointment cannot be written, or ''.
	 *
	 * @param array<string, mixed> $data  The filled appointment fields.
	 * @param array<int, string>   $users The account ids the set creates or adopts.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-appointments-on-its-objects
	 */
	#[\Override]
	public function refusal(array $data, array $users): string {
		$rules = new ExampleSetFieldRules();
		return $rules->firstRefusal(
			checks: [
				fn (): string => $rules->unknownRefusal(data: $data, shape: new ExampleSetRowShape(row: 'an appointment', fields: self::FIELDS)),
				fn (): string => $rules->missingRefusal(data: $data, shape: new ExampleSetRowShape(row: 'an appointment', required: self::REQUIRED)),
				fn (): string => $this->ownerRefusal(owner: (string) $data['owner'], users: $users),
				fn (): string => $rules->datesRefusal(data: $data, fields: ['start', 'end']),
				fn (): string => $this->attendeesRefusal(attendees: ($data['attendees'] ?? [])),
				fn (): string => $this->publicRefusal(public: ($data['public'] ?? null)),
			]
		);
	}//end refusal()

	/**
	 * Write the event to the owner's calendar and link it to the object.
	 *
	 * @param ExampleSetRow $row The row: its app, its key in the fragment and its filled fields.
	 *
	 * @return array{error: string, entry: array{object: string, calendar: int, uri: string, uid: string}|null} The entry, or why not.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-appointments-on-its-objects
	 */
	#[\Override]
	public function write(ExampleSetRow $row): array {
		$objectUuid = (string) $row->data['object'];
		$target     = $this->target(uuid: $objectUuid);
		if ($target === null) {
			return ['error' => 'no object or task "'.$objectUuid.'" to put the appointment on', 'entry' => null];
		}

		try {
			$event = $this->placeAppointment(row: $row, target: ['object' => $objectUuid, ...$target]);
		} catch (Throwable $e) {
			return ['error' => $e->getMessage(), 'entry' => null];
		}

		return ['error' => '', 'entry' => ['object' => $objectUuid, 'calendar' => $event['calendar'], 'uri' => $event['uri'], 'uid' => $event['uid']]];
	}//end write()

	/**
	 * Create the calendar event and link it, described, to its object or task.
	 *
	 * @param ExampleSetRow        $row    The row: its data and the app writing it.
	 * @param array<string, mixed> $target The object uuid and where the link goes.
	 *
	 * @return array<string, mixed> The created event.
	 */
	private function placeAppointment(ExampleSetRow $row, array $target): array {
		$event = $this->createEvent(data: $row->data);
		$link  = $this->link(target: $target, event: $event);
		$link  = $this->describe(link: $link, data: $row->data);
		$this->insertLink(link: $link, app: $row->app);

		return $event;
	}//end placeAppointment()

	/**
	 * Write the event to the owner's calendar, made when the account has none with that uri yet.
	 *
	 * @param array<string, mixed> $data The filled appointment fields.
	 *
	 * @return array{calendarUri: string, calendar: int, uid: string, uri: string} Where the event is.
	 */
	private function createEvent(array $data): array {
		$calendarUri = (string) ($data['calendar'] ?? 'personal');
		$calendarId  = $this->calendarId(owner: (string) $data['owner'], uri: $calendarUri);
		$uid         = strtoupper(bin2hex(random_bytes(16)));
		$uri         = $uid.'.ics';
		$this->caldav()->createCalendarObject($calendarId, $uri, $this->ics(uid: $uid, data: $data));

		return ['calendarUri' => $calendarUri, 'calendar' => $calendarId, 'uid' => $uid, 'uri' => $uri];
	}//end createEvent()

	/**
	 * The link from the event to the object (or task) it is on, not yet stored.
	 *
	 * @param array{object: string, register: int, schema: int}                   $target The object or task and its register and schema.
	 * @param array{calendarUri: string, calendar: int, uid: string, uri: string} $event  Where the event is.
	 *
	 * @return array<string, mixed> The link's fields.
	 */
	private function link(array $target, array $event): array {
		return [
			'objectUuid' => $target['object'],
			'registerId' => $target['register'],
			'schemaId' => $target['schema'],
			'calendarUri' => $event['calendarUri'],
			'calendarId' => $event['calendar'],
			'eventUid' => $event['uid'],
			'eventUri' => $event['uri'],
		];
	}//end link()

	/**
	 * Put the summary, the start and end and the location of the appointment on its link.
	 *
	 * @param array<string, mixed> $link The link's fields.
	 * @param array<string, mixed> $data The filled appointment fields.
	 *
	 * @return array<string, mixed> The link's fields, described.
	 */
	private function describe(array $link, array $data): array {
		$link['summary'] = (string) $data['summary'];
		$link = [...$link, ...$this->whenAndWhere(data: $data)];
		// Only an appointment with a `public` block is shown to the person the
		// object is about, in its own words; without one the link stays internal.
		$public = ($data['public'] ?? null);
		if (is_array($public) === true) {
			$link['publicSummary']  = $this->textOrNull(value: ($public['summary'] ?? null));
			$link['publicLocation'] = $this->textOrNull(value: ($public['location'] ?? null));
		}

		return $link;
	}//end describe()

	/**
	 * Store the link, recorded as made now by the app that ships the fragment.
	 *
	 * @param array<string, mixed> $link The link's fields.
	 * @param string               $app  The app that ships the fragment, recorded as the linker.
	 *
	 * @return void
	 */
	private function insertLink(array $link, string $app): void {
		$link['linkedBy'] = $app;
		$link['linkedAt'] = new DateTime();
		$this->container->get(ObjectLinkSeedsInterface::class)->seed(kind: 'calendar', fields: $link);
	}//end insertLink()

	/**
	 * The start, end and location of the link; the link table holds wall time without a zone and is read back as UTC.
	 *
	 * @param array<string, mixed> $data The filled appointment fields.
	 *
	 * @return array{dtstart: DateTime, dtend: DateTime|null, location: string|null}
	 */
	private function whenAndWhere(array $data): array {
		return [
			'dtstart' => (new DateTime((string) $data['start']))->setTimezone(new DateTimeZone('UTC')),
			'dtend' => $this->dateOrNull(value: ($data['end'] ?? null))?->setTimezone(new DateTimeZone('UTC')),
			'location' => $this->textOrNull(value: ($data['location'] ?? null)),
		];
	}//end whenAndWhere()

	/**
	 * The register and schema an appointment's link names: those of the object, or, for a task (which is no object),
	 * those of the record the task is on; null when the uuid names neither.
	 *
	 * @param string $uuid The object or task uuid.
	 *
	 * @return array{register: int, schema: int}|null
	 */
	private function target(string $uuid): ?array {
		$object = $this->container->get(TrustedObjectReadInterface::class)->findUnscoped(uuid: $uuid);
		if ($object !== null) {
			return ['register' => (int) $object->getRegister(), 'schema' => (int) $object->getSchema()];
		}

		$task = $this->container->get(TaskSeedInterface::class)->find(uuid: $uuid);
		if ($task === null) {
			return null;
		}

		return ['register' => (int) $task->getRegisterId(), 'schema' => (int) $task->getSchemaId()];
	}//end target()

	/**
	 * Whether a written appointment is no longer there.
	 *
	 * @param array<string, mixed> $entry A record entry from write().
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-appointments-on-its-objects
	 */
	#[\Override]
	public function lost(array $entry): bool {
		try {
			return $this->caldav()->getCalendarObject((int) $entry['calendar'], (string) $entry['uri']) === null;
		} catch (Throwable) {
			return true;
		}
	}//end lost()

	/**
	 * Delete the event and its link.
	 *
	 * @param array<string, mixed> $entry A record entry from write().
	 *
	 * @return string `removed` (also when it was already gone) or `failed`.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-appointments-on-its-objects
	 */
	#[\Override]
	public function revert(array $entry): string {
		try {
			$this->container->get(ObjectLinkSeedsInterface::class)->unseed(kind: 'calendar', linkId: (string) $entry['object'].'/'.(string) $entry['uid']);
			if ($this->lost(entry: $entry) === false) {
				$this->caldav()->deleteCalendarObject((int) $entry['calendar'], (string) $entry['uri']);
			}
		} catch (Throwable) {
			return 'failed';
		}

		return 'removed';
	}//end revert()

	/**
	 * The id of the owner's calendar with this uri, written when the account has none yet.
	 *
	 * @param string $owner The account.
	 * @param string $uri   The calendar uri.
	 *
	 * @return int
	 */
	private function calendarId(string $owner, string $uri): int {
		$principal = 'principals/users/'.$owner;
		foreach ($this->caldav()->getCalendarsForUser($principal) as $calendar) {
			if (($calendar['uri'] ?? null) === $uri) {
				return (int) $calendar['id'];
			}
		}

		return (int) $this->caldav()->createCalendar($principal, $uri, ['{DAV:}displayname' => ucfirst($uri)]);
	}//end calendarId()

	/**
	 * The event as iCalendar text, its invitees with their participation.
	 *
	 * @param string               $uid  The event's uid.
	 * @param array<string, mixed> $data The filled appointment fields.
	 *
	 * @return string
	 */
	private function ics(string $uid, array $data): string {
		$lines = [
			...$this->headerLines(uid: $uid, data: $data),
			...$this->optionalLines(data: $data),
			...$this->organizerLines(owner: (string) $data['owner']),
			...$this->attendeeLines(attendees: (array) ($data['attendees'] ?? [])),
			'END:VEVENT',
			'END:VCALENDAR',
		];

		return implode("\r\n", $lines)."\r\n";
	}//end ics()

	/**
	 * The opening lines of the calendar and the event, up to its start.
	 *
	 * @param string               $uid  The event's uid.
	 * @param array<string, mixed> $data The filled appointment fields.
	 *
	 * @return array<int, string>
	 */
	private function headerLines(string $uid, array $data): array {
		return [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//OpenRegister//Example set//EN',
			'BEGIN:VEVENT',
			'UID:'.$uid,
			'DTSTAMP:'.gmdate('Ymd\THis\Z'),
			'SUMMARY:'.$this->escape(text: (string) $data['summary']),
			'DTSTART:'.(new DateTime((string) $data['start']))->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z'),
		];
	}//end headerLines()

	/**
	 * The end, location and description lines of the event, for the fields that are filled.
	 *
	 * @param array<string, mixed> $data The filled appointment fields.
	 *
	 * @return array<int, string>
	 */
	private function optionalLines(array $data): array {
		$lines = [];
		$end   = $this->dateOrNull(value: ($data['end'] ?? null));
		if ($end !== null) {
			$lines[] = 'DTEND:'.$end->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
		}

		foreach (['location' => 'LOCATION', 'description' => 'DESCRIPTION'] as $field => $property) {
			if ($this->textOrNull(value: ($data[$field] ?? null)) !== null) {
				$lines[] = $property.':'.$this->escape(text: (string) $data[$field]);
			}
		}

		return $lines;
	}//end optionalLines()

	/**
	 * The organizer line of the event: the owner, when the account has an e-mail address.
	 *
	 * @param string $owner The owner's account.
	 *
	 * @return array<int, string>
	 */
	private function organizerLines(string $owner): array {
		$account = $this->container->get(IUserManager::class)->get($owner);
		$email   = (string) $account?->getEMailAddress();
		if ($email === '') {
			return [];
		}

		return ['ORGANIZER;CN="'.$this->escape(text: (string) $account?->getDisplayName()).'":mailto:'.$email];
	}//end organizerLines()

	/**
	 * One line per invitee, with their participation.
	 *
	 * @param array<int, mixed> $attendees The declared invitees.
	 *
	 * @return array<int, string>
	 */
	private function attendeeLines(array $attendees): array {
		$lines = [];
		foreach ($attendees as $attendee) {
			$attendee = (array) $attendee;
			$state    = self::STATES[(string) ($attendee['status'] ?? 'invited')];
			$name     = $this->escape(text: (string) ($attendee['name'] ?? $attendee['email']));
			$lines[]  = 'ATTENDEE;CN="'.$name.'";ROLE=REQ-PARTICIPANT;PARTSTAT='.$state.':mailto:'.(string) $attendee['email'];
		}

		return $lines;
	}//end attendeeLines()


	/**
	 * An owner who is no account the set creates or adopts.
	 *
	 * @param string             $owner The owner.
	 * @param array<int, string> $users The accounts the set creates or adopts.
	 *
	 * @return string
	 */
	private function ownerRefusal(string $owner, array $users): string {
		if (in_array($owner, $users, true) === false) {
			return 'owner "'.$owner.'" is not an account the set creates or adopts';
		}

		return '';
	}//end ownerRefusal()

	/**
	 * An invitee without an address, or with a participation the set does not know.
	 *
	 * @param mixed $attendees The declared invitees.
	 *
	 * @return string
	 */
	private function attendeesRefusal(mixed $attendees): string {
		foreach ((array) $attendees as $attendee) {
			$attendee = (array) $attendee;
			if (filter_var(($attendee['email'] ?? ''), FILTER_VALIDATE_EMAIL) === false) {
				return 'an invitee needs an e-mail address (email)';
			}

			if (isset(self::STATES[(string) ($attendee['status'] ?? 'invited')]) === false) {
				return 'an invitee\'s status is one of '.implode(', ', array_keys(self::STATES));
			}
		}

		return '';
	}//end attendeesRefusal()

	/**
	 * A date from a filled field, or null when the field is empty.
	 *
	 * @param mixed $value The field.
	 *
	 * @return DateTime|null
	 */
	private function dateOrNull(mixed $value): ?DateTime {
		if ($value === null || $value === '') {
			return null;
		}

		return new DateTime((string) $value);
	}//end dateOrNull()

	/**
	 * Why an appointment's `public` block cannot be used, or '' when it is absent or sound.
	 *
	 * @param mixed $public The block: a non-empty `summary` and an optional `location`, both text.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/calendar-link-public-words/specs/calendar-link-public-words/spec.md#requirement-an-example-set-appointment-may-be-public
	 */
	private function publicRefusal(mixed $public): string {
		if ($public === null) {
			return '';
		}

		if (is_array($public) === false || array_is_list($public) === true) {
			return 'an appointment\'s "public" is an object with a "summary" and an optional "location"';
		}

		$unknown = array_diff(array_keys($public), self::PUBLIC_FIELDS);
		if ($unknown !== []) {
			return 'an appointment\'s "public" has an unknown field "'.(string) reset($unknown).'"';
		}

		if ($this->textOrNull(value: ($public['summary'] ?? null)) === null) {
			return 'an appointment\'s "public" needs a "summary"';
		}

		if (isset($public['location']) === true && is_string($public['location']) === false) {
			return 'an appointment\'s "public" "location" is text';
		}

		return '';
	}//end publicRefusal()

	/**
	 * A non-empty text, or null.
	 *
	 * @param mixed $value The field.
	 *
	 * @return string|null
	 */
	private function textOrNull(mixed $value): ?string {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return $value;
	}//end textOrNull()

	/**
	 * Text escaped for an iCalendar property value.
	 *
	 * @param string $text The text.
	 *
	 * @return string
	 */
	private function escape(string $text): string {
		return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $text);
	}//end escape()

	/**
	 * The CalDAV backend (`OCA\DAV\CalDAV\CalDavBackend`).
	 *
	 * @return mixed
	 */
	private function caldav(): mixed {
		return $this->container->get(self::CALDAV);
	}//end caldav()
}//end class
