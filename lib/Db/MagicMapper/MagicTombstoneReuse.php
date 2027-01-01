<?php

/**
 * A create over a soft-deleted row: the new object, not the deleted one's leftovers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/object-identifier-reuse/spec.md#requirement-a-soft-deleted-object-does-not-block-re-creating-its-identifier-req-fesr-030
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The `_uuid` index keeps a soft-deleted row's identifier, so a write that
 * creates an object under that identifier (a sync whose uuid is a function of
 * the source id, say) lands as an UPDATE of the deleted row. An update only
 * names the columns the new object carries, so without this every property the
 * deleted object had and the new one does not would come back with it. This
 * clears those property columns and the deletion marker, so the row holds the
 * new object and nothing else.
 *
 * A write that carries a deletion marker of its own is not a re-creation: it
 * keeps the object deleted (a second DELETE of a soft-deleted object, say), so
 * it is written as it is. Clearing its marker would bring the object back.
 */
final class MagicTombstoneReuse {
	/**
	 * The prefix of the metadata columns.
	 */
	private const METADATA_PREFIX = '_';

	/**
	 * The row to write over a stored row: unchanged over a live row, the new object only over a deleted one.
	 *
	 * A row that is itself deleted is written unchanged over a deleted row too: it re-marks the
	 * deleted object, it does not re-create it.
	 *
	 * @param array<string, mixed>|null $stored The stored row, or null when there is none.
	 * @param array<string, mixed> $row The prepared row of the new object.
	 *
	 * @return array<string, mixed> The row to write.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/object-identifier-reuse/spec.md#requirement-a-soft-deleted-object-does-not-block-re-creating-its-identifier-req-fesr-030
	 */
	public function rowOver(array|null $stored, array $row): array {
		if ($this->recreates(stored: $stored, row: $row) === false) {
			return $row;
		}

		$row = self::withLeftoversCleared(stored: $stored, row: $row);
		$row[self::METADATA_PREFIX . 'deleted'] = null;

		return $row;
	}//end rowOver()

	/**
	 * The new row with every data column the deleted row had and the new one lacks set to null.
	 *
	 * @param array<string, mixed> $stored The deleted stored row.
	 * @param array<string, mixed> $row    The prepared row of the new object.
	 *
	 * @return array<string, mixed> The row, so no value of the deleted object survives.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/object-identifier-reuse/spec.md#requirement-a-soft-deleted-object-does-not-block-re-creating-its-identifier-req-fesr-030
	 */
	private static function withLeftoversCleared(array $stored, array $row): array {
		$leftovers = array_diff(array_map('strval', array_keys($stored)), array_map('strval', array_keys($row)));
		foreach ($leftovers as $column) {
			if (str_starts_with($column, self::METADATA_PREFIX) === false) {
				$row[$column] = null;
			}
		}

		return $row;
	}//end withLeftoversCleared()

	/**
	 * Whether a write re-creates a deleted object: the stored row is deleted and the new row is not.
	 *
	 * @param array<string, mixed>|null $stored The stored row, or null when there is none.
	 * @param array<string, mixed>      $row    The prepared row of the write.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/object-identifier-reuse/spec.md#requirement-a-soft-deleted-object-does-not-block-re-creating-its-identifier-req-fesr-030
	 */
	private function recreates(array|null $stored, array $row): bool {
		return $stored !== null && $this->isDeleted(row: $stored) === true && $this->isDeleted(row: $row) === false;
	}//end recreates()

	/**
	 * Whether a stored row is soft-deleted.
	 *
	 * @param array<string, mixed> $row The stored row.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/object-identifier-reuse/spec.md#requirement-a-soft-deleted-object-does-not-block-re-creating-its-identifier-req-fesr-030
	 */
	public function isDeleted(array $row): bool {
		$marker = ($row[self::METADATA_PREFIX . 'deleted'] ?? null);
		if (is_array($marker) === true) {
			return $marker !== [];
		}

		return $marker !== null && $marker !== '' && $marker !== '[]' && $marker !== 'null';
	}//end isDeleted()
}//end class
