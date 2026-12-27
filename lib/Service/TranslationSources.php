<?php

/**
 * TranslationSources: the schema an object's translations follow, and the source language of each property.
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
 *
 * @spec openspec/specs/register-i18n/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Service\Object\PropertySourceLanguage;

/**
 * Resolves, quietly, an object's schema and register, and each translatable property's source language.
 *
 * Split from TranslationProjectionService, which projects the translations.
 *
 * @spec openspec/specs/register-i18n/spec.md
 */
final class TranslationSources
{

	/**
	 * Constructor.
	 *
	 * @param SchemaLookupInterface $lookup Resolves the register and the schema (the Core lookup port).
	 */
	public function __construct(
		private readonly SchemaLookupInterface $lookup,
	) {
	}//end __construct()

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
	public function sourceLanguages(ObjectEntity $object, array $target): array {
		$defaultLanguage = ($this->registerOf(object: $object)?->getDefaultLanguage() ?? 'nl');

		$sources = [];
		foreach ($target['properties'] as $property) {
			$sources[$property] = $this->resolve(
				lookup: new SourceLanguageLookup(schema: $target['schema'], object: $object, property: $property, registerDefault: $defaultLanguage)
			);
		}

		return $sources;
	}//end sourceLanguages()

	/**
	 * Resolve the source language for a single (object, property) tuple.
	 *
	 * Lookup chain (highest precedence first): the object body's
	 * `_translationMeta.<property>.sourceLanguage`, the schema's
	 * `properties.<property>.sourceLanguage`, the supplied register default,
	 * and `'nl'`.
	 *
	 * @param SourceLanguageLookup $lookup The schema, the object, the property and the register's default language.
	 *
	 * @return string The resolved BCP-47 source language for the property.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function resolve(SourceLanguageLookup $lookup): string {
		$rule = new PropertySourceLanguage(schema: $lookup->schema, registerDefault: $lookup->registerDefault);
		return $rule->forProperty(body: (array)($lookup->object->getObject()), property: $lookup->property);
	}//end resolve()

	/**
	 * Resolve a schema entity from an object's schema reference.
	 *
	 * @param ObjectEntity $object The object whose schema reference should be resolved.
	 *
	 * @return Schema|null The resolved schema, or null when not resolvable.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function schemaOf(ObjectEntity $object): ?Schema {
		return $this->findQuietly(
			ref: $object->getSchema(),
			finder: fn ($ref) => $this->lookup->resolveSchema(schemaRef: $ref)
		);
	}//end schemaOf()

	/**
	 * Resolve a register entity from an object's register reference.
	 *
	 * @param ObjectEntity $object The object whose register reference should be resolved.
	 *
	 * @return Register|null The resolved register, or null when not resolvable.
	 */
	private function registerOf(ObjectEntity $object): ?Register {
		return $this->findQuietly(
			ref: $object->getRegister(),
			finder: fn ($ref) => $this->lookup->resolveRegister(registerRef: (string)$ref)
		);
	}//end registerOf()

	/**
	 * Run a finder for a non-empty reference, turning a missing reference or any failure into null.
	 *
	 * @param mixed    $ref    The entity reference.
	 * @param \Closure $finder Loads the entity for the reference.
	 *
	 * @return mixed The entity, or null.
	 */
	private function findQuietly(mixed $ref, \Closure $finder): mixed {
		if ($ref === null || $ref === '') {
			return null;
		}

		try {
			return $finder($ref);
		} catch (\Throwable $e) {
			return null;
		}
	}//end findQuietly()
}//end class
