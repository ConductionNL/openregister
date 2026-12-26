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
			$key = $this->storedKey(store: $store, value: $value);
			if ($key !== null) {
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
			$key = $this->storedKey(store: $seen, value: $value);
			if ($key !== null) {
				$placeItems[$place][$index]['json'][$field] = $seen[$key];
				continue;
			}

			$this->remember(seen: $seen, value: $value);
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
			if ($this->worthPacking(value: $value) === false) {
				continue;
			}

			$key = $this->storedKey(store: $first, value: $value);
			if ($key !== null) {
				$store[$key] = $value;
				continue;
			}

			$this->remember(seen: $first, value: $value);
		}

		return $store;
	}//end repeated()

	/**
	 * Whether packing the value cannot make the stored column larger.
	 *
	 * A packed field costs a marker and a store entry of about {@see MIN_STRING_BYTES} bytes together, so an
	 * array whose JSON is shorter than that stays where it is. A string already has its floor in its key.
	 *
	 * @param mixed $value The field value.
	 *
	 * @return bool True when the value is large enough to share.
	 */
	private function worthPacking(mixed $value): bool {
		if (is_array($value) === false) {
			return true;
		}

		$json = json_encode($value);

		return is_string($json) === true && strlen($json) >= self::MIN_STRING_BYTES;
	}//end worthPacking()

	/**
	 * The key a value is kept under in a store, or null when the store holds no equal value.
	 *
	 * @param array<string, mixed> $store The values by key.
	 * @param mixed                $value The value.
	 *
	 * @return string|null The key.
	 */
	private function storedKey(array $store, mixed $value): ?string {
		$key = $this->keyOf(value: $value);
		if ($key === null || array_key_exists($key, $store) === false || $store[$key] !== $value) {
			return null;
		}

		return $key;
	}//end storedKey()

	/**
	 * Keep a value worth sharing under its key, unless an earlier value holds that key.
	 *
	 * @param array<string, mixed> $seen  The values by key; extended in place.
	 * @param mixed                $value The value.
	 *
	 * @return void
	 */
	private function remember(array &$seen, mixed $value): void {
		$key = $this->keyOf(value: $value);
		if ($key !== null) {
			$seen[$key] ??= $value;
		}
	}//end remember()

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
		if (is_string($value) === true) {
			return $this->stringKey(value: $value);
		}

		if (is_array($value) === false || $value === []) {
			return null;
		}

		return 'a'.hash('xxh128', serialize($value));
	}//end keyOf()

	/**
	 * A hash of a string long enough to share, or null for a short one.
	 *
	 * @param string $value The string.
	 *
	 * @return string|null The key.
	 */
	private function stringKey(string $value): ?string {
		if (strlen($value) < self::MIN_STRING_BYTES) {
			return null;
		}

		return 's'.hash('xxh128', $value);
	}//end stringKey()
}//end class
