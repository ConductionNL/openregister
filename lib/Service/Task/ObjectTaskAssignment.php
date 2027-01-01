<?php

/**
 * Who a standalone object task is for, and who put it there.
 *
 * Written into the VTODO as `X-OPENREGISTER-ASSIGNEE` (the uid, always) and,
 * when the assignee is not the caller, as an ORGANIZER (the caller) and an
 * ATTENDEE (the assignee) so the Tasks app and other CalDAV clients show it.
 * A party without a mail address gets no ORGANIZER / ATTENDEE line: a
 * calendar user address is a mailto: URI, and an empty one is worse than none.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

/**
 * The assignee and the organizer of a standalone object task.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class ObjectTaskAssignment {

	/**
	 * Constructor.
	 *
	 * @param TaskParty $assignee  Who owes the work.
	 * @param TaskParty $organizer Who created the task (the caller).
	 */
	public function __construct(
		public readonly TaskParty $assignee,
		public readonly TaskParty $organizer,
	) {

	}//end __construct()

	/**
	 * The iCalendar lines this assignment adds to a new VTODO.
	 *
	 * @return list<string> The lines.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function lines(): array {
		$lines = ['X-OPENREGISTER-ASSIGNEE:' . self::text(value: $this->assignee->uid)];
		if ($this->assignee->uid === $this->organizer->uid) {
			return $lines;
		}

		if ($this->organizer->mail !== '' && $this->assignee->mail !== '') {
			$lines[] = 'ORGANIZER;CN=' . self::param(value: $this->organizer->name) . ':mailto:' . self::text(value: $this->organizer->mail);
			$lines[] = 'ATTENDEE;CN=' . self::param(value: $this->assignee->name)
				. ';PARTSTAT=NEEDS-ACTION:mailto:' . self::text(value: $this->assignee->mail);
		}

		return $lines;
	}//end lines()

	/**
	 * A quoted iCalendar parameter value; a double quote cannot occur inside one (RFC 5545 3.2).
	 *
	 * @param string $value The value.
	 *
	 * @return string The quoted value.
	 */
	private static function param(string $value): string {
		return '"' . str_replace(['"', "\r", "\n"], ["'", ' ', ' '], $value) . '"';
	}//end param()

	/**
	 * A value without line breaks, so it cannot start a property of its own.
	 *
	 * @param string $value The value.
	 *
	 * @return string The value on one line.
	 */
	private static function text(string $value): string {
		return str_replace(["\r", "\n"], '', $value);
	}//end text()
}//end class
