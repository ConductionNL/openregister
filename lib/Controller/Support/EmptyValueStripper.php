<?php

/**
 * OpenRegister empty value stripper
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

/**
 * Strips empty values from API responses.
 *
 * Null, empty strings and empty arrays go; 0, false and "0" stay. Scalars
 * inside a list stay as they are, so a list keeps its positions. One empty
 * value stays: an object's `@self.files`, which is always an array, `[]` when
 * the object has no files (opt-in-files-extend).
 *
 * @spec openspec/specs/object-interactions/spec.md
 * @spec openspec/specs/files-render-extension/spec.md
 */
final class EmptyValueStripper {

	/**
	 * Hold the top-level properties whose empty array stays.
	 *
	 * @param array<int, string> $keepEmptyArrays Names of schema properties of type array.
	 *
	 * @return void
	 */
	public function __construct(private readonly array $keepEmptyArrays = []) {
	}//end __construct()

	/**
	 * The names of the properties a schema declares as arrays.
	 *
	 * An empty array is a real value for these: a required array property that
	 * reads back without its key fails validation when the body is saved again.
	 *
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return array<int, string> The names of the array properties.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function arrayPropertyNames(array $properties): array {
		$names = [];
		foreach ($properties as $name => $definition) {
			if (is_array($definition) === true && ($definition['type'] ?? null) === 'array') {
				$names[] = (string) $name;
			}
		}

		return $names;
	}//end arrayPropertyNames()

	/**
	 * A stripper that keeps an empty array of every property these schema properties declare as an array.
	 *
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function keepingArraysOf(array $properties): self {
		return new self(keepEmptyArrays: $this->arrayPropertyNames(properties: $properties));
	}//end keepingArraysOf()

	/**
	 * An array without its empty values, at every depth.
	 *
	 * @param array $data The array.
	 *
	 * @return array The array without empty values.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function stripped(array $data): array {
		$result = [];
		foreach ($data as $key => $value) {
			$kept = $this->strippedEntry(key: $key, value: $value);
			if (in_array($kept, [null, '', []], true) === false || $this->keepsEmptyArray(key: $key, value: $value) === true) {
				$result[$key] = $kept;
			}
		}

		return $result;
	}//end stripped()

	/**
	 * One entry stripped; `@self` keeps an empty `files` list when the caller asked for files.
	 *
	 * @param int|string $key   The key at this level.
	 * @param mixed      $value The value as given.
	 *
	 * @return mixed The stripped value.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function strippedEntry(int|string $key, mixed $value): mixed {
		$kept = $this->strippedValue(value: $value);
		if ($key === '@self' && is_array($value) === true) {
			$kept = self::withEmptyFiles(block: $value, kept: $kept);
		}

		return $kept;
	}//end strippedEntry()

	/**
	 * Whether an empty array stays because the schema declares the property as an array (#17740). An empty array
	 * strips to an empty array, so the value as given decides.
	 *
	 * @param int|string $key   The key at this level.
	 * @param mixed      $value The value as given.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function keepsEmptyArray(int|string $key, mixed $value): bool {
		return $value === [] && in_array((string) $key, $this->keepEmptyArrays, true) === true;
	}//end keepsEmptyArray()

	/**
	 * A stripped `@self` that keeps `files` as `[]` when the object has no files.
	 *
	 * @param array $block The `@self` block before stripping.
	 * @param mixed $kept The `@self` block after stripping.
	 *
	 * @return mixed The stripped block, with `files: []` put back.
	 */
	private static function withEmptyFiles(array $block, mixed $kept): mixed {
		if (($block['files'] ?? null) !== [] || is_array($kept) === false) {
			return $kept;
		}

		$kept['files'] = [];
		return $kept;
	}//end withEmptyFiles()

	/**
	 * Result rows without their empty values; a row that serializes is serialized first.
	 *
	 * @param array $results The rows.
	 *
	 * @return array The rows.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function strippedRows(array $results): array {
		return array_map(fn (mixed $row): mixed => $this->strippedRow(row: $row), $results);
	}//end strippedRows()

	/**
	 * One value of an array, stripped when it is an array.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed The stripped value.
	 */
	private function strippedValue(mixed $value): mixed {
		if (is_array($value) === false) {
			return $value;
		}

		if (array_is_list($value) === false) {
			return (new self())->stripped(data: $value);
		}

		return array_map(fn (mixed $item): mixed => $this->strippedListItem(item: $item), $value);
	}//end strippedValue()

	/**
	 * One item of a list: only arrays are stripped.
	 *
	 * @param mixed $item The item.
	 *
	 * @return mixed The item.
	 */
	private function strippedListItem(mixed $item): mixed {
		if (is_array($item) === true) {
			return (new self())->stripped(data: $item);
		}

		return $item;
	}//end strippedListItem()

	/**
	 * One result row.
	 *
	 * @param mixed $row An array, or an object that may serialize.
	 *
	 * @return mixed The stripped row, or the row when it does not serialize to an array.
	 */
	private function strippedRow(mixed $row): mixed {
		if (is_array($row) === false
			&& method_exists(object_or_class: $row, method: 'jsonSerialize') === true
		) {
			$row = $row->jsonSerialize();
		}

		// A row's top level is the object's own properties, so the schema's empty arrays stay there (#17740).
		if (is_array($row) === true) {
			return $this->stripped(data: $row);
		}

		return $row;
	}//end strippedRow()
}//end class
