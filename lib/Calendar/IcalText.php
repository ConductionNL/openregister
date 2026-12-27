<?php

/**
 * OpenRegister iCalendar text helpers
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Calendar
 * @package  OCA\OpenRegister\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Calendar;

/**
 * Splitting and unescaping of iCalendar text: quote-aware separators and RFC 5545 TEXT escaping.
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */
class IcalText {

	/**
	 * The offset of the first occurrence of a character outside double quotes.
	 *
	 * @param string $text The text.
	 * @param string $char The character.
	 *
	 * @return int|null The offset, or null.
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

	/**
	 * Split text on a character outside double quotes.
	 *
	 * @param string $text The text.
	 * @param string $char The separator.
	 *
	 * @return array<int, string> The parts.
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
	 * Split a TEXT list on commas that are not escaped.
	 *
	 * @param string $text The list.
	 *
	 * @return array<int, string> The still-escaped items.
	 */
	public function splitUnescaped(string $text): array {
		return (array)preg_split('/(?<!\\\\),/', $text);
	}//end splitUnescaped()

	/**
	 * Undo RFC 5545 TEXT escaping.
	 *
	 * @param string $text The escaped text.
	 *
	 * @return string The text.
	 */
	public function unescape(string $text): string {
		// The strtr() call replaces the longest match first and never rescans, so `\\n` stays a backslash and an n.
		return strtr($text, ['\\\\' => '\\', '\\;' => ';', '\\,' => ',', '\\n' => "\n", '\\N' => "\n"]);
	}//end unescape()

}//end class
