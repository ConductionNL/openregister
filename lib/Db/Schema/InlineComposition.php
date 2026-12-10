<?php

/**
 * InlineComposition: the composition subschemas a schema declares inline, for the validator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

use OCA\OpenRegister\Db\SchemaMapper\ParentReference;
use stdClass;

/**
 * Picks the `allOf`, `oneOf` and `anyOf` entries a JSON Schema validator can enforce as written.
 *
 * An entry is either a reference to another schema (a scalar id, uuid or slug, or `{"$ref": "..."}`),
 * which SchemaComposition resolves into the schema itself, or an inline subschema such as
 * `{"if": ..., "then": ...}` or `{"required": [...]}`, which names no other schema and means
 * exactly what JSON Schema says it means. Only the inline ones are handed to the validator:
 *
 * - `allOf`: every inline entry, since each must hold on its own;
 * - `oneOf` and `anyOf`: the whole list, but only when every entry is inline. Dropping the
 *   references from such a list would change which options count, so a list that names another
 *   schema is left to SchemaComposition.
 *
 * @spec openspec/specs/object-validation/spec.md#requirement-a-schemas-inline-composition-subschemas-are-enforced
 */
final class InlineComposition {

	/**
	 * Keywords whose value is a list, so an empty array stays a list.
	 */
	private const LIST_KEYWORDS = ['required', 'enum', 'allOf', 'oneOf', 'anyOf', 'prefixItems', 'type', 'examples', 'dependentRequired'];

	/**
	 * The composition keywords to add to the validator's schema object.
	 *
	 * @param array<mixed>|null $allOf The schema's `allOf`.
	 * @param array<mixed>|null $oneOf The schema's `oneOf`.
	 * @param array<mixed>|null $anyOf The schema's `anyOf`.
	 *
	 * @return array<string, list<object>> Keyword => subschemas as JSON objects; absent keywords are left out.
	 *
	 * @spec openspec/specs/object-validation/spec.md#requirement-a-schemas-inline-composition-subschemas-are-enforced
	 */
	public function keywords(?array $allOf, ?array $oneOf, ?array $anyOf): array {
		$keywords = [
			'allOf' => $this->inlineEntries(entries: ($allOf ?? [])),
			'oneOf' => $this->wholeListWhenInline(entries: ($oneOf ?? [])),
			'anyOf' => $this->wholeListWhenInline(entries: ($anyOf ?? [])),
		];

		return array_filter($keywords, static fn (array $subschemas): bool => $subschemas !== []);
	}//end keywords()

	/**
	 * The inline subschemas of a list, as JSON objects.
	 *
	 * @param array<mixed> $entries The list.
	 *
	 * @return list<object>
	 */
	private function inlineEntries(array $entries): array {
		$inline = [];
		foreach ($entries as $entry) {
			if ($this->isInline(entry: $entry) === true) {
				$inline[] = $this->asObject(entry: $entry);
			}
		}

		return $inline;
	}//end inlineEntries()

	/**
	 * The whole list as JSON objects when every entry is inline, otherwise nothing.
	 *
	 * @param array<mixed> $entries The list.
	 *
	 * @return list<object>
	 */
	private function wholeListWhenInline(array $entries): array {
		$inline = $this->inlineEntries(entries: $entries);
		if (count($inline) !== count($entries)) {
			return [];
		}

		return $inline;
	}//end wholeListWhenInline()

	/**
	 * Whether an entry is an inline subschema rather than a reference to another schema.
	 *
	 * @param mixed $entry One entry.
	 *
	 * @return bool
	 */
	private function isInline(mixed $entry): bool {
		return is_array($entry) === true && $entry !== [] && (new ParentReference())->fromEntry(entry: $entry) === null;
	}//end isInline()

	/**
	 * A subschema as the validator reads it: JSON objects, not PHP arrays.
	 *
	 * A stored `"then": {}` comes back as an empty PHP array; it is a schema again here, while an
	 * empty `required` or `enum` stays a list.
	 *
	 * @param array<mixed> $entry The subschema.
	 *
	 * @return object
	 */
	private function asObject(array $entry): object {
		$object = new stdClass();
		foreach ($entry as $key => $value) {
			$object->{$key} = $this->asJsonValue(key: (string)$key, value: $value);
		}

		return $object;
	}//end asObject()

	/**
	 * One value of a subschema as JSON: a list stays a list, a map or an empty schema becomes an object.
	 *
	 * @param string $key   The keyword the value belongs to.
	 * @param mixed  $value The value.
	 *
	 * @return mixed
	 */
	private function asJsonValue(string $key, mixed $value): mixed {
		if (is_array($value) === false) {
			return $value;
		}

		if (array_is_list($value) === true && ($value !== [] || in_array($key, self::LIST_KEYWORDS, true) === true)) {
			return array_map(fn (mixed $item): mixed => $this->listItem(item: $item), $value);
		}

		return $this->asObject(entry: $value);
	}//end asJsonValue()

	/**
	 * One item of a list: a map becomes an object (a subschema), anything else stays as it is.
	 *
	 * @param mixed $item The item.
	 *
	 * @return mixed
	 */
	private function listItem(mixed $item): mixed {
		if (is_array($item) === true && array_is_list($item) === false) {
			return $this->asObject(entry: $item);
		}

		return $item;
	}//end listItem()
}//end class
