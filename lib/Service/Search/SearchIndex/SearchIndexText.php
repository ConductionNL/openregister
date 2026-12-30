<?php

/**
 * SearchIndexText: the text the unified search index keeps for one object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search\SearchIndex
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://OpenRegister.app
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search\SearchIndex;

/**
 * Builds the searchable text of an object from its values.
 *
 * The index only answers which schemas can hold a hit; the magic-table search
 * still decides the hit. So the text must contain everything that search can
 * match: the name, description and summary, and every property value. Values
 * are joined with a line break, so no word runs into the next value.
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */
final class SearchIndexText {

	/**
	 * The longest text kept per object, in bytes.
	 *
	 * @var int
	 */
	public const MAX_BYTES = 65536;

	/**
	 * The text of an object from its metadata and property values.
	 *
	 * @param array<int, mixed>   $metadata The name, description and summary (null entries are skipped).
	 * @param array<string,mixed> $values   The property values; arrays and objects are kept as JSON.
	 *
	 * @return string The text, at most MAX_BYTES long.
	 */
	public static function of(array $metadata, array $values): string {
		$parts = [];
		foreach (array_merge($metadata, array_values($values)) as $value) {
			$part = self::part(value: $value);
			if ($part !== '') {
				$parts[] = $part;
			}
		}

		$text = implode("\n", $parts);
		if (strlen($text) <= self::MAX_BYTES) {
			return $text;
		}

		return mb_strcut($text, 0, self::MAX_BYTES, 'UTF-8');
	}//end of()

	/**
	 * Whether a text from of() may have been cut, so a term past the cut is not in the index.
	 *
	 * A UTF-8 cut lands at most three bytes short of the limit; a text that long counts as cut.
	 *
	 * @param string $text A text from of().
	 *
	 * @return bool True when the index row cannot prove a schema holds no match.
	 */
	public static function isCut(string $text): bool {
		return strlen($text) > (self::MAX_BYTES - 4);
	}//end isCut()

	/**
	 * One value as text.
	 *
	 * @param mixed $value A scalar, null, or an array.
	 *
	 * @return string The value as text; empty for null and false.
	 */
	private static function part(mixed $value): string {
		if ($value === null || $value === false) {
			return '';
		}

		if (is_string($value) === true) {
			return trim($value);
		}

		if (is_scalar($value) === true) {
			return (string) $value;
		}

		return self::jsonPart(value: $value);
	}//end part()

	/**
	 * An array or object as JSON text; empty when it is empty or cannot be encoded.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The JSON text.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	private static function jsonPart(mixed $value): string {
		$json = json_encode($value, (JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR));
		if ($json === false || $json === '[]' || $json === '{}') {
			return '';
		}

		return $json;
	}//end jsonPart()
}//end class
