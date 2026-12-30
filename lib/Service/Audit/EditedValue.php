<?php

/**
 * EditedValue: one value of an audited entity, before and after the edit.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

/**
 * A value before and after an edit; either side is null when absent.
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */
final readonly class EditedValue {
	/**
	 * Constructor.
	 *
	 * @param mixed $before The value before the edit.
	 * @param mixed $after  The value after the edit.
	 */
	public function __construct(
		public mixed $before,
		public mixed $after,
	) {
	}//end __construct()

	/**
	 * The value under one key on both sides, null on a side that lacks it.
	 *
	 * @param string|int $key The key.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
	 */
	public function at(string|int $key): self {
		return new self(before: self::entry(map: $this->before, key: $key), after: self::entry(map: $this->after, key: $key));
	}//end at()

	/**
	 * The keys of both sides, before's order first; a side that is not an array has none.
	 *
	 * @return array<int, string|int>
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
	 */
	public function keys(): array {
		return array_values(array_unique(array_merge(self::keysOf(value: $this->before), self::keysOf(value: $this->after)), SORT_REGULAR));
	}//end keys()

	/**
	 * Whether both sides are maps (arrays with string keys, or empty).
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
	 */
	public function bothMaps(): bool {
		return self::isMap(value: $this->before) === true && self::isMap(value: $this->after) === true;
	}//end bothMaps()

	/**
	 * One side's entry under a key, null when absent.
	 *
	 * @param mixed      $map The side.
	 * @param string|int $key The key.
	 *
	 * @return mixed
	 */
	private static function entry(mixed $map, string|int $key): mixed {
		if (is_array($map) === false) {
			return null;
		}

		return ($map[$key] ?? null);
	}//end entry()

	/**
	 * One side's keys, none when it is not an array.
	 *
	 * @param mixed $value The side.
	 *
	 * @return array<int, string|int>
	 */
	private static function keysOf(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return array_keys($value);
	}//end keysOf()

	/**
	 * Whether a value is a map (an array with string keys, or empty).
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isMap(mixed $value): bool {
		return is_array($value) === true && ($value === [] || array_is_list($value) === false);
	}//end isMap()
}//end class
