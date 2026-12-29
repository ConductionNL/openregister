<?php

/**
 * OpenRegister Schema Property Validator
 *
 * This file contains the class for validating schema properties
 * in the OpenRegister application.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

namespace OCA\OpenRegister\Service\Schemas;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\PropertySearchProfileInterface;

/**
 * Class PropertyValidatorHandler
 *
 * Service class for validating schema properties according to JSON Schema specification
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Complex JSON Schema property validation logic
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Thirteen: most are the declaration checks
 *   (generated identifier, coded choice, reference filter, scoped property, property source,
 *   error messages), each a static assert on one annotation; the vocabulary is their sum.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
class PropertyValidatorHandler implements PropertyValidatorHandlerInterface {

	/**
	 * The modifiers that take one value from a closed list, and that list.
	 *
	 * The save path refuses any other value, so the list is published with the
	 * vocabulary. An app that ships `inputControl: textarea` learns at build
	 * time what it otherwise learns from a schema refused at import.
	 *
	 * @var array<string, array<int, string>>
	 */
	public const CLOSED_MODIFIER_VALUES = [
		'matchType' => PropertySearchProfileInterface::MATCH_TYPES,
		'inputControl' => PropertySearchProfileInterface::INPUT_CONTROLS,
		PortalPropertyPolicy::KEY => PortalPropertyPolicy::LEVELS,
	];

	/**
	 * The modifier keys that take a language suffix, and the shape it has.
	 *
	 * `title` and `description` carry prose a person reads, so a schema written
	 * for more than one audience spells them `title:nl` and `description:en`
	 * beside the unsuffixed pair. Nothing else is prose, and the tag is matched
	 * rather than waved through (BCP 47's common shapes: `en`, `pt-BR`,
	 * `zh-Hans`), so `order:en` and `title:englisch` stay the mistakes they are.
	 *
	 * @var array<int, string> The base keys a language suffix may follow.
	 */
	public const LOCALISED_KEYS = ['title', 'description'];

	/**
	 * @var string A PCRE matching the part after the colon.
	 */
	public const LANGUAGE_TAG_PATTERN = '/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})*$/D';

	/**
	 * Valid JSON Schema types
	 *
	 * Derived from {@see PropertyVocabularyTables::types()} so the published vocabulary and the
	 * list the save path checks against cannot drift apart.
	 *
	 * @var array<string> List of valid JSON Schema types
	 */
	private array $validTypes;

	/**
	 * Valid string formats for JSON Schema
	 *
	 * Derived from {@see PropertyVocabularyTables::stringFormats()}.
	 *
	 * @var array<string> List of valid string formats
	 */
	private array $validStringFormats;

	/**
	 * The save-time rules a repeating group's declaration has to satisfy.
	 *
	 * Its own class: the rules are about one keyword, they read better
	 * together, and this file is the one every property-shaped change edits.
	 *
	 * @var RepeatingGroupDeclarationValidator
	 */
	private RepeatingGroupDeclarationValidator $repeatingGroups;

	/**
	 * The save-time rules for the options of a file property.
	 *
	 * @var FilePropertyOptionsValidator
	 */
	private FilePropertyOptionsValidator $fileOptions;

	/**
	 * The save-time rules for sourceLanguage and onDelete.
	 *
	 * @var PropertyDeleteAndLanguageRules
	 */
	private PropertyDeleteAndLanguageRules $deleteAndLanguage;

	/**
	 * Read the two allowlists off the published vocabulary.
	 *
	 * @return void
	 */
	public function __construct() {
		$this->validTypes = array_map('strval', array_keys(PropertyVocabularyTables::types()));
		$this->validStringFormats = PropertyVocabularyTables::stringFormats();
		$this->repeatingGroups = new RepeatingGroupDeclarationValidator();
		$this->fileOptions = new FilePropertyOptionsValidator();
		$this->deleteAndLanguage = new PropertyDeleteAndLanguageRules();
	}//end __construct()

	/**
	 * Every key the vocabulary holds, in one flat list.
	 *
	 * A property key outside this list and not prefixed `x-` fails the save.
	 *
	 * @return array<int, string> The accepted property keys.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public static function vocabularyKeys(): array {
		return array_values(
			array_unique(
				array_merge(
					['type'],
					array_map('strval', array_keys(PropertyVocabularyTables::constraints())),
					array_map('strval', array_keys(PropertyVocabularyTables::modifiers())),
					array_map('strval', array_keys(PropertyVocabularyTables::passthrough()))
				)
			)
		);
	}//end vocabularyKeys()

	/**
	 * Whether a key is one of the prose keys carrying a language suffix.
	 *
	 * @param string $key The property key to look at.
	 *
	 * @return bool True when the key is a localised spelling of a prose modifier.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public static function isLocalisedKey(string $key): bool {
		$colon = strpos($key, ':');
		if ($colon === false) {
			return false;
		}

		$base = substr($key, 0, $colon);
		if (in_array($base, self::LOCALISED_KEYS, true) === false) {
			return false;
		}

		return preg_match(self::LANGUAGE_TAG_PATTERN, substr($key, ($colon + 1))) === 1;
	}//end isLocalisedKey()

	/**
	 * Refuse a property key the vocabulary does not hold.
	 *
	 * A key starting with `x-` is a vendor extension and passes through: that
	 * is the JSON Schema convention, and it is what lets an app annotate a
	 * property without waiting on a release here. Everything else has to be a
	 * type, a constraint, a modifier or a pass-through keyword.
	 *
	 * @param array $property The property definition to check.
	 * @param string $path The current path in the schema (for error messages).
	 *
	 * @throws PropertyVocabularyException When a key is outside the vocabulary.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	private function assertKeysAreInTheVocabulary(array $property, string $path): void {
		$errors = [];
		foreach (array_keys($property) as $key) {
			if ($this->isAcceptedKey(key: (string)$key) === false) {
				$errors[] = [
					'code' => 'property-vocabulary-unknown-key',
					'key' => (string)$key,
					'path' => $path,
					'message' => "Unknown property key '{$key}' at '$path'. It is not in the property vocabulary.",
				];
			}
		}

		$this->refuseUnknownKeys(errors: $errors, path: $path);
	}//end assertKeysAreInTheVocabulary()

	/**
	 * Whether a property key may stand: a vendor extension, a numeric key, a
	 * vocabulary key or a localised spelling of a prose key.
	 *
	 * @param string $key The property key.
	 *
	 * @return bool True when the key is accepted.
	 */
	private function isAcceptedKey(string $key): bool {
		if (str_starts_with($key, 'x-') === true || is_numeric($key) === true) {
			return true;
		}

		return in_array($key, self::vocabularyKeys(), true) === true || self::isLocalisedKey(key: $key) === true;
	}//end isAcceptedKey()

	/**
	 * Throw one refusal naming every unknown key, or nothing when there is none.
	 *
	 * @param array<int, array<string, string>> $errors The unknown-key errors.
	 * @param string                            $path   The current path in the schema.
	 *
	 * @throws PropertyVocabularyException When there is at least one unknown key.
	 *
	 * @return void
	 */
	private function refuseUnknownKeys(array $errors, string $path): void {
		if ($errors === []) {
			return;
		}

		$keys = implode(', ', array_map(static fn (array $error): string => $error['key'], $errors));
		throw new PropertyVocabularyException(
			"Unknown property key(s) '{$keys}' at '$path'. Read /api/schemas/property-vocabulary for the keys this layer accepts.",
			$errors
		);
	}//end refuseUnknownKeys()

	/**
	 * Validate a property definition against JSON Schema rules
	 *
	 * Every key on the property has to be one the vocabulary holds. A key
	 * nobody defines is a typo, and a typo that passes is a constraint that
	 * silently constrains nothing for as long as nobody counts. A property
	 * with oneOf is checked as the separate properties it lists.
	 *
	 * @param array $property The property definition to validate
	 * @param string $path The current path in the schema (for error messages)
	 *
	 * @throws Exception If the property definition is invalid
	 *
	 * @return true True if the property is valid
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function validateProperty(array $property, string $path = ''): bool {
		$this->assertKeysAreInTheVocabulary(property: $property, path: $path);
		$this->assertDeclarations(property: $property, path: $path);
		if (($property['oneOf'] ?? null) !== null) {
			return $this->validateProperties(properties: $property['oneOf'], path: $path . '/oneOf');
		}

		if (isset($property['type']) === false) {
			$this->assertTypeMayBeOmitted(property: $property, path: $path);
			return true;
		}

		$this->assertTypedShape(property: $property, path: $path);
		return true;
	}//end validateProperty()

	/**
	 * Check a typed property: its type, format, nested definitions, bounds and modifiers.
	 *
	 * A repeating group is an array of objects that somebody authors row by
	 * row, so the declaration has to hold together before any object is
	 * written against it. Checked here rather than at save time because a
	 * group whose members nobody declared is a schema mistake, and the schema
	 * author is the only person who can fix it.
	 *
	 * @param array  $property The typed property definition.
	 * @param string $path     The current path in the schema.
	 *
	 * @throws Exception When the type, format, nesting or bounds are invalid.
	 *
	 * @return void
	 */
	private function assertTypedShape(array $property, string $path): void {
		$this->assertKnownType(property: $property, path: $path);
		$this->assertKnownStringFormat(property: $property, path: $path);
		$this->repeatingGroups->validate(property: $property, path: $path);
		$this->validateNestedDefinitions(property: $property, path: $path);
		$this->assertNumericBounds(property: $property, path: $path);
		if ($property['type'] === 'file') {
			$this->fileOptions->validate(property: $property, path: $path);
		}

		$this->assertModifiers(property: $property, path: $path);
	}//end assertTypedShape()

	/**
	 * Check the modifiers of a typed property: enum and display flags, source language, onDelete and search profile.
	 *
	 * An unknown match type is refused here rather than ignored at query time:
	 * ignoring it leaves the property matching the way it did before, which
	 * looks exactly like the declaration working.
	 *
	 * @param array  $property The typed property definition.
	 * @param string $path     The current path in the schema.
	 *
	 * @throws Exception When a modifier is invalid.
	 *
	 * @return void
	 */
	private function assertModifiers(array $property, string $path): void {
		$this->assertModifierShapes(property: $property, path: $path);
		$this->deleteAndLanguage->assertSourceLanguage(property: $property, path: $path);
		$this->deleteAndLanguage->assertOnDelete(property: $property, path: $path);
		$this->validateSearchProfile(property: $property, path: $path);
	}//end assertModifiers()

	/**
	 * Check the annotations that declare their own shape: generated identifier,
	 * coded choice, reference filter, scope and source.
	 *
	 * A generated identifier is checked where every other property key is. The
	 * refusal extends PropertyVocabularyException, so every schema-save path
	 * already answers it as a 422 naming the property, and no controller had
	 * to learn about this annotation to do it.
	 *
	 * A choice property has to resolve to exactly one list of answers. Same
	 * reason, same place, same exception family: a field that offers nothing,
	 * or offers two different things, is not something a reader can tell apart
	 * from a field nobody has configured yet.
	 *
	 * A reference filter is checked here for the same reason: an annotation
	 * that is unusable is a picker that silently offers everything, and the
	 * author is present at save and nowhere near the picker later. The
	 * OPERANDS are checked where both schemas are in hand, because this method
	 * sees one property: `ReferenceFilterOperandGuard`, which
	 * `SchemasController::validateReferenceFilterOperands()` calls on create
	 * and on update.
	 *
	 * A scope that is accepted but not enforced is worse than no scope: the
	 * author believes the field is team-only BECAUSE the platform took the
	 * word. Refusing here is what keeps the published key honest.
	 *
	 * A source is checked because an `x-` key is accepted without this:
	 * assertKeysAreInTheVocabulary() skips every one of them, so
	 * `{"provider": 7}` would save cleanly and the consumer would read what it
	 * could and guess the rest.
	 *
	 * @param array  $property The property definition to check.
	 * @param string $path     The current path in the schema, for the message.
	 *
	 * @throws Exception When a declaration does not hold together.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `fromProperty()` and `assert()` are named constructors
	 *                                       and checks on value objects; a factory injected here
	 *                                       would answer one question and hold no state.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 * @spec openspec/changes/cross-app-semantic-references/specs/semantic-schema-references/spec.md
	 */
	private function assertDeclarations(array $property, string $path): void {
		GeneratedIdentifierDeclaration::fromProperty(property: $property, path: $path);
		CodedChoiceDeclaration::assert(property: $property, path: $path);
		ReferenceFilterDeclaration::fromProperty(property: $property, path: $path);
		ScopedPropertyDeclaration::assert(property: $property, path: $path);
		PropertySourceDeclaration::assert(property: $property, path: $path);
		ErrorMessagesDeclaration::assert(property: $property, path: $path);
		RequiredWhenDeclaration::fromProperty(property: $property, path: $path);
		PropertyTitles::assert(property: $property, path: $path);
		// Cross-app-semantic-references: a semantic type no resolver can match is refused at save.
		SemanticReferenceDeclaration::assert(property: $property, path: $path);
	}//end assertDeclarations()

	/**
	 * Refuse a property without a type at the top level, unless a `$ref` derives it.
	 *
	 * JSON Schema treats a schema with no `type` as "any type", and that is
	 * a real thing authors need: a CMMN sentry `value` is compared with loose
	 * equality against bool/string/int, must be an ARRAY for the in/notIn
	 * operators, and numeric for gt/lt. No single type is honest there.
	 *
	 * It stays required at the top level because those properties become
	 * COLUMNS: mapColumnTypeToSQL() takes a `string $type`, so a typeless
	 * top-level property is a TypeError during table creation. Nested
	 * properties are stored inside a JSON column and derive nothing.
	 * Depth is the discriminator: validateProperties() builds '/name' for a
	 * top-level property and appends for every level under it.
	 *
	 * @param array  $property The property definition without a type.
	 * @param string $path     The current path in the schema, for the message.
	 *
	 * @throws Exception When a top-level property has neither a type nor a `$ref`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	private function assertTypeMayBeOmitted(array $property, string $path): void {
		$isTopLevel = (substr_count($path, '/') <= 1);
		if ($isTopLevel === true && isset($property['$ref']) === false) {
			throw new Exception("Property at '$path' must have a 'type' field");
		}
	}//end assertTypeMayBeOmitted()

	/**
	 * Refuse a type outside the vocabulary.
	 *
	 * Union types arrive as arrays: they are rendered as JSON in the message
	 * instead of letting string interpolation emit "Array to string conversion".
	 *
	 * @param array  $property The property definition to check.
	 * @param string $path     The current path in the schema, for the message.
	 *
	 * @throws PropertyVocabularyException When the type is unknown.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	private function assertKnownType(array $property, string $path): void {
		if (in_array($property['type'], $this->validTypes) === true) {
			return;
		}

		$typeLabel = $this->labelOf(value: $property['type']);
		$this->refuseVocabulary(
			error: [
				'code' => 'property-vocabulary-unknown-type',
				'key' => $typeLabel,
				'path' => $path,
				'message' => "Invalid type '{$typeLabel}' at '$path'. Must be one of: " . implode(', ', $this->validTypes),
			]
		);
	}//end assertKnownType()

	/**
	 * Refuse a string format outside the allowlist.
	 *
	 * A format this allowlist accepts is one ValidateObject can actually
	 * enforce, so the two lists must agree. See `bsn` and `user` in
	 * $validStringFormats for what that costs when they drift apart.
	 *
	 * @param array  $property The property definition to check.
	 * @param string $path     The current path in the schema, for the message.
	 *
	 * @throws PropertyVocabularyException When a string property has an unknown format.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	private function assertKnownStringFormat(array $property, string $path): void {
		if ($this->hasUnknownStringFormat(property: $property) === false) {
			return;
		}

		$formatLabel = $this->labelOf(value: $property['format']);
		$this->refuseVocabulary(
			error: [
				'code' => 'property-vocabulary-unknown-format',
				'key' => $formatLabel,
				'path' => $path,
				'message' => "Invalid string format '{$formatLabel}' at '$path'. Must be one of: " . implode(', ', $this->validStringFormats),
			]
		);
	}//end assertKnownStringFormat()

	/**
	 * Whether a string property declares a format outside the allowlist.
	 *
	 * @param array $property The property definition.
	 *
	 * @return bool True when the format is declared and unknown.
	 */
	private function hasUnknownStringFormat(array $property): bool {
		return $property['type'] === 'string'
			&& ($property['format'] ?? null) !== null
			&& in_array($property['format'], $this->validStringFormats) === false;
	}//end hasUnknownStringFormat()

	/**
	 * A declared value as message text: a string as is, anything else as JSON.
	 *
	 * Union types arrive as arrays; rendering them as JSON avoids the
	 * "Array to string conversion" string interpolation would emit.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return string The label.
	 */
	private function labelOf(mixed $value): string {
		if (is_string($value) === true) {
			return $value;
		}

		return (string)json_encode($value);
	}//end labelOf()

	/**
	 * Throw a vocabulary refusal carrying the one error it describes.
	 *
	 * @param array<string, string> $error The error, with its code, key, path and message.
	 *
	 * @throws PropertyVocabularyException Always.
	 *
	 * @return void
	 */
	private function refuseVocabulary(array $error): void {
		throw new PropertyVocabularyException($error['message'], [$error]);
	}//end refuseVocabulary()

	/**
	 * Validate the items of an array and the properties of an object.
	 *
	 * Items that are a `$ref` are validated where the referenced schema lives.
	 *
	 * @param array  $property The property definition to check.
	 * @param string $path     The current path in the schema.
	 *
	 * @throws Exception When a nested definition is invalid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	private function validateNestedDefinitions(array $property, string $path): void {
		if ($property['type'] === 'array') {
			$this->validateItems(items: ($property['items'] ?? null), path: $path . '/items');
		}

		if ($property['type'] === 'object' && (($property['properties'] ?? null) !== null)) {
			$this->validateProperties(properties: $property['properties'], path: $path . '/properties');
		}
	}//end validateNestedDefinitions()

	/**
	 * Validate the items of an array, unless absent or a `$ref`.
	 *
	 * @param mixed  $items The declared items.
	 * @param string $path  The path of the items in the schema.
	 *
	 * @throws Exception When the items definition is invalid.
	 *
	 * @return void
	 */
	private function validateItems(mixed $items, string $path): void {
		if ($items !== null && isset($items['$ref']) === false) {
			$this->validateProperty(property: $items, path: $path);
		}
	}//end validateItems()

	/**
	 * Refuse a non-numeric minimum or maximum, or a minimum above the maximum, on a numeric type.
	 *
	 * @param array  $property The property definition to check.
	 * @param string $path     The current path in the schema, for the message.
	 *
	 * @throws Exception When a bound is not numeric or the bounds cross.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	private function assertNumericBounds(array $property, string $path): void {
		if (in_array($property['type'], ['number', 'integer'], true) === false) {
			return;
		}

		$this->assertBoundsAreNumeric(property: $property, path: $path);
		$minimum = ($property['minimum'] ?? null);
		$maximum = ($property['maximum'] ?? null);
		if ($minimum !== null && $maximum !== null && ($minimum > $maximum) === true) {
			throw new Exception("'minimum' cannot be greater than 'maximum' at '$path'");
		}
	}//end assertNumericBounds()

	/**
	 * Refuse a minimum or maximum that is present and not numeric, minimum first.
	 *
	 * @param array  $property The numeric property definition.
	 * @param string $path     The current path in the schema, for the message.
	 *
	 * @throws Exception When a bound is not numeric.
	 *
	 * @return void
	 */
	private function assertBoundsAreNumeric(array $property, string $path): void {
		foreach (['minimum', 'maximum'] as $bound) {
			if (($property[$bound] ?? null) !== null && is_numeric($property[$bound]) === false) {
				throw new Exception("'{$bound}' at '$path' must be numeric");
			}
		}
	}//end assertBoundsAreNumeric()

	/**
	 * Refuse an enum that is not a non-empty array, and a display flag that is not a boolean.
	 *
	 * @param array  $property The property definition to check.
	 * @param string $path     The current path in the schema, for the message.
	 *
	 * @throws Exception When the enum or a display flag has the wrong shape.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	private function assertModifierShapes(array $property, string $path): void {
		$enum = ($property['enum'] ?? null);
		if ($enum !== null && (is_array($enum) === false || empty($enum) === true)) {
			throw new Exception("'enum' at '$path' must be a non-empty array");
		}

		$this->assertDisplayFlags(property: $property, path: $path);
		$this->assertLengthBounds(property: $property, path: $path);
	}//end assertModifierShapes()

	/**
	 * Refuse a minLength or maxLength that is present and not a non-negative integer.
	 *
	 * A string property's maxLength sizes its database column, so only a whole
	 * number may be stored.
	 *
	 * @param array  $property The property definition.
	 * @param string $path     The current path in the schema, for the message.
	 *
	 * @throws Exception When a length bound is not a non-negative integer.
	 *
	 * @return void
	 */
	private function assertLengthBounds(array $property, string $path): void {
		foreach (['minLength', 'maxLength'] as $bound) {
			$value = ($property[$bound] ?? null);
			if ($value !== null && (is_int($value) === false || $value < 0)) {
				throw new Exception("'{$bound}' at '$path' must be a non-negative integer");
			}
		}
	}//end assertLengthBounds()

	/**
	 * Refuse a visible, hideOnCollection or hideOnForm flag that is present and not a boolean.
	 *
	 * @param array  $property The property definition.
	 * @param string $path     The current path in the schema, for the message.
	 *
	 * @throws Exception When a display flag is not a boolean.
	 *
	 * @return void
	 */
	private function assertDisplayFlags(array $property, string $path): void {
		foreach (['visible', 'hideOnCollection', 'hideOnForm'] as $flag) {
			if (($property[$flag] ?? null) !== null && is_bool($property[$flag]) === false) {
				throw new Exception("'{$flag}' at '$path' must be a boolean");
			}
		}
	}//end assertDisplayFlags()

	/**
	 * Refuse an unknown match type or input control, naming the property.
	 *
	 * @param array  $property The property definition to check.
	 * @param string $path     The current path in the schema, for the message.
	 *
	 * @phpstan-param array<string, mixed> $property
	 *
	 * @psalm-param array<string, mixed> $property
	 *
	 * @throws Exception When a declared value is outside its vocabulary.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function validateSearchProfile(array $property, string $path): void {
		foreach (self::CLOSED_MODIFIER_VALUES as $key => $allowed) {
			$declared = ($property[$key] ?? null);
			if ($declared !== null && $this->isAllowedValue(declared: $declared, allowed: $allowed) === false) {
				$rendered = json_encode($declared);
				$allowedList = implode(', ', $allowed);
				throw new Exception("Invalid {$key} {$rendered} at '$path'. Must be one of: {$allowedList}");
			}
		}
	}//end validateSearchProfile()

	/**
	 * Whether a declared closed-modifier value is a string in the allowed list, ignoring case and padding.
	 *
	 * @param mixed             $declared The declared value.
	 * @param array<int,string> $allowed  The allowed values.
	 *
	 * @return bool True when allowed.
	 */
	private function isAllowedValue(mixed $declared, array $allowed): bool {
		return is_string($declared) === true && in_array(strtolower(trim($declared)), $allowed, true) === true;
	}//end isAllowedValue()

	/**
	 * Validate an entire properties object
	 *
	 * @param array $properties The properties object to validate
	 * @param string $path The current path in the schema
	 *
	 * @throws Exception If any property definition is invalid
	 *
	 * @return true True if all properties are valid
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	#[\Override]
	public function validateProperties(array $properties, string $path = ''): bool {
		foreach ($properties as $propertyName => $property) {
			if (is_array($property) === false) {
				throw new Exception("Property '$propertyName' at '$path' must be an object");
			}

			$this->validateProperty(property: $property, path: $path . '/' . $propertyName);
		}

		if ($path === '') {
			$this->assertRequiredWhenFieldsDeclared(properties: $properties);
		}

		return true;
	}//end validateProperties()

	/**
	 * Refuse a required-when condition on a field the schema does not declare, or on the property itself.
	 *
	 * Only at the top level: a condition reads the object from its root, so
	 * the fields it may name are the schema's own properties, and only the
	 * call that holds all of them can tell whether one is missing.
	 *
	 * @param array<string, mixed> $properties The schema's top-level properties.
	 *
	 * @throws PropertyVocabularyException When a condition names an undeclared field or its own property.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `fromProperty()` is a named constructor on a value object.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function assertRequiredWhenFieldsDeclared(array $properties): void {
		$declared = array_map('strval', array_keys($properties));
		foreach ($properties as $propertyName => $property) {
			$declaration = RequiredWhenDeclaration::fromProperty(property: $property, path: '/' . $propertyName);
			$declaration?->assertFieldsDeclared(declared: $declared, property: (string)$propertyName, path: '/' . $propertyName);
		}
	}//end assertRequiredWhenFieldsDeclared()

}//end class
