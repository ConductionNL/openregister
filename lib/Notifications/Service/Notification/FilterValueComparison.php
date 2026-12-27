<?php

/**
 * FilterValueComparison: compare a filter value with an object value as one JSON Schema type.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-09-notification-created-filter-type-aware-comparison/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

/**
 * The type-aware comparison of a notification filter clause (#12241).
 *
 * Both sides are read as the field's declared type: a string reads a missing
 * or null value as '', a number compares numerically and a boolean as a
 * boolean. A value that cannot be read as the type is compared as text.
 *
 * @spec openspec/changes/archive/2026-12-09-notification-created-filter-type-aware-comparison/tasks.md#task-2.1
 */
final class FilterValueComparison {

	/**
	 * The declared JSON Schema type of each property in a schema's `properties`.
	 *
	 * @param array<mixed> $properties The schema's properties.
	 *
	 * @return array<string, string> Property name to its `type`, when it declares one as a string.
	 *
	 * @spec openspec/changes/archive/2026-12-09-notification-created-filter-type-aware-comparison/tasks.md#task-2.1
	 */
	public function declaredTypes(array $properties): array {
		$types = [];
		foreach ($properties as $name => $property) {
			if (is_array($property) === true && is_string($property['type'] ?? null) === true) {
				$types[(string)$name] = $property['type'];
			}
		}

		return $types;
	}//end declaredTypes()

	/**
	 * The JSON Schema type a filter value stands for when the field declares none.
	 *
	 * @param mixed $value The filter value.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-09-notification-created-filter-type-aware-comparison/tasks.md#task-2.1
	 */
	public function typeOf(mixed $value): string {
		return match (true) {
			is_bool($value) === true => 'boolean',
			is_int($value) === true, is_float($value) === true => 'number',
			default => 'string',
		};
	}//end typeOf()

	/**
	 * Whether two values are equal as the given JSON Schema type.
	 *
	 * @param mixed  $actual   The object's value.
	 * @param mixed  $expected The filter's value.
	 * @param string $type     The type to compare as.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-09-notification-created-filter-type-aware-comparison/tasks.md#task-2.1
	 */
	public function same(mixed $actual, mixed $expected, string $type): bool {
		$typed = match ($type) {
			'integer', 'number' => self::numericSame(actual: $actual, expected: $expected),
			'boolean' => self::booleanSame(actual: $actual, expected: $expected),
			default => null,
		};

		return $typed ?? (self::text(value: $actual) === self::text(value: $expected));
	}//end same()

	/**
	 * Whether two numbers are equal, or null when either is not numeric.
	 *
	 * @param mixed $actual   The value found.
	 * @param mixed $expected The value asked for.
	 *
	 * @return bool|null The comparison, or null to compare them as text.
	 */
	private static function numericSame(mixed $actual, mixed $expected): ?bool {
		if (is_numeric($actual) === true && is_numeric($expected) === true) {
			return (float) $actual === (float) $expected;
		}

		return null;
	}//end numericSame()

	/**
	 * Whether two booleans are equal, or null when either is not a boolean.
	 *
	 * @param mixed $actual   The value found.
	 * @param mixed $expected The value asked for.
	 *
	 * @return bool|null The comparison, or null to compare them as text.
	 */
	private static function booleanSame(mixed $actual, mixed $expected): ?bool {
		$left  = self::booleanOf(value: $actual);
		$right = self::booleanOf(value: $expected);
		if ($left !== null && $right !== null) {
			return $left === $right;
		}

		return null;
	}//end booleanSame()

	/**
	 * A value read as a boolean, or null when it is not one.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool|null
	 */
	private static function booleanOf(mixed $value): ?bool {
		if (is_bool($value) === true) {
			return $value;
		}

		if (is_scalar($value) === false) {
			return null;
		}

		return match (strtolower(trim((string) $value))) {
			'1', 'true' => true,
			'0', 'false' => false,
			default => null,
		};
	}//end booleanOf()

	/**
	 * A scalar as text; anything else (null, an array) as ''.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function text(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string) $value;
		}

		return '';
	}//end text()
}//end class
