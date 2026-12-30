<?php

/**
 * OpenRegister translated field writer
 *
 * Writes one translatable property's incoming value into the language map that
 * is saved: a simple value is wrapped under its language and merged into the
 * stored languages, a language-keyed value is checked against the request's
 * target language. Split out of TranslationHandler, which decides which
 * properties are translatable and in which languages.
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
 *
 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Exception\TranslationTargetConflictException;
use LogicException;
use Psr\Log\LoggerInterface;

/**
 * Turns one translatable property's value into the language map to save.
 *
 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
 */
final class TranslatedFieldWriter {
	/**
	 * Constructor.
	 *
	 * @param StoredLanguageMapDecoder $mapDecoder Heals stored language maps that earlier saves left JSON-encoded or nested.
	 * @param LoggerInterface          $logger     Records a language map saved without the default language.
	 *
	 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
	 */
	public function __construct(
		private readonly StoredLanguageMapDecoder $mapDecoder,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The languages of the save this copy writes for; null until forSave().
	 *
	 * @var TranslationSaveTarget|null
	 */
	private ?TranslationSaveTarget $target = null;

	/**
	 * The object's stored values, keyed by property.
	 *
	 * @var array
	 */
	private array $stored = [];

	/**
	 * The reader's language chain.
	 *
	 * @var array<int, string>
	 */
	private array $readChain = [];

	/**
	 * The languages a save writes in: the register's default language, and the request's target language if any.
	 *
	 * @param TranslationScope $scope          The schema and register the object is saved in.
	 * @param string|null      $targetLanguage The request's target language, null when none was asked for.
	 *
	 * @return TranslationSaveTarget
	 *
	 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
	 */
	public function targetFor(TranslationScope $scope, ?string $targetLanguage): TranslationSaveTarget {
		return new TranslationSaveTarget(
			defaultLanguage: ($scope->register?->getDefaultLanguage() ?? 'nl'),
			targetLanguage: $targetLanguage
		);
	}//end targetFor()

	/**
	 * A copy of this writer for one save: the languages it writes in and the object's stored values.
	 *
	 * @param TranslationSaveTarget $target The languages of this save, not yet narrowed to a property.
	 * @param array                 $stored The object's stored values, keyed by property; empty for a new object.
	 *
	 * @return self The writer for this save.
	 *
	 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
	 */
	public function forSave(TranslationSaveTarget $target, array $stored): self {
		$copy         = clone $this;
		$copy->target = $target;
		$copy->stored = $stored;

		return $copy;
	}//end forSave()

	/**
	 * A copy of this writer that compares a simple value with what this reader was shown.
	 *
	 * @param array<int, string> $readChain The reader's language chain; empty when a target language is set.
	 *
	 * @return self The writer with the chain.
	 *
	 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
	 */
	public function withReadChain(array $readChain): self {
		$copy            = clone $this;
		$copy->readChain = $readChain;

		return $copy;
	}//end withReadChain()

	/**
	 * The value to save for one translatable property of this save.
	 *
	 * @param string $property The property name.
	 * @param mixed  $value    The incoming, non-null value.
	 *
	 * @return mixed The value to save.
	 *
	 * @throws TranslationTargetConflictException When a changed language-keyed value meets a target language.
	 * @throws LogicException When the writer was not prepared with forSave().
	 *
	 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
	 */
	public function write(string $property, mixed $value): mixed {
		$target = ($this->target ?? throw new LogicException('TranslatedFieldWriter::write() needs forSave() first.'));
		$field  = new TranslationSaveField(
			target: $target->forProperty(property: $property),
			storedMap: $this->storedLanguageMap(stored: ($this->stored[$property] ?? null)),
			readChain: $this->readChain
		);

		return $this->valueForSave(value: $value, field: $field);
	}//end write()

	/**
	 * A language-keyed value after its check, or a simple value wrapped under its language.
	 *
	 * @param mixed                $value The non-null value.
	 * @param TranslationSaveField $field The languages and the property, its stored language map and the reader's chain.
	 *
	 * @return mixed The value to save.
	 *
	 * @throws TranslationTargetConflictException When a language-keyed value meets a target language.
	 *
	 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
	 */
	private function valueForSave(mixed $value, TranslationSaveField $field): mixed {
		// A stored map can arrive as its JSON text (a partial update merges the raw
		// column); wrapping that again nests the map one level per save (#4477).
		$value = $this->mapDecoder->decode(value: $value);

		if ($this->isLanguageKeyedValue(value: $value) === false) {
			return $this->simpleValueForSave(value: $value, field: $field);
		}

		return $this->languageMapForSave(value: $value, field: $field);
	}//end valueForSave()

	/**
	 * The stored value as a language map, or null when it is none.
	 *
	 * @param mixed $stored The property's stored value.
	 *
	 * @return array|null
	 */
	private function storedLanguageMap(mixed $stored): ?array {
		$stored = $this->mapDecoder->decode(value: $stored);
		if ($this->isLanguageKeyedValue(value: $stored) === true) {
			return $stored;
		}

		return null;
	}//end storedLanguageMap()

	/**
	 * A simple value wrapped under its language, merged into the stored languages.
	 *
	 * @param mixed                $value The simple value.
	 * @param TranslationSaveField $field The languages and the property, its stored language map and the reader's chain.
	 *
	 * @return array The language map to save.
	 */
	private function simpleValueForSave(mixed $value, TranslationSaveField $field): array {
		$storedMap = $field->storedMap;
		// The string this reader was shown, written back unchanged with another
		// field: the stored languages stay as they are (an English reader's
		// 'Received' is not a new Dutch value).
		if ($storedMap !== null && $field->target->hasTarget() === false && $value === $this->mapDecoder->read(map: $storedMap, chain: $field->readChain)) {
			return $storedMap;
		}

		// Writing one language of an existing object keeps the other languages.
		return array_merge(($storedMap ?? []), [$field->target->wrappingLanguage() => $value]);
	}//end simpleValueForSave()

	/**
	 * A language map after its check against the stored map and the target language.
	 *
	 * @param array                $value The language map.
	 * @param TranslationSaveField $field The languages and the property, and its stored language map.
	 *
	 * @return array The language map to save.
	 *
	 * @throws TranslationTargetConflictException When the language map meets a target language.
	 */
	private function languageMapForSave(array $value, TranslationSaveField $field): array {
		$target = $field->target;
		if ($field->storedMap !== null && self::sameLanguageMap(left: $value, right: $field->storedMap) === true) {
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
	 * Whether two language maps hold the same values per language, in any key order.
	 *
	 * @param array $left  One map.
	 * @param array $right The other map.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
	 */
	private static function sameLanguageMap(array $left, array $right): bool {
		ksort($left);
		ksort($right);

		return $left === $right;
	}//end sameLanguageMap()

	/**
	 * Whether a value is a language-keyed map.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a language-keyed map.
	 *
	 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
	 */
	private function isLanguageKeyedValue(mixed $value): bool {
		return is_array($value) === true && (new LanguageKeyedMap(value: $value))->isLanguageKeyed() === true;
	}//end isLanguageKeyedValue()
}//end class
