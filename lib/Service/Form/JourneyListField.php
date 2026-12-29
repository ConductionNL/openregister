<?php

/**
 * A list answer of a journey, as a step's `fields` declares it: whether it holds items, and the values an item field can take.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

/**
 * Reads one field declaration that a repeating write's `forEach` names.
 *
 * A list is a field declared as an object whose `type` or `widget` holds
 * items (`array`, `product-list`, `sub-objects`); a bare name says nothing
 * about its shape and is not one. The values an item field can take come from
 * the list's column of that key (`columns[].options`, buildiq's product list)
 * or from its item schema (`items.properties.<key>.enum`).
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 */
final class JourneyListField {

	/**
	 * The field types and widgets that hold a list of items.
	 */
	public const LIST_TYPES = ['array', 'product-list', 'sub-objects'];

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $declaration The field's declaration.
	 */
	public function __construct(
		public readonly array $declaration,
	) {
	}//end __construct()

	/**
	 * Whether the declaration holds items: its `type` or `widget` is one of LIST_TYPES.
	 *
	 * @return bool True for a list.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function holdsItems(): bool {
		return in_array($this->declaration['type'] ?? null, self::LIST_TYPES, true) === true
			|| in_array($this->declaration['widget'] ?? null, self::LIST_TYPES, true) === true;
	}//end holdsItems()

	/**
	 * The values an item field can take, as the list declares them; none when it declares none.
	 *
	 * @param string $itemField The item field.
	 *
	 * @return list<string> The values, without duplicates.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function valuesOf(string $itemField): array {
		$values = $this->columnOptions(itemField: $itemField);
		if ($values === []) {
			$values = $this->itemEnum(itemField: $itemField);
		}

		$out = [];
		foreach ($values as $value) {
			$text = self::optionText(value: $value);
			if ($text !== '') {
				$out[] = $text;
			}
		}

		return array_values(array_unique($out));
	}//end valuesOf()

	/**
	 * An option as text: a scalar as is, an option object by its value or id; empty when there is none.
	 *
	 * @param mixed $value The option.
	 *
	 * @return string The option's text, or the empty string.
	 */
	private static function optionText(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['value'] ?? $value['id'] ?? null);
		}

		if (is_scalar($value) === false) {
			return '';
		}

		return (string)$value;
	}//end optionText()

	/**
	 * The options of the list's column for an item field.
	 *
	 * @param string $itemField The item field.
	 *
	 * @return array<int|string, mixed> The options; empty without such a column.
	 */
	private function columnOptions(string $itemField): array {
		foreach ((array)($this->declaration['columns'] ?? []) as $column) {
			if ($this->hasOptionsFor(column: $column, itemField: $itemField) === true) {
				return $column['options'];
			}
		}

		return [];
	}//end columnOptions()

	/**
	 * Whether a column declaration is for the item field and lists options.
	 *
	 * @param mixed  $column    A column declaration.
	 * @param string $itemField The item field.
	 *
	 * @return bool
	 */
	private function hasOptionsFor(mixed $column, string $itemField): bool {
		return is_array($column) === true && ($column['key'] ?? null) === $itemField && is_array($column['options'] ?? null) === true;
	}//end hasOptionsFor()

	/**
	 * The enum of the list's item schema for an item field.
	 *
	 * @param string $itemField The item field.
	 *
	 * @return array<int|string, mixed> The enum; empty without one.
	 */
	private function itemEnum(string $itemField): array {
		$items      = (array)($this->declaration['items'] ?? []);
		$properties = (array)($items['properties'] ?? []);
		$property   = (array)($properties[$itemField] ?? []);

		return (array)($property['enum'] ?? []);
	}//end itemEnum()
}//end class
