<?php

/**
 * OpenRegister example set appointment iCalendar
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
use OCP\IUserManager;
use Psr\Container\ContainerInterface;

/**
 * The iCalendar text of an example-set appointment, and the readers of its
 * optional values (a date, a non-blank text). Split out of ExampleSetAppointments.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-appointments-on-its-objects
 */
final class ExampleSetAppointmentIcs {
	/**
	 * The participation states an invitee may have, by the word a fragment uses.
	 */
	public const STATES = ['invited' => 'NEEDS-ACTION', 'accepted' => 'ACCEPTED', 'declined' => 'DECLINED', 'tentative' => 'TENTATIVE'];

	/**
	 * Hold the container, for the user manager that names the organizer.
	 *
	 * @param ContainerInterface $container The server container.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-appointments-on-its-objects
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The event as iCalendar text, its invitees with their participation.
	 *
	 * @param string               $uid  The event's uid.
	 * @param array<string, mixed> $data The filled appointment fields.
	 *
	 * @return string
	 */
	public function ics(string $uid, array $data): string {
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
	 * A date from a filled field, or null when the field is empty.
	 *
	 * @param mixed $value The field.
	 *
	 * @return DateTime|null
	 */
	public function dateOrNull(mixed $value): ?DateTime {
		if ($value === null || $value === '') {
			return null;
		}

		return new DateTime((string) $value);
	}//end dateOrNull()

	/**
	 * A non-empty text, or null.
	 *
	 * @param mixed $value The field.
	 *
	 * @return string|null
	 */
	public function textOrNull(mixed $value): ?string {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return $value;
	}//end textOrNull()
}//end class
