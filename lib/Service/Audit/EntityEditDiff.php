<?php

/**
 * OpenRegister EntityEditDiff
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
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

namespace OCA\OpenRegister\Service\Audit;

/**
 * The changed paths between two serialised schemas, registers or organisations, as EntityEditAuditor writes them.
 *
 * Derived fields are skipped, `properties` is compared per property and keyword, the keyed fields per key,
 * and every other field as one value. Credentials are masked and long values bounded through AuditedValue.
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */
final class EntityEditDiff {

	/**
	 * Top-level fields the server derives on every save, and the version,
	 * which the row already carries as versionBefore and versionAfter.
	 */
	private const DERIVED = ['updated', 'created', 'facets', 'version'];

	/**
	 * Top-level fields diffed one level deeper.
	 */
	private const KEYED = ['configuration', 'authorization'];

	/**
	 * Masks credentials and bounds the size of a value written to the trail.
	 *
	 * @var AuditedValue
	 */
	private readonly AuditedValue $values;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->values = new AuditedValue();
	}//end __construct()

	/**
	 * The changed paths between two serialised entities.
	 *
	 * Pure, so the rule can be tested against a table.
	 *
	 * @param array<string, mixed> $old The entity before, serialised.
	 * @param array<string, mixed> $new The entity after, serialised.
	 *
	 * @return array<int, array{path: string, old: mixed, new: mixed}>
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
	 */
	public function diff(array $old, array $new): array {
		$fields = [];
		foreach ($this->keysOf(old: $old, new: $new) as $key) {
			if (in_array($key, self::DERIVED, true) === true) {
				continue;
			}

			$fields = array_merge($fields, $this->fieldChanges(key: $key, value: new EditedValue(before: ($old[$key] ?? null), after: ($new[$key] ?? null))));
		}

		return $fields;
	}//end diff()

	/**
	 * The changes to one top-level field: per property, per key of a keyed map, or the field as one value.
	 *
	 * @param string|int  $key   The field.
	 * @param EditedValue $value Its value before and after.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function fieldChanges(string|int $key, EditedValue $value): array {
		if ($key === 'properties') {
			return $this->propertyChanges(old: $value->before, new: $value->after);
		}

		if (in_array($key, self::KEYED, true) === true && $this->isMap(value: $value->before) === true && $this->isMap(value: $value->after) === true) {
			return $this->keyedChanges(prefix: (string)$key, value: $value);
		}

		return $this->change(path: (string)$key, value: $value);
	}//end fieldChanges()

	/**
	 * Per property and per keyword changes; a new or removed property is one entry.
	 *
	 * @param mixed $old The properties before.
	 * @param mixed $new The properties after.
	 *
	 * @return array<int, array{path: string, old: mixed, new: mixed}>
	 */
	private function propertyChanges(mixed $old, mixed $new): array {
		$old     = (array)($old ?? []);
		$new     = (array)($new ?? []);
		$changes = [];
		foreach ($this->keysOf(old: $old, new: $new) as $name) {
			$changes = array_merge(
				$changes,
				$this->oneProperty(path: 'properties.' . $name, value: new EditedValue(before: ($old[$name] ?? null), after: ($new[$name] ?? null)))
			);
		}

		return $changes;
	}//end propertyChanges()

	/**
	 * One property's changes: per keyword when it is a map on both sides, else the property as one value (added, removed or replaced).
	 *
	 * @param string      $path  The property's path.
	 * @param EditedValue $value The property before and after, null on a side where it is absent.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function oneProperty(string $path, EditedValue $value): array {
		if ($this->isMap(value: $value->before) === true && $this->isMap(value: $value->after) === true) {
			return $this->keyedChanges(prefix: $path, value: $value);
		}

		return $this->change(path: $path, value: $value);
	}//end oneProperty()

	/**
	 * Per key changes under a prefix.
	 *
	 * @param string      $prefix The path so far.
	 * @param EditedValue $value  The map before and after.
	 *
	 * @return array<int, array{path: string, old: mixed, new: mixed}>
	 */
	private function keyedChanges(string $prefix, EditedValue $value): array {
		$changes = [];
		foreach ($this->keysOf(old: (array)$value->before, new: (array)$value->after) as $key) {
			$changes = array_merge($changes, $this->change(path: $prefix . '.' . $key, value: $value->at(key: $key)));
		}

		return $changes;
	}//end keyedChanges()

	/**
	 * One entry when the values differ, none when they are the same.
	 *
	 * @param string      $path  The path.
	 * @param EditedValue $value The value before and after.
	 *
	 * @return array<int, array{path: string, old: mixed, new: mixed}>
	 */
	private function change(string $path, EditedValue $value): array {
		if ($this->same(a: $value->before, b: $value->after) === true) {
			return [];
		}

		if ($this->values->namesCredential(path: $path) === true) {
			$masked = ['old' => $this->values->maskIfPresent(value: $value->before), 'new' => $this->values->maskIfPresent(value: $value->after)];

			return [['path' => $path] + $masked];
		}

		return [['path' => $path, 'old' => $this->values->stored(value: $value->before), 'new' => $this->values->stored(value: $value->after)]];
	}//end change()

	/**
	 * Loose for scalars ("1" equals 1), strict otherwise, key order ignored in maps.
	 *
	 * @param mixed $a One value.
	 * @param mixed $b The other.
	 *
	 * @return bool
	 */
	private function same(mixed $a, mixed $b): bool {
		if (is_scalar($a) === true && is_scalar($b) === true) {
			return ((string)$a === (string)$b);
		}

		return $this->canonical(value: $a) === $this->canonical(value: $b);
	}//end same()

	/**
	 * The value with every map's keys sorted.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private function canonical(mixed $value): mixed {
		if (is_array($value) === false) {
			return $value;
		}

		if (array_is_list($value) === false) {
			ksort($value);
		}

		return array_map(fn (mixed $inner): mixed => $this->canonical(value: $inner), $value);
	}//end canonical()

	/**
	 * Whether a value is a map (an array with string keys, or empty).
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isMap(mixed $value): bool {
		return is_array($value) === true && ($value === [] || array_is_list($value) === false);
	}//end isMap()

	/**
	 * The keys of both maps, old order first.
	 *
	 * @param array<string, mixed> $old One map.
	 * @param array<string, mixed> $new The other.
	 *
	 * @return array<int, string|int>
	 */
	private function keysOf(array $old, array $new): array {
		return array_values(array_unique(array_merge(array_keys($old), array_keys($new)), SORT_REGULAR));
	}//end keysOf()
}//end class
