<?php

/**
 * The field-level difference between two states of one object.
 *
 * Takes the object data of two versions (a historical version rebuilt from
 * the audit trail, the published object, or a draft applied to it) and
 * answers the fields whose value differs, each with its old and new value.
 * A field that names another object (a relation) is answered with the
 * referenced id and a human-readable `display` name on each side, so a reader
 * sees "Jan de Vries → Piet Jansen" rather than two uuids.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * Compares two versions of an object field by field.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
 */
final class VersionDiff {

	/**
	 * The relation fields, and how a referenced id is named.
	 *
	 * @param list<string>                $relations The names of the fields that reference other objects.
	 * @param callable(string): ?string   $display   The display name of a referenced object id, or null when unknown.
	 */
	public function __construct(
		private readonly array $relations,
		private readonly mixed $display,
	) {
	}//end __construct()

	/**
	 * The fields that differ between two versions, with their old and new values.
	 *
	 * @param array<string, mixed> $old The object data of the older version.
	 * @param array<string, mixed> $new The object data of the newer version.
	 *
	 * @return array<string, array{old: mixed, new: mixed}> The changed fields, by name, in the order they first appear.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
	 */
	public function changes(array $old, array $new): array {
		$changes = [];
		foreach (array_keys($old + $new) as $field) {
			$before = ($old[$field] ?? null);
			$after  = ($new[$field] ?? null);
			if ($before !== $after) {
				$changes[$field] = $this->sides(field: (string) $field, values: [$before, $after]);
			}
		}

		return $changes;
	}//end changes()

	/**
	 * Every field of two versions, the unchanged ones marked `changed: false`.
	 *
	 * @param array<string, mixed> $old The object data of the older version.
	 * @param array<string, mixed> $new The object data of the newer version.
	 *
	 * @return array<string, array<string, mixed>> Every field, by name.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
	 */
	public function withUnchanged(array $old, array $new): array {
		$all = [];
		foreach (array_keys($old + $new) as $field) {
			$value       = ($new[$field] ?? null);
			$all[$field] = ($this->sides(field: (string) $field, values: [$value, $value]) + ['changed' => false]);
		}

		return array_replace($all, $this->changes(old: $old, new: $new));
	}//end withUnchanged()

	/**
	 * The old and new side of one field, a relation as its id and display name.
	 *
	 * @param string                 $field  The field name.
	 * @param array{0: mixed, 1: mixed} $values The old and the new value.
	 *
	 * @return array{old: mixed, new: mixed} The two sides.
	 */
	private function sides(string $field, array $values): array {
		if (in_array($field, $this->relations, true) === false) {
			return ['old' => $values[0], 'new' => $values[1]];
		}

		return ['old' => $this->reference(value: $values[0]), 'new' => $this->reference(value: $values[1])];
	}//end sides()

	/**
	 * A relation value as the referenced id and its display name.
	 *
	 * @param mixed $value The stored value: an id, an object with an `id` or `uuid`, or a list of those.
	 *
	 * @return mixed The reference, a list of references, or null for no reference.
	 */
	private function reference(mixed $value): mixed {
		if (is_array($value) === true && array_is_list($value) === true) {
			return array_map(fn (mixed $item): mixed => $this->reference(value: $item), $value);
		}

		$id = self::idOf(value: $value);
		if ($id === null) {
			return $value;
		}

		return ['id' => $id, 'display' => ($this->display)($id)];
	}//end reference()

	/**
	 * The referenced id a relation value holds.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string|null The id, or null when the value holds none.
	 */
	private static function idOf(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? $value['uuid'] ?? null);
		}

		if (is_int($value) === true) {
			return (string) $value;
		}

		return self::nonEmptyString(value: $value);
	}//end idOf()

	/**
	 * A value when it is a non-empty string, else null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The string, or null.
	 */
	private static function nonEmptyString(mixed $value): ?string {
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end nonEmptyString()
}//end class
