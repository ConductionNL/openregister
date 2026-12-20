<?php

/**
 * ICalContentLine — one unfolded iCalendar content line as a name, a typed
 * value and its parameters (RFC 5545 §3.1).
 *
 * Split out of {@see VeventSearchShape}, which keeps the component walk and
 * the search-result shape.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * Parses one iCalendar content line; quoted parameter values may hold `:` and `;`.
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */
final class ICalContentLine {

	/**
	 * Properties whose value is escaped TEXT.
	 *
	 * @var array<int, string>
	 */
	private const TEXT_VALUED = ['SUMMARY', 'DESCRIPTION', 'LOCATION', 'COMMENT'];

	/**
	 * One content line as a name, a value and its parameters; null when it has no colon.
	 *
	 * @param string $line The unfolded line.
	 *
	 * @return array{name: string, value: mixed, params: array<string, string>}|null The property.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function property(string $line): ?array {
		$colon = $this->firstUnquoted(text: $line, char: ':');
		if ($colon === null) {
			return null;
		}

		$head  = $this->splitUnquoted(text: substr($line, 0, $colon), char: ';');
		$name  = strtoupper((string)array_shift($head));
		$value = substr($line, ($colon + 1));

		return [
			'name' => $name,
			'value' => $this->typedValue(name: $name, value: $value),
			'params' => $this->parameters(parts: $head),
		];
	}//end property()

	/**
	 * A raw value as the search result carries it: TEXT unescaped, CATEGORIES as a list.
	 *
	 * @param string $name  The property name.
	 * @param string $value The raw value.
	 *
	 * @return mixed The value.
	 */
	private function typedValue(string $name, string $value): mixed {
		if ($name === 'CATEGORIES') {
			return array_map(
				fn (string $category): string => $this->unescape(text: $category),
				$this->splitUnescaped(text: $value)
			);
		}

		if (in_array($name, self::TEXT_VALUED, true) === true) {
			return $this->unescape(text: $value);
		}

		return $value;
	}//end typedValue()

	/**
	 * The `NAME=value` parameters of a property, unquoted.
	 *
	 * @param array<int, string> $parts The parts after the property name.
	 *
	 * @return array<string, string> The parameters.
	 */
	private function parameters(array $parts): array {
		$params = [];
		foreach ($parts as $part) {
			$equals = strpos($part, '=');
			if ($equals === false) {
				continue;
			}

			$params[strtoupper(substr($part, 0, $equals))] = trim(substr($part, ($equals + 1)), '"');
		}

		return $params;
	}//end parameters()

	/**
	 * The offset of the first occurrence of a character outside double quotes.
	 *
	 * @param string $text The text.
	 * @param string $char The character.
	 *
	 * @return int|null The offset, or null.
	 */
	private function firstUnquoted(string $text, string $char): ?int {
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
	private function splitUnquoted(string $text, string $char): array {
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
	private function splitUnescaped(string $text): array {
		return (array)preg_split('/(?<!\\\\),/', $text);
	}//end splitUnescaped()

	/**
	 * Undo RFC 5545 TEXT escaping.
	 *
	 * @param string $text The escaped text.
	 *
	 * @return string The text.
	 */
	private function unescape(string $text): string {
		// The strtr() call replaces the longest match first and never rescans, so `\\n` stays a backslash and an n.
		return strtr($text, ['\\\\' => '\\', '\\;' => ';', '\\,' => ',', '\\n' => "\n", '\\N' => "\n"]);
	}//end unescape()
}//end class
