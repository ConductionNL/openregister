<?php

/**
 * The spreadsheet row a refused import object came from.
 *
 * The bulk save reports each object it refused with the object itself, and
 * without the position it had in the batch (its index is null on most refusal
 * paths). The import knows the row of every object it parsed, so this finds the
 * parsed object a refusal names and answers that object's row. An object
 * matches when every non-empty value it was parsed with is in the refused object
 * unchanged; each parsed object answers one refusal at most, earliest first.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * Maps refused objects back to their rows for one import batch.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class RefusedRowNumbers {
	/**
	 * The parsed objects that already answered a refusal, by position.
	 *
	 * @var array<int, true>
	 */
	private array $claimed = [];

	/**
	 * Constructor.
	 *
	 * @param list<array<string, mixed>> $objects The objects the import parsed, in order.
	 * @param list<int>                  $rows    The row of each, at the same position.
	 */
	public function __construct(
		private readonly array $objects,
		private readonly array $rows,
	) {
	}//end __construct()

	/**
	 * The row a refused object came from, or null when it cannot be told.
	 *
	 * @param array<string, mixed> $refused The object as the bulk save reported it.
	 * @param int|null             $index   The batch position, when the save gave one.
	 *
	 * @return int|null The row.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function rowOf(array $refused, ?int $index = null): ?int {
		$position = $this->freePositionFor(refused: $refused, index: $index);
		if ($position === null) {
			return null;
		}

		return $this->claim(position: $position);
	}//end rowOf()

	/**
	 * The free position that answers the refusal: the batch index when it is free, else the first free match.
	 *
	 * @param array<string, mixed> $refused The object as the bulk save reported it.
	 * @param int|null             $index   The batch position, when the save gave one.
	 *
	 * @return int|null The position, or null when none answers.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function freePositionFor(array $refused, ?int $index): ?int {
		if ($index !== null && $this->isFree(position: $index) === true) {
			return $index;
		}

		return $this->firstFreeMatch(refused: $refused);
	}//end freePositionFor()

	/**
	 * The first free position whose parsed object the refused one carries.
	 *
	 * @param array<string, mixed> $refused The object as the bulk save reported it.
	 *
	 * @return int|null The position, or null when none matches.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function firstFreeMatch(array $refused): ?int {
		foreach ($this->objects as $position => $parsed) {
			if ($this->isFree(position: $position) === true && $this->carries(refused: $refused, parsed: $parsed) === true) {
				return $position;
			}
		}

		return null;
	}//end firstFreeMatch()

	/**
	 * Whether the position has a row that no earlier refusal claimed yet.
	 *
	 * @param int $position The batch position.
	 *
	 * @return bool True when it can still answer a refusal.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function isFree(int $position): bool {
		return isset($this->rows[$position]) === true && isset($this->claimed[$position]) === false;
	}//end isFree()

	/**
	 * Claims the position and returns its row.
	 *
	 * @param int $position A free batch position.
	 *
	 * @return int The row at that position.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function claim(int $position): int {
		$this->claimed[$position] = true;
		return $this->rows[$position];
	}//end claim()

	/**
	 * Whether the refused object carries every non-empty value the parsed one has.
	 *
	 * @param array<string, mixed> $refused The refused object.
	 * @param array<string, mixed> $parsed  A parsed object.
	 *
	 * @return bool
	 */
	private function carries(array $refused, array $parsed): bool {
		$compared = 0;
		foreach ($parsed as $key => $value) {
			if (self::isSkipped(key: $key, value: $value) === true) {
				continue;
			}

			if (array_key_exists($key, $refused) === false || $this->sameValue(stored: $refused[$key], parsed: $value) === false) {
				return false;
			}

			$compared++;
		}

		return $compared > 0;
	}//end carries()

	/**
	 * Whether a parsed value is left out of the comparison: empty, or under a metadata key.
	 *
	 * @param int|string $key   The parsed object's key.
	 * @param mixed      $value Its value.
	 *
	 * @return bool True for null, '', [] or a key starting with `@`.
	 */
	private static function isSkipped(int|string $key, mixed $value): bool {
		return $value === null || $value === '' || $value === [] || str_starts_with((string)$key, '@') === true;
	}//end isSkipped()

	/**
	 * Whether a stored value is the parsed one; a scalar may come back as its string.
	 *
	 * @param mixed $stored The value in the refused object.
	 * @param mixed $parsed The value the import parsed.
	 *
	 * @return bool
	 */
	private function sameValue(mixed $stored, mixed $parsed): bool {
		if (is_scalar($stored) === true && is_scalar($parsed) === true) {
			return (string)$stored === (string)$parsed;
		}

		return $stored === $parsed;
	}//end sameValue()
}//end class
