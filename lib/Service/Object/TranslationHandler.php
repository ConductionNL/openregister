<?php

/**
 * OpenRegister Translation Handler
 *
 * Handler class responsible for resolving translatable properties in objects.
 * Supports both reading (selecting the correct language variant) and writing
 * (normalizing input to language-keyed objects) for translatable properties.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\TranslationTargetConflictException;
use OCA\OpenRegister\Kernel\Contracts\Core\RequestLanguagesInterface;
use Psr\Log\LoggerInterface;

/**
 * Handler for translatable property resolution in objects.
 *
 * This handler reads the schema's property definitions to determine which
 * properties are translatable, then either resolves them to a single language
 * value (for rendering) or normalizes them to language-keyed objects (for saving).
 *
 * @package OCA\OpenRegister\Service\Object
 *
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 */
class TranslationHandler implements TranslationHandlerInterface {
	/**
	 * Constructor.
	 *
	 * @param RequestLanguagesInterface $languageService The request-scoped language negotiation
	 * @param LoggerInterface           $logger          Logger interface
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly RequestLanguagesInterface $languageService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the list of translatable property names from a schema.
	 *
	 * Inspects the schema's properties and returns the names of those
	 * that have `translatable: true` in their definition.
	 *
	 * @param Schema $schema The schema to inspect
	 *
	 * @return string[] Array of translatable property names
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function getTranslatableProperties(Schema $schema): array {
		$properties = $schema->getProperties();
		$translatable = [];

		foreach ($properties as $propertyName => $propertyDef) {
			if (is_array($propertyDef) === false) {
				continue;
			}

			if (($propertyDef['translatable'] ?? false) === true) {
				$translatable[] = $propertyName;
			}
		}

		return $translatable;
	}//end getTranslatableProperties()

	/**
	 * Resolve translatable properties in object data for rendering.
	 *
	 * For each translatable property:
	 * - If _translations=all is requested, returns the full language object
	 * - Otherwise, resolves to the single value for the best matching language
	 * - Falls back to the register's default language if requested language is missing
	 *
	 * @param array            $objectData The object data array
	 * @param TranslationScope $scope      The schema for property definitions and the register for language configuration
	 *
	 * @return array The object data with resolved translations
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function resolveTranslationsForRender(array $objectData, TranslationScope $scope): array {
		$translatableProps = $this->propertiesToResolve(schema: $scope->schema);
		if (empty($translatableProps) === true) {
			return $objectData;
		}

		$chain = $this->languageChain(register: $scope->register);
		foreach ($translatableProps as $propName) {
			$value = ($objectData[$propName] ?? null);
			if ($this->isLanguageKeyedValue(value: $value) === true) {
				$objectData[$propName] = $this->translatedValue(value: $value, chain: $chain);
			}
		}

		return $objectData;
	}//end resolveTranslationsForRender()

	/**
	 * The object name in the reader's language, when the stored name came from a translatable property.
	 *
	 * `@self.name` is written once at save time from the name property's first
	 * language, so a reader in another language sees it untranslated next to a
	 * translated property. When the stored name is one of the values of a
	 * translatable property's language map, the property's resolved value is the
	 * name this reader should see.
	 *
	 * @param array       $stored   The object data before translation, with its language maps.
	 * @param array       $resolved The same data after resolveTranslationsForRender().
	 * @param Schema      $schema   The object's schema.
	 * @param string|null $name     The stored object name.
	 *
	 * @return string|null The translated name, or null when the stored name stays.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function translatedName(array $stored, array $resolved, Schema $schema, ?string $name): ?string {
		if ((string) $name === '') {
			return null;
		}

		$candidates = [];
		foreach ($this->propertiesToResolve(schema: $schema) as $propName) {
			$candidates[$propName] = $this->nameTranslation(map: ($stored[$propName] ?? null), text: ($resolved[$propName] ?? null), name: $name);
		}

		$candidates = array_filter($candidates, 'is_string');
		return $this->preferredName(candidates: $candidates, schema: $schema, name: $name);
	}//end translatedName()

	/**
	 * A property's resolved text when its stored language map carries the object name, else null.
	 *
	 * @param mixed  $map  The property's stored value.
	 * @param mixed  $text The property's resolved value.
	 * @param string $name The stored object name.
	 *
	 * @return string|null
	 */
	private function nameTranslation(mixed $map, mixed $text, string $name): ?string {
		if ($this->isLanguageKeyedValue(value: $map) === false || in_array($name, $map, true) === false) {
			return null;
		}

		return $this->nonEmptyText(text: $text);
	}//end nameTranslation()

	/**
	 * The value when it is a non-empty string, else null.
	 *
	 * @param mixed $text The value.
	 *
	 * @return string|null
	 */
	private function nonEmptyText(mixed $text): ?string {
		if (is_string($text) === true && $text !== '') {
			return $text;
		}

		return null;
	}//end nonEmptyText()

	/**
	 * The name among the candidates a reader should see, or null when the stored name stays.
	 *
	 * Several properties can carry the name in the source language (a title
	 * and an untranslated subject); the configured name field decides, else
	 * the first one that has a translation for this reader.
	 *
	 * @param array<string, string> $candidates The translated texts per property.
	 * @param Schema                $schema     The object's schema.
	 * @param string                $name       The stored object name.
	 *
	 * @return string|null
	 */
	private function preferredName(array $candidates, Schema $schema, string $name): ?string {
		$nameField = ($schema->getConfiguration()['objectNameField'] ?? null);
		if (is_string($nameField) === true && isset($candidates[$nameField]) === true) {
			return $candidates[$nameField];
		}

		return $this->firstOtherText(candidates: $candidates, name: $name);
	}//end preferredName()

	/**
	 * The first candidate that differs from the stored name, or null.
	 *
	 * @param array<string, string> $candidates The translated texts per property.
	 * @param string                $name       The stored object name.
	 *
	 * @return string|null
	 */
	private function firstOtherText(array $candidates, string $name): ?string {
		foreach ($candidates as $text) {
			if ($text !== $name) {
				return $text;
			}
		}

		return null;
	}//end firstOtherText()

	/**
	 * The translatable properties a render resolves: none when all translations are returned.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array The property names.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function propertiesToResolve(Schema $schema): array {
		if ($this->languageService->shouldReturnAllTranslations() === true) {
			return [];
		}

		return $this->getTranslatableProperties(schema: $schema);
	}//end propertiesToResolve()

	/**
	 * The languages a property is looked up in, in order: the user's resolved
	 * language, then the register's languages as declared, then the register's
	 * default ('nl' without a register). Each property resolves independently.
	 *
	 * @param Register|null $register The register for language configuration
	 *
	 * @return list<string> The language chain, resolved language first
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function languageChain(?Register $register): array {
		$registerLanguages = ($register?->getLanguages() ?? []);
		$defaultLanguage = ($register?->getDefaultLanguage() ?? 'nl');

		$chain = [$this->languageService->resolveLanguageForRegister($registerLanguages)];
		foreach ([...$registerLanguages, $defaultLanguage] as $language) {
			if (in_array($language, $chain, true) === false) {
				$chain[] = $language;
			}
		}

		return $chain;
	}//end languageChain()

	/**
	 * The value of a language-keyed property in the first chain language it
	 * has, else its first variant (legacy data in a language outside the
	 * chain). Any pick other than the resolved language marks the fallback as
	 * used, for the Content-Language header.
	 *
	 * @param array        $value The language-keyed value
	 * @param list<string> $chain The language chain, resolved language first
	 *
	 * @return mixed The picked value, or the language-keyed value when it has no usable variant
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function translatedValue(array $value, array $chain): mixed {
		foreach ($chain as $candidate) {
			if (isset($value[$candidate]) === true) {
				if ($candidate !== $chain[0]) {
					$this->languageService->setFallbackUsed(true);
				}

				return $value[$candidate];
			}
		}

		return $this->anyLanguageValue(value: $value);
	}//end translatedValue()

	/**
	 * The first language's value when none of the chain has one; the map itself when it is empty.
	 *
	 * @param array $value The language map.
	 *
	 * @return mixed
	 */
	private function anyLanguageValue(array $value): mixed {
		$firstValue = reset($value);
		if ($firstValue === false) {
			return $value;
		}

		$this->languageService->setFallbackUsed(true);
		return $firstValue;
	}//end anyLanguageValue()

	/**
	 * Normalize translatable properties in object data for saving.
	 *
	 * Resolution per property:
	 *  - Already a language-keyed object (e.g. `{nl: ..., en: ...}`):
	 *    keep as-is. When `X-Translation-Target-Language` is also set on
	 *    the request, throw `TranslationTargetConflictException` to
	 *    surface conflicting intent to the consumer.
	 *  - Scalar value AND `X-Translation-Target-Language: <bcp47>` on the
	 *    request: wrap under the target language.
	 *  - Scalar value AND no target header: wrap under the register
	 *    default (legacy behaviour preserved).
	 *
	 * @param array            $objectData The incoming object data.
	 * @param TranslationScope $scope      The schema for property definitions and the register for language configuration.
	 * @param array            $stored     The stored object's data when a save with a target language updates an
	 *                                     existing object: a scalar for the target language is merged into the
	 *                                     stored language map instead of replacing it, and a language map equal to
	 *                                     the stored one (a PATCH carries the untouched properties along) is kept.
	 *
	 * @return array The normalized object data with translations wrapped correctly.
	 *
	 * @throws TranslationTargetConflictException When a full language-keyed body is
	 *                                            paired with `X-Translation-Target-Language`.
	 *
	 * @spec openspec/changes/i18n-api-language-negotiation/tasks.md#phase-2
	 */
	public function normalizeTranslationsForSave(array $objectData, TranslationScope $scope, array $stored=[]): array {
		$translatableProps = $this->getTranslatableProperties(schema: $scope->schema);
		if (empty($translatableProps) === true) {
			return $objectData;
		}

		$target = $this->saveTarget(scope: $scope);
		$chain  = [];
		if ($stored !== [] && $target->hasTarget() === false) {
			$chain = $this->languageChain(register: $scope->register);
		}

		foreach ($this->presentProperties(objectData: $objectData, properties: $translatableProps) as $propName) {
			$objectData[$propName] = $this->valueForSave(
				value: $objectData[$propName],
				target: $target->forProperty(property: (string)$propName),
				stored: ($stored[$propName] ?? null),
				readChain: $chain
			);
		}

		return $objectData;
	}//end normalizeTranslationsForSave()

	/**
	 * The properties the object data carries a non-null value for, in the given order.
	 *
	 * @param array $objectData The object data.
	 * @param array $properties The property names.
	 *
	 * @return array The property names that are set.
	 */
	private function presentProperties(array $objectData, array $properties): array {
		return array_values(
			array_filter(
				$properties,
				static fn ($propName): bool => isset($objectData[$propName]) === true
			)
		);
	}//end presentProperties()

	/**
	 * The language a save writes (`X-Translation-Target-Language`), or null.
	 *
	 * @return string|null The target language.
	 *
	 * @spec openspec/changes/i18n-api-language-negotiation/tasks.md#phase-2
	 */
	public function targetLanguage(): ?string {
		return $this->languageService->getTargetLanguage();
	}//end targetLanguage()

	/**
	 * The default and target language a save is normalised for.
	 *
	 * @param TranslationScope $scope The register and schema of the save.
	 *
	 * @return TranslationSaveTarget
	 */
	private function saveTarget(TranslationScope $scope): TranslationSaveTarget {
		return new TranslationSaveTarget(
			defaultLanguage: ($scope->register?->getDefaultLanguage() ?? 'nl'),
			targetLanguage: $this->languageService->getTargetLanguage()
		);
	}//end saveTarget()

	/**
	 * A language-keyed value after its check, or a simple value wrapped under its language.
	 *
	 * @param mixed                 $value     The non-null value.
	 * @param TranslationSaveTarget $target    The languages and the property.
	 * @param mixed                 $stored    The property's stored value, when the save updates an existing object.
	 * @param list<string>          $readChain The reader's language chain, for a save without a target language.
	 *
	 * @return mixed The value to save.
	 *
	 * @throws TranslationTargetConflictException When a language-keyed value meets a target language.
	 *
	 * @spec openspec/changes/i18n-api-language-negotiation/tasks.md#phase-2
	 */
	private function valueForSave(mixed $value, TranslationSaveTarget $target, mixed $stored=null, array $readChain=[]): mixed {
		// A stored map can arrive as its JSON text (a partial update merges the raw
		// column); wrapping that again nests the map one level per save (#4477).
		$value     = $this->decodedLanguageMap(value: $value);
		$storedMap = $this->storedLanguageMap(stored: $stored);

		if ($this->isLanguageKeyedValue(value: $value) === false) {
			return $this->simpleValueForSave(value: $value, target: $target, storedMap: $storedMap, readChain: $readChain);
		}

		return $this->languageMapForSave(value: $value, target: $target, storedMap: $storedMap);
	}//end valueForSave()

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
	 * @param mixed                 $value     The simple value.
	 * @param TranslationSaveTarget $target    The languages and the property.
	 * @param array|null            $storedMap The stored language map, when there is one.
	 * @param list<string>          $readChain The reader's language chain, for a save without a target language.
	 *
	 * @return array The language map to save.
	 */
	private function simpleValueForSave(mixed $value, TranslationSaveTarget $target, ?array $storedMap, array $readChain): array {
		// The string this reader was shown, written back unchanged with another
		// field: the stored languages stay as they are (an English reader's
		// 'Received' is not a new Dutch value).
		if ($storedMap !== null && $target->hasTarget() === false && $value === $this->readValue(map: $storedMap, chain: $readChain)) {
			return $storedMap;
		}

		// Writing one language of an existing object keeps the other languages.
		return array_merge(($storedMap ?? []), [$target->wrappingLanguage() => $value]);
	}//end simpleValueForSave()

	/**
	 * A language map after its check against the stored map and the target language.
	 *
	 * @param array                 $value     The language map.
	 * @param TranslationSaveTarget $target    The languages and the property.
	 * @param array|null            $storedMap The stored language map, when there is one.
	 *
	 * @return array The language map to save.
	 *
	 * @throws TranslationTargetConflictException When the language map meets a target language.
	 */
	private function languageMapForSave(array $value, TranslationSaveTarget $target, ?array $storedMap): array {
		if ($storedMap !== null && self::sameLanguageMap(left: $value, right: $storedMap) === true) {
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
