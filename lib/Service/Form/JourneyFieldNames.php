<?php

/**
 * Reads the field names of a journey's field entries and write mappings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

/**
 * A field entry is named by the string itself or by the first non-empty `field`, `key` or `name`
 * of its map. A write's mapping names its fields the same way, except that a repeating write's
 * `item.<key>` fields are read from each item of its list answer and are not answers of their own.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */
final class JourneyFieldNames {

	/**
	 * A field entry's name: the string itself, or its `field`, `key` or `name`.
	 *
	 * @param mixed $field The entry.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 *
	 * @return string|null The name, or null when it has none.
	 */
	public function nameOf(mixed $field): ?string {
		if (is_string($field) === true) {
			return $field;
		}

		if (is_array($field) === false) {
			return null;
		}

		return $this->firstNamingKey(field: $field);
	}//end nameOf()

	/**
	 * A field map's name: its first non-empty `field`, `key` or `name`.
	 *
	 * @param array<string, mixed> $field The entry.
	 *
	 * @return string|null The name, or null when it has none.
	 */
	private function firstNamingKey(array $field): ?string {
		foreach (['field', 'key', 'name'] as $key) {
			$name = $this->nonEmptyString(value: $field[$key] ?? null);
			if ($name !== null) {
				return $name;
			}
		}

		return null;
	}//end firstNamingKey()

	/**
	 * The field names a write's mapping reads, without a repeating write's item fields.
	 *
	 * @param array<string, mixed> $write The write.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 *
	 * @return list<string|null> The names; null for a nameless entry.
	 */
	public function ofWrite(array $write): array {
		$repeats = is_string($write['forEach'] ?? null) === true && trim($write['forEach']) !== '';
		$names   = [];
		foreach ((array)(($write['mapping'] ?? [])['fields'] ?? []) as $field) {
			$name = $this->nameOf(field: $field);
			if ($repeats === true && $this->isItemField(name: $name) === true) {
				// An item's own field, read from the list answer, not asked.
				continue;
			}

			$names[] = $name;
		}

		return $names;
	}//end ofWrite()

	/**
	 * Whether a field name addresses a list item's own field (`item.<key>`).
	 *
	 * @param string|null $name The field name.
	 *
	 * @return bool True for an item field.
	 */
	private function isItemField(?string $name): bool {
		return $name !== null && str_starts_with($name, JourneyDefinition::ITEM_PREFIX) === true;
	}//end isItemField()

	/**
	 * The value when it is a non-empty string, otherwise null.
	 *
	 * @param mixed $value The value.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 *
	 * @return string|null The string.
	 */
	public function nonEmptyString(mixed $value): ?string {
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end nonEmptyString()
}//end class
