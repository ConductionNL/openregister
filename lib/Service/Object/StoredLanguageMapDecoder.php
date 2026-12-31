<?php

/**
 * Decodes a stored language map that earlier saves left JSON-encoded or nested.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * Heals a language map stored as JSON text or nested one level per save, split out of {@see TranslationHandler}.
 *
 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
 */
class StoredLanguageMapDecoder {

	/**
	 * A language map from its JSON text, also when earlier saves nested it; anything else unchanged.
	 *
	 * Unwraps `{"nl":"{\"nl\":\"X\"}"}`, the shape those earlier saves left, back
	 * to `{"nl":"X"}`, so a value already stored nested heals on its next save.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed The decoded map, or the value as it was.
	 *
	 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
	 */
	public function decode(mixed $value): mixed {
		for ($depth = 0; $depth < 8; $depth++) {
			$next = $this->unwrappedOnce(value: $value);
			if ($next === $value) {
				return $value;
			}

			$value = $next;
		}

		return $value;
	}//end decode()

	/**
	 * One step of {@see decode()}: JSON text to its map, or a map whose only value is a map's JSON text.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private function unwrappedOnce(mixed $value): mixed {
		if (is_string($value) === true) {
			return $this->decodedJsonMap(text: $value);
		}

		if (is_array($value) === true) {
			return $this->unwrappedSingleton(value: $value);
		}

		return $value;
	}//end unwrappedOnce()

	/**
	 * A language map from its JSON text, or the text unchanged when it holds none.
	 *
	 * @param string $text The text.
	 *
	 * @return array|string
	 */
	private function decodedJsonMap(string $text): array|string {
		$trimmed = ltrim($text);
		if (str_starts_with($trimmed, '{') === false) {
			return $text;
		}

		$decoded = json_decode($trimmed, true);
		if (is_array($decoded) === true && $decoded !== [] && $this->isLanguageKeyedObject(value: $decoded) === true) {
			return $decoded;
		}

		return $text;
	}//end decodedJsonMap()

	/**
	 * The inner map of a one-language map whose only value is a map (or its JSON text); else the map unchanged.
	 *
	 * @param array $value The map.
	 *
	 * @return array
	 */
	private function unwrappedSingleton(array $value): array {
		if (count($value) !== 1 || $this->isLanguageKeyedObject(value: $value) === false) {
			return $value;
		}

		$inner   = reset($value);
		$decoded = $this->unwrappedOnce(value: $inner);
		if (is_array($decoded) === true && $decoded !== $inner) {
			return $decoded;
		}

		return $value;
	}//end unwrappedSingleton()

	/**
	 * The value a reader with this language chain was shown, without marking a fallback.
	 *
	 * @param array        $map   The stored language map.
	 * @param list<string> $chain The reader's language chain, resolved language first.
	 *
	 * @return mixed The value, or null when the chain is empty or the map has none.
	 */
	public function read(array $map, array $chain): mixed {
		if ($chain === []) {
			return null;
		}

		foreach ($chain as $candidate) {
			if (isset($map[$candidate]) === true) {
				return $map[$candidate];
			}
		}

		$first = reset($map);
		if ($first === false) {
			return null;
		}

		return $first;
	}//end read()

	/**
	 * Whether an array is a language-keyed object.
	 *
	 * @param array $value The array to check.
	 *
	 * @return bool True if this looks like a language-keyed object.
	 */
	private function isLanguageKeyedObject(array $value): bool {
		return (new LanguageKeyedMap(value: $value))->isLanguageKeyed();
	}//end isLanguageKeyedObject()
}//end class
