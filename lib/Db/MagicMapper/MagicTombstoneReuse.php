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
 */
final class MagicTombstoneReuse {
	/**
	 * The prefix of the metadata columns.
	 */
	private const METADATA_PREFIX = '_';

	/**
	 * The row to write over a stored row: unchanged over a live row, the new object only over a deleted one.
	 *
	 * @param array<string, mixed>|null $stored The stored row, or null when there is none.
	 * @param array<string, mixed> $row The prepared row of the new object.
	 *
	 * @return array<string, mixed> The row to write.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/object-identifier-reuse/spec.md#requirement-a-soft-deleted-object-does-not-block-re-creating-its-identifier-req-fesr-030
	 */
	public function rowOver(array|null $stored, array $row): array {
		if ($stored === null || $this->isDeleted(row: $stored) === false) {
			return $row;
		}

		$leftovers = array_diff(array_map('strval', array_keys($stored)), array_map('strval', array_keys($row)));
		foreach ($leftovers as $column) {
			if (str_starts_with($column, self::METADATA_PREFIX) === false) {
				$row[$column] = null;
			}
		}

		$row[self::METADATA_PREFIX . 'deleted'] = null;

		return $row;
	}//end rowOver()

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

		return $marker !== null && $marker !== '' && $marker !== '[]' && $marker !== 'null';
	}//end isDeleted()
}//end class
