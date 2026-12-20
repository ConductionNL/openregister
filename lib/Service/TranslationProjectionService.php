<?php

/**
 * OpenRegister TranslationProjectionService
 *
 * Keeps the `openregister_translations` sidecar in sync with the
 * authoritative JSONB property data on each object. Called by
 * `TranslationProjectionListener` on object create / update / delete.
 *
 * The JSONB on the object remains the source of truth; the sidecar
 * is a derived projection optimised for per-language search,
 * completeness queries, and workflow status tracking.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\TranslationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SourceLanguagesInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class TranslationProjectionService implements TranslationProjectionServiceInterface, SourceLanguagesInterface {

	/**
	 * The sidecar row writes.
	 *
	 * @var TranslationRowWriter
	 */
	private readonly TranslationRowWriter $rows;

	/**
	 * Constructor.
	 *
	 * @param TranslationMapperInterface $translationMapper The translation sidecar store.
	 * @param ObjectReaderInterface      $objectReader      Reads an object's translatable properties.
	 * @param SchemaLookupInterface $lookup      Resolves the register and the schema (the Core lookup port).
	 * @param IUserSession          $userSession The user session.
	 * @param LoggerInterface       $logger      The logger.
	 */
	public function __construct(
		private readonly TranslationMapperInterface $translationMapper,
		private readonly ObjectReaderInterface $objectReader,
		private readonly SchemaLookupInterface $lookup,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
		$this->rows = new TranslationRowWriter(translationMapper: $translationMapper, logger: $logger);
	}//end __construct()

	/**
	 * Project the given object's translatable property data into the sidecar.
	 *
	 * Behaviour:
	 *  - For each translatable property declared on the schema, walk
	 *    the object's data shape `{lang: value, ...}` (or fall back to
	 *    a single-language string treated as the register's default).
	 *  - Upsert one row per (uuid, property, language) that has a
	 *    non-empty value.
	 *  - Delete any pre-existing row whose (property, language) no
	 *    longer has a value on the object.
	 *
	 * Status defaults to `draft` on first projection; subsequent saves
	 * preserve whatever status the slot already had (the projection
	 * doesn't second-guess workflow state — that's `TranslationStatusService`'s job).
	 *
	 * @param ObjectEntity $object The object to project.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	#[\Override]
	public function project(ObjectEntity $object): void {
		$uuid = $object->getUuid();
		if ($uuid === null || $uuid === '') {
			return;
		}

		try {
			$this->projectObject(object: $object, uuid: $uuid);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[TranslationProjection] failed for object %s: %s', $uuid, $e->getMessage())
			);
		}
	}//end project()

	/**
	 * Upsert the object's desired slots, then delete every other row of the object.
	 *
	 * @param ObjectEntity $object The object to project.
	 * @param string $uuid The object's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	private function projectObject(ObjectEntity $object, string $uuid): void {
		$schema = $this->loadSchema(object: $object);
		if ($schema === null) {
			return;
		}

		// With no translatable properties nothing is desired, so every
		// row left over from when a property was translatable is removed.
		$properties = $this->objectReader->translatableProperties(schema: $schema);
		$keptKeys = [];
		if (count($properties) > 0) {
			$sources = $this->sourceLanguages(object: $object, target: ['schema' => $schema, 'properties' => $properties]);
			$slots = $this->desiredSlots(data: (array)($object->getObject()), sources: $sources);
			$translator = $this->userSession->getUser()?->getUID();
			$keptKeys = $this->rows->upsertSlots(uuid: $uuid, plan: ['slots' => $slots, 'sources' => $sources, 'translator' => $translator]);
		}

		$this->rows->deleteRowsNotIn(uuid: $uuid, keptKeys: $keptKeys);
	}//end projectObject()

	/**
	 * The resolved source language of each translatable property (i18n-source-of-truth).
	 *
	 * @param ObjectEntity                                $object The object.
	 * @param array{schema: Schema, properties: string[]} $target The schema and its translatable properties.
	 *
	 * @return array<string, string> Source language by property.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	private function sourceLanguages(ObjectEntity $object, array $target): array {
		$defaultLanguage = ($this->registerDefaultLanguage(object: $object) ?? 'nl');

		$sources = [];
		foreach ($target['properties'] as $property) {
			$sources[$property] = $this->resolveSourceLanguage(
				lookup: new SourceLanguageLookup(schema: $target['schema'], object: $object, property: $property, registerDefault: $defaultLanguage)
			);
		}

		return $sources;
	}//end sourceLanguages()

	/**
	 * The non-empty (property, language, value) slots the object's data asks for.
	 *
	 * A language-keyed value `{nl: "...", en: "..."}` gives one slot per
	 * language; a plain string is credited to the property's source language.
	 *
	 * @param array                 $data    The object's data.
	 * @param array<string, string> $sources Source language by translatable property.
	 *
	 * @return array<string, array<string, string>> Value by language, by property.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	private function desiredSlots(array $data, array $sources): array {
		$desired = [];
		foreach ($sources as $property => $sourceLanguage) {
			$slots = $this->propertySlots(value: ($data[$property] ?? null), sourceLanguage: $sourceLanguage);
			if ($slots !== []) {
				$desired[$property] = $slots;
			}
		}

		return $desired;
	}//end desiredSlots()

	/**
	 * The slots of one property value: a plain string is credited to the
	 * source language, a language-keyed value gives one slot per language.
	 *
	 * @param mixed  $value          The property's stored value.
	 * @param string $sourceLanguage The property's source language.
	 *
	 * @return array<string, string> Value by language.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	private function propertySlots(mixed $value, string $sourceLanguage): array {
		if (is_string($value) === true && $value !== '') {
			return [$sourceLanguage => $value];
		}

		if (is_array($value) === false) {
			return [];
		}

		return $this->languageSlots(value: $value);
	}//end propertySlots()

	/**
	 * The non-empty values of a language-keyed value, as strings, by language.
	 *
	 * @param array $value The language-keyed value.
	 *
	 * @return array<string, string> Value by language.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	private function languageSlots(array $value): array {
		$slots = [];
		foreach ($value as $language => $languageValue) {
			$stringValue = $this->valueToString(value: $languageValue);
			if ($this->isSlot(language: $language, value: $stringValue) === true) {
				$slots[$language] = $stringValue;
			}
		}

		return $slots;
	}//end languageSlots()

	/**
	 * Whether a (language, value) pair is a slot: a non-empty string language and a non-empty value.
	 *
	 * @param int|string  $language The language key.
	 * @param string|null $value    The coerced value.
	 *
	 * @return bool
	 */
	private function isSlot(int|string $language, ?string $value): bool {
		return is_string($language) === true && $language !== '' && (string)$value !== '';
	}//end isSlot()

	/**
	 * Drop every translation row for the given object.
	 *
	 * @param ObjectEntity $object The object to purge translations for.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	#[\Override]
	public function purge(ObjectEntity $object): void {
		$uuid = $object->getUuid();
		if ($uuid === null || $uuid === '') {
			return;
		}

		try {
			$this->translationMapper->deleteByObject($uuid);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[TranslationProjection] purge failed for object %s: %s', $uuid, $e->getMessage())
			);
		}
	}//end purge()

	/**
	 * Resolve a schema entity from an object's schema reference.
	 *
	 * @param ObjectEntity $object The object whose schema reference should be resolved.
	 *
	 * @return Schema|null The resolved schema, or null when not resolvable.
	 */
	private function loadSchema(ObjectEntity $object): ?Schema {
		return $this->findQuietly(
			ref: $object->getSchema(),
			finder: fn ($ref) => $this->lookup->resolveSchema(schemaRef: $ref)
		);
	}//end loadSchema()

	/**
	 * The default language of the object's register, from its register reference.
	 *
	 * @param ObjectEntity $object The object whose register reference should be resolved.
	 *
	 * @return string|null The register's default language, or null when the register is not resolvable.
	 */
	private function registerDefaultLanguage(ObjectEntity $object): ?string {
		return $this->findQuietly(
			ref: $object->getRegister(),
			finder: fn ($ref) => $this->lookup->resolveRegister(registerRef: (string)$ref)?->getDefaultLanguage()
		);
	}//end registerDefaultLanguage()

	/**
	 * Run a finder for a non-empty reference, turning a missing reference or any failure into null.
	 *
	 * @param mixed    $ref    The entity reference.
	 * @param callable $finder Loads the entity for the reference.
	 *
	 * @return mixed The entity, or null.
	 */
	private function findQuietly(mixed $ref, callable $finder): mixed {
		if ($ref === null || $ref === '') {
			return null;
		}

		try {
			return $finder($ref);
		} catch (\Throwable $e) {
			return null;
		}
	}//end findQuietly()

	/**
	 * Resolve the source language for a single (object, property) tuple.
	 *
	 * Lookup chain (highest precedence first):
	 *   1. object body `_translationMeta.<property>.sourceLanguage`
	 *   2. schema `properties.<property>.sourceLanguage`
	 *   3. supplied register default
	 *   4. hardcoded `'nl'` fallback
	 *
	 * @param SourceLanguageLookup $lookup The schema declaring the property, the object body containing an
	 *                                     optional override, the property name and the register's default language.
	 *
	 * @return string The resolved BCP-47 source language for the property.
	 *
	 * @spec openspec/changes/i18n-source-of-truth/tasks.md#phase-2
	 */
	#[\Override]
	public function resolveSourceLanguage(SourceLanguageLookup $lookup): string {
		return $lookup->sourceLanguage();
	}//end resolveSourceLanguage()

	/**
	 * Coerce a translatable value to a string for storage.
	 *
	 * Most properties are strings; we accept scalar / null / arrays-of-strings and return
	 * either a string or null.
	 *
	 * @param mixed $value The value to coerce.
	 *
	 * @return string|null The coerced string, or null when not coercible.
	 */
	private function valueToString(mixed $value): ?string {
		if (is_array($value) === true) {
			// Translatable-array property (rare); flatten to JSON for searchability.
			return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
		}

		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return null;
	}//end valueToString()
}//end class
