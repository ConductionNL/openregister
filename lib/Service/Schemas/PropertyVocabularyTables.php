<?php

/**
 * PropertyVocabularyTables: the property vocabulary's data tables, read from property-vocabulary.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

/**
 * The types, string formats, constraints, modifiers and pass-through keys a property may carry.
 *
 * One file is the vocabulary: `PropertyVocabulary` publishes it and `PropertyValidatorHandler` checks
 * against it, so a type, format or key added to property-vocabulary.json is accepted, published and
 * documented in the same edit. A string format listed there must be one the value validator can
 * enforce. Two modifier keys are other classes' constants (`PortalPropertyPolicy::KEY`,
 * `RequiredWhenDeclaration::ANNOTATION`); a test keeps the file's spelling equal to theirs.
 * The file is read once per process.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class PropertyVocabularyTables {

	/**
	 * The decoded file, null until first read.
	 *
	 * @var array<string, array<int|string, mixed>>|null
	 */
	private static ?array $tables = null;

	/**
	 * The property types, each with its category, conversion, conversion note and description.
	 *
	 * `conversion` says what happens to stored objects when a property changes to this type:
	 * `supported` keeps every value, `conditional` refuses values that do not parse (a migration run),
	 * `unsupported` cannot derive the stored shape from the old one.
	 *
	 * @return array<string, array{category: string, conversion: string, conversionNote: string, description: string}>
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public static function types(): array {
		return self::tables()['types'];
	}//end types()

	/**
	 * The string formats a property may declare; the empty string is "no format".
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public static function stringFormats(): array {
		return self::tables()['stringFormats'];
	}//end stringFormats()

	/**
	 * The constraint keys, the types each applies to (`*` for all), its value kind and whether adding it breaks.
	 *
	 * @return array<string, array{appliesTo: array<int, string>, value: string, breaking: bool, description: string}>
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public static function constraints(): array {
		return self::tables()['constraints'];
	}//end constraints()

	/**
	 * The keys that change how a property behaves rather than what it accepts, valid on every type.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public static function modifiers(): array {
		return self::tables()['modifiers'];
	}//end modifiers()

	/**
	 * The JSON Schema keywords that are stored and handed on but not enforced, with what each means.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public static function passthrough(): array {
		return self::tables()['passthrough'];
	}//end passthrough()

	/**
	 * The decoded vocabulary file.
	 *
	 * @return array<string, array<int|string, mixed>>
	 */
	private static function tables(): array {
		if (self::$tables === null) {
			self::$tables = json_decode((string) file_get_contents(__DIR__.'/property-vocabulary.json'), true, 16, JSON_THROW_ON_ERROR);
		}

		return self::$tables;
	}//end tables()
}//end class
