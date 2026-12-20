<?php

/**
 * The participants of an object-date VEVENT: where it takes place and who is invited.
 *
 * The LOCATION line comes from the location property the date declares; the
 * ATTENDEE lines come from the invitee list an appointment declares, each
 * carrying the answer recorded on the record (needs-action when there is none).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/calendar-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calendar;

/**
 * Writes the LOCATION and ATTENDEE lines of an object-date event.
 *
 * @spec openspec/specs/calendar-provider/spec.md
 */
final class ObjectDateParticipants {
	/**
	 * Wire the attendee-response store and the text writer.
	 *
	 * @param AppointmentAttendeeService $attendees The attendee-response store.
	 * @param IcalendarWriter            $writer    The iCalendar text writer.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly AppointmentAttendeeService $attendees,
		private readonly IcalendarWriter $writer,
	) {
	}//end __construct()
	/**
	 * The LOCATION line, when the date names a location property and the object fills it with text.
	 *
	 * @param ObjectDateDeclaration $declaration The date declaration.
	 * @param array<string, mixed>  $data        The object data.
	 *
	 * @return array<int, string> The line, or none.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	public function locationLines(ObjectDateDeclaration $declaration, array $data): array {
		if ($declaration->locationProperty === null) {
			return [];
		}

		$location = $this->nonBlank(value: ($data[$declaration->locationProperty] ?? null));
		if ($location === null) {
			return [];
		}

		return ['LOCATION:' . $this->writer->escapeText(value: $location)];
	}//end locationLines()

	/**
	 * One ATTENDEE line per invitee, carrying the answer on the record.
	 *
	 * @param ObjectDateOccurrence $occurrence The occurrence.
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return array<int, string> The lines.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	public function attendeeLines(ObjectDateOccurrence $occurrence, array $data): array {
		$declaration = $occurrence->declaration;
		$invitees = $this->invitees(declaration: $declaration, data: $data);
		if ($invitees === null) {
			return [];
		}

		$answers = $this->attendees->responsesByAttendee(object: $occurrence->object);

		return $this->inviteeLines(invitees: $invitees, answers: $answers);
	}//end attendeeLines()

	/**
	 * One ATTENDEE line per named invitee, with the status they answered (needs-action when they did not).
	 *
	 * @param array<int, mixed>                   $invitees The declared invitees.
	 * @param array<string, array<string, mixed>> $answers  The recorded answers, by attendee name.
	 *
	 * @return array<int, string> The ATTENDEE lines.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	private function inviteeLines(array $invitees, array $answers): array {
		$lines = [];
		foreach ($invitees as $invitee) {
			$name = $this->inviteeName(invitee: $invitee);
			if ($name === null) {
				continue;
			}

			$status  = ($answers[$name]['status'] ?? AppointmentAttendeeService::STATUS_NEEDS_ACTION);
			$lines[] = 'ATTENDEE;PARTSTAT=' . $status . ':' . $this->attendeeAddress(name: $name);
		}

		return $lines;
	}//end inviteeLines()

	/**
	 * The stored invitee list of an appointment that declares one.
	 *
	 * @param ObjectDateDeclaration $declaration The declaration.
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return array<mixed>|null The invitees, or null when the event carries no attendees.
	 */
	private function invitees(ObjectDateDeclaration $declaration, array $data): ?array {
		if ($declaration->kind !== ObjectDateDeclaration::KIND_APPOINTMENT
			|| $declaration->attendeesProperty === null
		) {
			return null;
		}

		$invitees = ($data[$declaration->attendeesProperty] ?? null);
		if (is_array($invitees) === false) {
			return null;
		}

		return $invitees;
	}//end invitees()

	/**
	 * The identifier of one invitee, whatever shape the schema stores it in.
	 *
	 * @param mixed $invitee The stored invitee.
	 *
	 * @return string|null The identifier, or null when unreadable.
	 */
	private function inviteeName(mixed $invitee): ?string {
		$name = $this->nonBlank(value: $invitee);
		if ($name !== null) {
			return $name;
		}

		if (is_array($invitee) === false) {
			return null;
		}

		return $this->firstNonBlank(invitee: $invitee);
	}//end inviteeName()

	/**
	 * The first identifying field of an invitee object that is filled in.
	 *
	 * @param array<mixed> $invitee The stored invitee object.
	 *
	 * @return string|null The identifier, or null when none is filled in.
	 */
	private function firstNonBlank(array $invitee): ?string {
		foreach (['email', 'uid', 'id', 'name'] as $key) {
			$value = $this->nonBlank(value: ($invitee[$key] ?? null));
			if ($value !== null) {
				return $value;
			}
		}

		return null;
	}//end firstNonBlank()

	/**
	 * A trimmed non-empty string, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The string, or null.
	 */
	private function nonBlank(mixed $value): ?string {
		if (is_string($value) === true && trim($value) !== '') {
			return trim($value);
		}

		return null;
	}//end nonBlank()

	/**
	 * The CAL-ADDRESS for an invitee identifier.
	 *
	 * @param string $name The identifier.
	 *
	 * @return string The address.
	 */
	private function attendeeAddress(string $name): string {
		if (str_contains($name, '@') === true) {
			return 'mailto:' . $name;
		}

		return 'urn:openregister:attendee:' . rawurlencode($name);
	}//end attendeeAddress()
}//end class
