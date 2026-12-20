<?php

/**
 * OpenRegister TranslationSaveValue
 *
 * The write half of TranslationHandler: one translatable value as it is stored.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Exception\TranslationTargetConflictException;
use Psr\Log\LoggerInterface;

/**
 * Normalises one translatable value for a save: a simple value is wrapped under its language and
 * merged into the stored languages, a language map is checked against the stored map and the
 * target language, and a map stored as (nested) JSON text is decoded first.
 *
 * @spec openspec/changes/i18n-api-language-negotiation/tasks.md#phase-2
 */
final class TranslationSaveValue {

	/**
	 * The stored value as a language map, set by against(); null when it is none.
	 *
	 * @var array|null
	 */
	private ?array $storedMap = null;

	/**
	 * The reader's language chain, set by against(); empty for a save with a target language.
	 *
	 * @var list<string>
	 */
	private array $readChain = [];

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Warns about a language map without the default language.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The same normaliser, for a property with this stored value and a reader with this language chain.
	 *
	 * @param mixed        $stored    The property's stored value, when the save updates an existing object.
	 * @param list<string> $readChain The reader's language chain, for a save without a target language.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/i18n-api-language-negotiation/tasks.md#phase-2
	 */
	public function against(mixed $stored, array $readChain): self {
		$copy            = clone $this;
		$copy->storedMap = $this->storedLanguageMap(stored: $stored);
		$copy->readChain = $readChain;

		return $copy;
	}//end against()

	/**
	 * A language-keyed value after its check, or a simple value wrapped under its language.
	 *
	 * Checked against the stored value and language chain given to against(), if any.
	 *
	 * @param mixed                 $value  The non-null value.
	 * @param TranslationSaveTarget $target The languages and the property.
	 *
	 * @return mixed The value to save.
	 *
	 * @throws TranslationTargetConflictException When a language-keyed value meets a target language.
	 *
	 * @spec openspec/changes/i18n-api-language-negotiation/tasks.md#phase-2
	 */
	public function forSave(mixed $value, TranslationSaveTarget $target): mixed {
		// A stored map can arrive as its JSON text (a partial update merges the raw
		// column); wrapping that again nests the map one level per save (#4477).
		$value = $this->decodedLanguageMap(value: $value);

		if ($this->isLanguageKeyedValue(value: $value) === false) {
			return $this->simpleValueForSave(value: $value, target: $target);
		}

		return $this->languageMapForSave(value: $value, target: $target);
	}//end forSave()

	/**
	 * The stored value as a language map, or null when it is none.
	 *
	 * @param mixed $stored The property's stored value.
	 *
	 * @return array|null
	 */
	private function storedLanguageMap(mixed $stored): ?array {
		$stored = $this->decodedLanguageMap(value: $stored);
		if ($this->isLanguageKeyedValue(value: $stored) === true) {
			return $stored;
		}

		return null;
	}//end storedLanguageMap()

	/**
	 * A simple value wrapped under its language, merged into the stored languages.
	 *
	 * @param mixed                 $value  The simple value.
	 * @param TranslationSaveTarget $target The languages and the property.
	 *
	 * @return array The language map to save.
	 */
	private function simpleValueForSave(mixed $value, TranslationSaveTarget $target): array {
		$storedMap = $this->storedMap;
		// The string this reader was shown, written back unchanged with another
		// field: the stored languages stay as they are (an English reader's
		// 'Received' is not a new Dutch value).
		if ($storedMap !== null && $target->hasTarget() === false && $value === $this->readValue(map: $storedMap, chain: $this->readChain)) {
			return $storedMap;
		}

		// Writing one language of an existing object keeps the other languages.
		return array_merge(($storedMap ?? []), [$target->wrappingLanguage() => $value]);
	}//end simpleValueForSave()

	/**
	 * A language map after its check against the stored map and the target language.
	 *
	 * @param array                 $value  The language map.
	 * @param TranslationSaveTarget $target The languages and the property.
	 *
	 * @return array The language map to save.
	 *
	 * @throws TranslationTargetConflictException When the language map meets a target language.
	 */
	private function languageMapForSave(array $value, TranslationSaveTarget $target): array {
		if ($this->storedMap !== null && self::sameLanguageMap(left: $value, right: $this->storedMap) === true) {
			// The stored map, unchanged: a PATCH merges the untouched properties
			// of the stored object into its body. That is no conflicting intent.
			return $value;
		}

		if ($target->hasTarget() === true) {
			throw new TranslationTargetConflictException(property: $target->property, targetLanguage: (string)$target->targetLanguage);
		}

		$this->warnWithoutDefaultLanguage(value: $value, target: $target);
		return $value;
	}//end languageMapForSave()

	/**
	 * Log a warning when a language map lacks the register's default language.
	 *
	 * @param array                 $value  The language map.
	 * @param TranslationSaveTarget $target The languages and the property.
	 *
	 * @return void
	 */
	private function warnWithoutDefaultLanguage(array $value, TranslationSaveTarget $target): void {
		if (isset($value[$target->defaultLanguage]) === false) {
			$this->logger->warning(
				message: '[TranslationHandler] Translatable property missing default language value',
				context: ['file' => __FILE__, 'line' => __LINE__, 'property' => $target->property, 'defaultLanguage' => $target->defaultLanguage]
			);
		}
	}//end warnWithoutDefaultLanguage()

	/**
	 * The value a reader with this language chain was shown, without marking a fallback.
	 *
	 * @param array        $map   The stored language map.
	 * @param list<string> $chain The reader's language chain, resolved language first.
	 *
	 * @return mixed The value, or null when the chain is empty or the map has none.
	 */
	private function readValue(array $map, array $chain): mixed {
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
	}//end readValue()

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
	 * @spec openspec/changes/i18n-api-language-negotiation/tasks.md#phase-2
	 */
	private function decodedLanguageMap(mixed $value): mixed {
		for ($depth = 0; $depth < 8; $depth++) {
			$next = $this->unwrappedOnce(value: $value);
			if ($next === $value) {
				return $value;
			}

			$value = $next;
		}

		return $value;
	}//end decodedLanguageMap()

	/**
	 * One step of {@see decodedLanguageMap()}: JSON text to its map, or a map whose only value is a map's JSON text.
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
	 * Whether two language maps hold the same values per language, in any key order.
	 *
	 * @param array $left  One map.
	 * @param array $right The other map.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/i18n-api-language-negotiation/tasks.md#phase-2
	 */
	private static function sameLanguageMap(array $left, array $right): bool {
		ksort($left);
		ksort($right);

		return $left === $right;
	}//end sameLanguageMap()

	/**
	 * Whether a value is an array keyed by language.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function isLanguageKeyedValue(mixed $value): bool {
		return is_array($value) === true && $this->isLanguageKeyedObject(value: $value) === true;
	}//end isLanguageKeyedValue()

	/**
	 * Check if an array is a language-keyed object.
	 *
	 * A language-keyed object has string keys that look like BCP 47 language codes
	 * (2-3 letter codes, optionally with region suffixes like "en-US").
	 *
	 * @param array $value The array to check
	 *
	 * @return bool True if this looks like a language-keyed object
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function isLanguageKeyedObject(array $value): bool {
		return (new LanguageKeyedMap(value: $value))->isLanguageKeyed();
	}//end isLanguageKeyedObject()

}//end class
