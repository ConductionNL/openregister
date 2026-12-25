<?php

/**
 * OpenRegister FlowRunSharedValues
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\FlowRun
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

namespace OCA\OpenRegister\Db\FlowRun;

/**
 * Lets the items on a place share one copy of each large value they hold alike.
 *
 * An explode step that keeps its source record gives every item the same
 * record fields. In memory they share one copy, but the run's `placeItems`
 * column is JSON, and decoding it gives every item its own copy: 57 items of a
 * 700 KB record become 40 MB. This walks the decoded items once and points
 * every equal large field value at the first one, so PHP keeps it once again.
 * Values and item shape are unchanged; only the memory behind them is shared.
 *
 * @spec openspec/changes/flow-explode-shared-record/specs/flow-engine/spec.md
 */
final class FlowRunSharedValues {

	/**
	 * Strings shorter than this are not worth hashing; arrays always are.
	 */
	public const MIN_STRING_BYTES = 1024;

	/**
	 * The key the stored column keeps shared values under, beside the places.
	 */
	public const STORE_KEY = '@sharedValues';

	/**
	 * The key of the marker that stands in a record field for a stored shared value.
	 */
	public const MARKER = '@sharedValue';

	/**
	 * The per-place items as the column stores them: a value two or more items hold alike, once.
	 *
	 * Every such field becomes a marker naming the value under {@see STORE_KEY}.
	 * Without values held alike the items come back unchanged.
	 *
	 * @param array<string, mixed> $placeItems The items per place.
	 *
	 * @return array<string, mixed> The items to store.
	 *
	 * @spec openspec/changes/flow-explode-shared-record/specs/flow-engine/spec.md
	 */
	public function packed(array $placeItems): array {
		$store = $this->repeated(placeItems: $placeItems);
		if ($store === []) {
			return $placeItems;
		}

		foreach ($this->fields(placeItems: $placeItems) as [$place, $index, $field, $value]) {
			$key = $this->keyOf(value: $value);
			if ($this->isStored(store: $store, key: $key, value: $value) === true) {
				$placeItems[$place][$index]['json'][$field] = [self::MARKER => $key];
			}
		}

		return [self::STORE_KEY => $store] + $placeItems;
	}//end packed()

	/**
	 * The per-place items as {@see packed()} stored them, each marker replaced by its value.
	 *
	 * @param array<string, mixed> $placeItems The stored items per place.
	 *
	 * @return array<string, mixed> The items.
	 *
	 * @spec openspec/changes/flow-explode-shared-record/specs/flow-engine/spec.md
	 */
	public function unpacked(array $placeItems): array {
		$store = ($placeItems[self::STORE_KEY] ?? null);
		if (is_array($store) === false) {
			return $placeItems;
		}

		unset($placeItems[self::STORE_KEY]);
		foreach ($this->fields(placeItems: $placeItems) as [$place, $index, $field, $value]) {
			$key = $this->markerKey(value: $value);
			if ($key !== null && array_key_exists($key, $store) === true) {
				$placeItems[$place][$index]['json'][$field] = $store[$key];
			}
		}

		return $placeItems;
	}//end unpacked()

	/**
	 * The per-place items with equal large `json` field values sharing one copy.
	 *
	 * @param array<string, mixed> $placeItems The items per place.
	 *
	 * @return array<string, mixed> The same items.
	 *
	 * @spec openspec/changes/flow-explode-shared-record/specs/flow-engine/spec.md
	 */
	public function shared(array $placeItems): array {
		$seen = [];
		foreach ($this->fields(placeItems: $placeItems) as [$place, $index, $field, $value]) {
			$key = $this->keyOf(value: $value);
			if ($this->isStored(store: $seen, key: $key, value: $value) === true) {
				$placeItems[$place][$index]['json'][$field] = $seen[$key];
				continue;
			}

			if ($key !== null) {
				$seen[$key] ??= $value;
			}
		}

		return $placeItems;
	}//end shared()

	/**
	 * The large values that two or more record fields hold alike, by key.
	 *
	 * @param array<string, mixed> $placeItems The items per place.
	 *
	 * @return array<string, mixed> The values.
	 */
	private function repeated(array $placeItems): array {
		$first = [];
		$store = [];
		foreach ($this->fields(placeItems: $placeItems) as [, , , $value]) {
			$key = $this->keyOf(value: $value);
			if ($key !== null && array_key_exists($key, $first) === true && $first[$key] === $value) {
				$store[$key] = $value;
			}

			if ($key !== null) {
				$first[$key] ??= $value;
			}
		}

		return $store;
	}//end repeated()

	/**
	 * Whether a value is the one kept under its key.
	 *
	 * @param array<string, mixed> $store The values by key.
	 * @param string|null          $key   The value's key; null for a value not worth sharing.
	 * @param mixed                $value The value.
	 *
	 * @return bool True when the store holds an equal value under the key.
	 */
	private function isStored(array $store, ?string $key, mixed $value): bool {
		return $key !== null && array_key_exists($key, $store) === true && $store[$key] === $value;
	}//end isStored()

	/**
	 * Every record field of every item, as [place, item index, field, value].
	 *
	 * @param array<string, mixed> $placeItems The items per place.
	 *
	 * @return \Generator<int, array{0: string|int, 1: string|int, 2: string|int, 3: mixed}>
	 */
	private function fields(array $placeItems): \Generator {
		foreach ($placeItems as $place => $items) {
			foreach ($this->records(items: $items) as $index => $json) {
				foreach ($json as $field => $value) {
					yield [$place, $index, $field, $value];
				}
			}
		}
	}//end fields()

	/**
	 * The records of a place's items, by item index.
	 *
	 * @param mixed $items The place's items.
	 *
	 * @return array<int|string, array> The records.
	 */
	private function records(mixed $items): array {
		if (is_array($items) === false) {
			return [];
		}

		$records = [];
		foreach ($items as $index => $item) {
			if (is_array($item) === true && is_array($item['json'] ?? null) === true) {
				$records[$index] = $item['json'];
			}
		}

		return $records;
	}//end records()

	/**
	 * The stored value a marker names, or null when the value is no marker.
	 *
	 * @param mixed $value The field value.
	 *
	 * @return string|null The key.
	 */
	private function markerKey(mixed $value): ?string {
		if (is_array($value) === false || count($value) !== 1 || is_string($value[self::MARKER] ?? null) === false) {
			return null;
		}

		return $value[self::MARKER];
	}//end markerKey()

	/**
	 * A hash of a value worth sharing, or null for a small scalar.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The key.
	 */
	private function keyOf(mixed $value): ?string {
		if (is_array($value) === true && $value !== []) {
			return 'a'.hash('xxh128', serialize($value));
		}

		if (is_string($value) === true && strlen($value) >= self::MIN_STRING_BYTES) {
			return 's'.hash('xxh128', $value);
		}

		return null;
	}//end keyOf()
}//end class
