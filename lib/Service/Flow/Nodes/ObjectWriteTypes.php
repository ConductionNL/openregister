<?php

/**
 * Casts a templated object-write payload to the target schema's declared scalar types.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-write-templates-nested-fields/specs/flow-object-write-node/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

/**
 * A placeholder renders whatever the item holds, and items often hold text:
 * a form answer "8" for a house number, "true" from a query string. The schema
 * says what the property is, so the write casts text to that type when the
 * text says exactly that value. Anything else is left alone, so the save's own
 * validation still refuses a value that is genuinely wrong ("acht" stays text).
 */
final class ObjectWriteTypes {

	/**
	 * Cast every value of a payload whose schema property declares a scalar type.
	 *
	 * Recurses into object properties that declare their own `properties`.
	 * Keys the schema does not declare pass through unchanged.
	 *
	 * @param array<mixed, mixed> $payload    The payload.
	 * @param array<mixed, mixed> $properties The schema's (or nested object's) property definitions.
	 *
	 * @return array<mixed, mixed> The payload, cast.
	 *
	 * @spec openspec/changes/object-write-templates-nested-fields/specs/flow-object-write-node/spec.md
	 */
	public static function cast(array $payload, array $properties): array {
		foreach ($payload as $key => $value) {
			$definition = ($properties[$key] ?? null);
			if (is_array($definition) === false) {
				continue;
			}

			$payload[$key] = self::castValue(value: $value, definition: $definition);
		}

		return $payload;
	}//end cast()

	/**
	 * Cast one value to its definition's type, when that is lossless.
	 *
	 * @param mixed               $value      The value.
	 * @param array<mixed, mixed> $definition The property definition.
	 *
	 * @return mixed The value, cast or unchanged.
	 */
	private static function castValue(mixed $value, array $definition): mixed {
		if (is_array($value) === true) {
			return self::castArray(value: $value, definition: $definition);
		}

		if (is_string($value) === false) {
			return $value;
		}

		$type = self::scalarType(definition: $definition);
		$text = trim($value);
		return match ($type) {
			'integer' => self::toInteger(text: $text, original: $value),
			'number'  => self::toNumber(text: $text, original: $value),
			'boolean' => self::toBoolean(text: $text, original: $value),
			default   => $value,
		};
	}//end castValue()

	/**
	 * An array value: an object with declared properties is cast field by field, anything else is kept.
	 *
	 * @param array<mixed>         $value      The value.
	 * @param array<string, mixed> $definition The property's definition.
	 *
	 * @return array<mixed> The value, cast where the definition says how.
	 */
	private static function castArray(array $value, array $definition): array {
		if (self::scalarType(definition: $definition) === 'object' && is_array($definition['properties'] ?? null) === true) {
			return self::cast(payload: $value, properties: $definition['properties']);
		}

		return $value;
	}//end castArray()

	/**
	 * The definition's single type; for `["integer", "null"]` the non-null one.
	 *
	 * @param array<mixed, mixed> $definition The property definition.
	 *
	 * @return string The type, or '' when there is none or more than one.
	 */
	private static function scalarType(array $definition): string {
		$type = ($definition['type'] ?? '');
		if (is_array($type) === true) {
			$type = array_values(array_filter($type, static fn ($one): bool => $one !== 'null'));
			if (count($type) !== 1) {
				return '';
			}

			$type = $type[0];
		}

		if (is_string($type) === false) {
			return '';
		}

		return $type;
	}//end scalarType()

	/**
	 * Text that is exactly a whole number, as an integer.
	 *
	 * @param string $text     The trimmed text.
	 * @param string $original The value as given.
	 *
	 * @return int|string The integer, or the original text.
	 */
	private static function toInteger(string $text, string $original): int|string {
		// The round trip refuses a number too large for an int; leading zeros ("08") are fine.
		if (preg_match('/^-?[0-9]+$/', $text) === 1
			&& (string)(int)$text === preg_replace('/^(-?)0+(?=[0-9])/', '$1', $text)
		) {
			return (int)$text;
		}

		return $original;
	}//end toInteger()

	/**
	 * Text that is exactly a decimal number, as an int or float.
	 *
	 * @param string $text     The trimmed text.
	 * @param string $original The value as given.
	 *
	 * @return int|float|string The number, or the original text.
	 */
	private static function toNumber(string $text, string $original): int|float|string {
		if (preg_match('/^-?[0-9]+(\.[0-9]+)?$/', $text) !== 1) {
			return $original;
		}

		if (str_contains($text, '.') === true) {
			return (float)$text;
		}

		return self::toInteger(text: $text, original: $original);
	}//end toNumber()

	/**
	 * The text "true" or "false", in any case, as a boolean.
	 *
	 * @param string $text     The trimmed text.
	 * @param string $original The value as given.
	 *
	 * @return bool|string The boolean, or the original text.
	 */
	private static function toBoolean(string $text, string $original): bool|string {
		return match (strtolower($text)) {
			'true'  => true,
			'false' => false,
			default => $original,
		};
	}//end toBoolean()
}//end class
