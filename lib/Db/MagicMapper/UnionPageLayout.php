<?php

/**
 * UnionPageLayout: which batch and which property superset each row of a picked union page belongs to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The register+schema pairs of a union page's batches, keyed `register:schema`, and each batch's
 * property superset (null for a batch over the column budget, whose rows were picked whole).
 *
 * A row of a batch with a superset is read once more in full; a row of a metadata-only batch, or
 * of a table no batch names, is kept as picked.
 *
 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.3
 */
final class UnionPageLayout {

	/**
	 * Pair key => [register+schema pair, batch index].
	 *
	 * @var array<string, array{0: array, 1: int}>
	 */
	public array $pairs = [];

	/**
	 * Batch index => the batch's property superset, or null when the batch projected metadata only.
	 *
	 * @var array<int, array<string, mixed>|null>
	 */
	public array $columns = [];

	/**
	 * The key of one register+schema pair.
	 *
	 * @param mixed $registerId The register id.
	 * @param mixed $schemaId   The schema id.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.3
	 */
	public static function key(mixed $registerId, mixed $schemaId): string {
		return (string) $registerId.':'.(string) $schemaId;
	}//end key()

	/**
	 * Record the pairs of one batch; a pair without a register or schema is left out.
	 *
	 * @param int   $index The batch index.
	 * @param array $batch The batch's register+schema pairs.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.3
	 */
	public function addPairs(int $index, array $batch): void {
		foreach ($batch as $pair) {
			if (($pair['register'] ?? null) === null || ($pair['schema'] ?? null) === null) {
				continue;
			}

			$this->pairs[self::key(registerId: $pair['register']->getId(), schemaId: $pair['schema']->getId())] = [$pair, $index];
		}
	}//end addPairs()

	/**
	 * The page's row ids to read again in full, per batch and pair.
	 *
	 * @param array $rows The page, as picked.
	 *
	 * @return array<int, array<string, array<int, int>>> Batch index => pair key => row ids.
	 *
	 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.3
	 */
	public function wantedIds(array $rows): array {
		$wanted = [];
		foreach ($rows as $row) {
			$index = $this->wideBatchOf(row: $row);
			if ($index !== null) {
				$wanted[$index][self::rowKey(row: $row)][] = (int) ($row['_id'] ?? 0);
			}
		}

		return $wanted;
	}//end wantedIds()

	/**
	 * The page in order: a row read again replaced by its full row, a row gone since it was picked left out.
	 *
	 * @param array                               $rows The page, as picked.
	 * @param array<string, array<string, array>> $full Pair key => id => row as read again.
	 *
	 * @return array The page in full.
	 *
	 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.3
	 */
	public function pageInFull(array $rows, array $full): array {
		$page = [];
		foreach ($rows as $row) {
			if ($this->wideBatchOf(row: $row) === null) {
				$page[] = $row;
				continue;
			}

			$read = ($full[self::rowKey(row: $row)][(string) ($row['_id'] ?? '')] ?? null);
			if ($read !== null) {
				$page[] = $this->rowInFull(read: $read, picked: $row);
			}
		}

		return $page;
	}//end pageInFull()

	/**
	 * The batch a picked row belongs to when that batch is read again in full, else null.
	 *
	 * @param array $row The row as picked.
	 *
	 * @return int|null The batch index.
	 */
	private function wideBatchOf(array $row): ?int {
		$key = self::rowKey(row: $row);
		if (isset($this->pairs[$key]) === false) {
			return null;
		}

		$index = $this->pairs[$key][1];
		if ($this->columns[$index] === null) {
			return null;
		}

		return $index;
	}//end wideBatchOf()

	/**
	 * The pair key of one row read from a union arm.
	 *
	 * @param array $row The row, carrying `_union_register_id` and `_union_schema_id`.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.3
	 */
	public function keyOfRow(array $row): string {
		return self::rowKey(row: $row);
	}//end keyOfRow()

	/**
	 * The pair key of a row the union returned.
	 *
	 * @param array $row The row, carrying the arm's register and schema.
	 *
	 * @return string The key.
	 */
	private static function rowKey(array $row): string {
		return self::key(registerId: ($row['_union_register_id'] ?? null), schemaId: ($row['_union_schema_id'] ?? null));
	}//end rowKey()

	/**
	 * One row of a page as the wide union arm projected it.
	 *
	 * @param array $read   The row as re-read from its table.
	 * @param array $picked The row as picked for the page (its batch and score).
	 *
	 * @return array The row: metadata, the superset in order, then the arm's register, schema and score.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicMetadataColumns::all() is a constant list.
	 */
	private function rowInFull(array $read, array $picked): array {
		$row = [];
		foreach (array_keys(MagicMetadataColumns::all()) as $metaCol) {
			$row[$metaCol] = ($read[$metaCol] ?? null);
		}

		foreach (array_keys($this->columns[$this->wideBatchOf(row: $picked)]) as $columnName) {
			$row[$columnName] = ($read[$columnName] ?? null);
		}

		$row['_union_register_id'] = ($picked['_union_register_id'] ?? null);
		$row['_union_schema_id']   = ($picked['_union_schema_id'] ?? null);
		$row['_search_score']      = ($picked['_search_score'] ?? null);

		return $row;
	}//end rowInFull()
}//end class
