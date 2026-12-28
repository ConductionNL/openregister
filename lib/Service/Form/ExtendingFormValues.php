<?php

/**
 * OpenRegister ExtendingFormValues
 *
 * Where a schema keeps the answers of the fields its extending form adds.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/form-answers-land-in-the-extending-array/specs/form-and-journey-registry/spec.md#requirement-a-form-field-may-answer-a-definition-of-an-extending-form
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCA\OpenRegister\Service\Schemas\ExtendingFormDeclarationInterface;

/**
 * Reads the `values` block of a schema's extending-form declaration.
 *
 * A schema whose property carries `x-openregister-extends-form` with
 * `values: {mode: array, arrayKey, nameKey, valueKey}` keeps the answers to
 * the definitions that form adds as `{name, value}` entries in one array
 * property (a case's `properties`, for instance). A published form that
 * writes into such a schema may therefore name a field that is no top-level
 * property: the answer lands as an entry in that array instead. Nothing here
 * knows which app declared it.
 *
 * @spec openspec/changes/form-answers-land-in-the-extending-array/specs/form-and-journey-registry/spec.md#requirement-a-form-field-may-answer-a-definition-of-an-extending-form
 */
final class ExtendingFormValues {

	/**
	 * The only storage mode this reads.
	 */
	public const MODE_ARRAY = 'array';

	/**
	 * The array property the entries live in.
	 *
	 * @var string
	 */
	public readonly string $arrayKey;

	/**
	 * The entry key that holds the definition name.
	 *
	 * @var string
	 */
	public readonly string $nameKey;

	/**
	 * The entry key that holds the answer.
	 *
	 * @var string
	 */
	public readonly string $valueKey;

	/**
	 * Whether the entry's value is declared a string.
	 *
	 * @var boolean
	 */
	private readonly bool $textValues;

	/**
	 * Build the reader from a schema's properties.
	 *
	 * Whether the answers are stored as text follows from the type the array's
	 * items declare for the value key.
	 *
	 * @param array{0: string, 1: string, 2: string} $keys       The array, name and value keys.
	 * @param array                                  $properties The schema's top-level properties.
	 */
	private function __construct(
		array $keys,
		private readonly array $properties,
	) {
		[$this->arrayKey, $this->nameKey, $this->valueKey] = $keys;
		$valueType        = ($properties[$this->arrayKey]['items']['properties'][$this->valueKey]['type'] ?? null);
		$this->textValues = ($valueType === 'string');
	}//end __construct()

	/**
	 * The reader for a schema, or null when no property declares an array of values.
	 *
	 * @param array<string, mixed> $properties The schema's top-level properties.
	 *
	 * @return self|null
	 */
	public static function fromProperties(array $properties): ?self {
		foreach ($properties as $property) {
			if (is_array($property) === false) {
				continue;
			}

			$values = ($property[ExtendingFormDeclarationInterface::ANNOTATION]['values'] ?? null);
			$reader = self::fromValues(values: $values, properties: $properties);
			if ($reader !== null) {
				return $reader;
			}
		}

		return null;
	}//end fromProperties()

	/**
	 * The reader for one `values` block, or null when it is not a usable array declaration.
	 *
	 * @param mixed                $values     The `values` block.
	 * @param array<string, mixed> $properties The schema's top-level properties.
	 *
	 * @return self|null
	 */
	private static function fromValues(mixed $values, array $properties): ?self {
		$keys = self::declaredKeys(values: $values);
		if ($keys === null || self::isArrayProperty(property: ($properties[$keys[0]] ?? null)) === false) {
			return null;
		}

		return new self(keys: $keys, properties: $properties);
	}//end fromValues()

	/**
	 * The array, name and value keys of an array-mode `values` block, or null when it declares none.
	 *
	 * @param mixed $values The `values` block.
	 *
	 * @return array{0: string, 1: string, 2: string}|null
	 */
	private static function declaredKeys(mixed $values): ?array {
		if (is_array($values) === false || ($values['mode'] ?? null) !== self::MODE_ARRAY) {
			return null;
		}

		$keys = self::namedKeys(values: $values);
		if (in_array('', [$keys[1], $keys[2]], true) === true) {
			return null;
		}

		return $keys;
	}//end declaredKeys()

	/**
	 * The array, name and value keys an array-mode declaration names; blank for one it leaves out.
	 *
	 * @param array<string, mixed> $values The declaration.
	 *
	 * @return array<int, string>
	 */
	private static function namedKeys(array $values): array {
		return [(string)($values['arrayKey'] ?? ''), (string)($values['nameKey'] ?? ''), (string)($values['valueKey'] ?? '')];
	}//end namedKeys()

	/**
	 * Whether a schema property is declared an array.
	 *
	 * @param mixed $property The property definition.
	 *
	 * @return bool
	 */
	private static function isArrayProperty(mixed $property): bool {
		return is_array($property) === true && ($property['type'] ?? null) === 'array';
	}//end isArrayProperty()

	/**
	 * Whether a form field naming this property may land as an entry.
	 *
	 * @param string $property The destination property a field names.
	 *
	 * @return bool
	 */
	public function accepts(string $property): bool {
		return $property !== ''
			&& array_key_exists($property, $this->properties) === false
			&& str_starts_with($property, '@') === false
			&& str_starts_with($property, '_') === false;
	}//end accepts()

	/**
	 * Move every answer that names no top-level property into the array.
	 *
	 * An entry already in the array under the same name gets the new value;
	 * other entries are kept as they are.
	 *
	 * @param array<string, mixed> $object The mapped object.
	 *
	 * @return array<string, mixed>
	 */
	public function fold(array $object): array {
		$entries = $this->entriesOf(object: $object);
		$moved   = false;
		foreach ($object as $name => $value) {
			if ($this->accepts(property: (string)$name) === false) {
				continue;
			}

			$entries = $this->withEntry(entries: $entries, answer: ['name' => (string)$name, 'value' => $value]);
			unset($object[$name]);
			$moved = true;
		}

		if ($moved === true) {
			$object[$this->arrayKey] = $entries;
		}

		return $object;
	}//end fold()

	/**
	 * The entries the object already carries.
	 *
	 * @param array<string, mixed> $object The mapped object.
	 *
	 * @return array<int, mixed>
	 */
	private function entriesOf(array $object): array {
		$entries = ($object[$this->arrayKey] ?? []);
		if (is_array($entries) === false) {
			return [];
		}

		return array_values($entries);
	}//end entriesOf()

	/**
	 * The entries with one answer set.
	 *
	 * @param array<int, mixed>                 $entries The entries so far.
	 * @param array{name: string, value: mixed} $answer  The definition name and the answer.
	 *
	 * @return array<int, mixed>
	 */
	private function withEntry(array $entries, array $answer): array {
		$name  = $answer['name'];
		$value = $this->stored(value: $answer['value']);
		foreach ($entries as $index => $entry) {
			if (is_array($entry) === true && ($entry[$this->nameKey] ?? null) === $name) {
				$entries[$index][$this->valueKey] = $value;
				return $entries;
			}
		}

		$entries[] = [$this->nameKey => $name, $this->valueKey => $value];

		return $entries;
	}//end withEntry()

	/**
	 * The answer as the entry declares it: text when the value is a string property.
	 *
	 * @param mixed $value The answer.
	 *
	 * @return mixed
	 */
	private function stored(mixed $value): mixed {
		if ($this->textValues === false || is_string($value) === true || $value === null) {
			return $value;
		}

		return self::asText(value: $value);
	}//end stored()

	/**
	 * A non-string answer as text: booleans as 'true'/'false', other scalars cast, the rest as JSON.
	 *
	 * @param mixed $value The answer, not a string and not null.
	 *
	 * @return string
	 */
	private static function asText(mixed $value): string {
		if ($value === true) {
			return 'true';
		}

		if ($value === false) {
			return 'false';
		}

		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return (string)json_encode($value);
	}//end asText()
}//end class
