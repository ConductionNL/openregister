<?php

/**
 * JourneyFieldNames: reads the field names out of a journey's field entries and write mappings.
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
 * Names a journey's field entries: a bare name, or a map carrying `field`, `key` or `name`.
 *
 * Split off JourneyDefinition so the definition keeps to its steps and
 * branching; the definition builds one of these and asks it for every name.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */
final class JourneyFieldNames {

	/**
	 * The prefix a repeating write's mapping reads an item's own field with: `item.<key>`.
	 *
	 * @var string
	 */
	public const ITEM_PREFIX = 'item.';

	/**
	 * The value when it is a non-empty string, otherwise null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The string.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function nonEmptyString(mixed $value): ?string {
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end nonEmptyString()

	/**
	 * A field entry's name: the string itself, or its `field`, `key` or `name`.
	 *
	 * @param mixed $field The entry.
	 *
	 * @return string|null The name, or null when it has none.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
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
	 * The field names a write's mapping reads, without a repeating write's item fields.
	 *
	 * @param array<string, mixed> $write The write.
	 *
	 * @return list<string|null> The names; null for a nameless entry.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function writeFieldNames(array $write): array {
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
	}//end writeFieldNames()

	/**
	 * Whether a field name addresses a list item's own field (`item.<key>`).
	 *
	 * @param string|null $name The field name.
	 *
	 * @return bool True for an item field.
	 */
	private function isItemField(?string $name): bool {
		return $name !== null && str_starts_with($name, self::ITEM_PREFIX) === true;
	}//end isItemField()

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
}//end class
