<?php

/**
 * IcsQuotedText
 *
 * Finds and splits on a character outside the double-quoted runs of an iCalendar content line.
 *
 * @category Calendar
 * @package  OCA\OpenRegister\Calendar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Calendar;

/**
 * Quote-aware offsets and splits for iCalendar property heads.
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */
final class IcsQuotedText {
	/**
	 * The offset of the first occurrence of a character outside double quotes.
	 *
	 * @param string $text The text.
	 * @param string $char The character.
	 *
	 * @return int|null The offset, or null.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function firstUnquoted(string $text, string $char): ?int {
		$quoted = false;
		$length = strlen($text);
		for ($i = 0; $i < $length; $i++) {
			$quoted = ($quoted !== ($text[$i] === '"'));
			if ($quoted === false && $this->isSoughtChar(found: $text[$i], char: $char) === true) {
				return $i;
			}
		}

		return null;
	}//end firstUnquoted()

	/**
	 * Split text on a character outside double quotes.
	 *
	 * @param string $text The text.
	 * @param string $char The separator.
	 *
	 * @return array<int, string> The parts.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function splitUnquoted(string $text, string $char): array {
		$parts  = [];
		$offset = $this->firstUnquoted(text: $text, char: $char);
		while ($offset !== null) {
			$parts[] = substr($text, 0, $offset);
			$text    = substr($text, ($offset + 1));
			$offset  = $this->firstUnquoted(text: $text, char: $char);
		}

		$parts[] = $text;

		return $parts;
	}//end splitUnquoted()

	/**
	 * Whether a character is the one looked for; a double quote never is, it opens or closes a quoted run.
	 *
	 * @param string $found The character at the offset.
	 * @param string $char  The character looked for.
	 *
	 * @return bool True when the character is a match.
	 */
	private function isSoughtChar(string $found, string $char): bool {
		return $found === $char && $found !== '"';
	}//end isSoughtChar()
}//end class
