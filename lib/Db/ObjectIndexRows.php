<?php

/**
 * The row writes of the object index.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Inserts, updates and deletes object index rows.
 *
 * ObjectIndexMapper decides when to write and what a failure means; this class only writes.
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */
final class ObjectIndexRows {
	/**
	 * How many uuids go into one IN list.
	 *
	 * @var int
	 */
	private const IN_CHUNK = 500;

	/**
	 * The `_deleted` values that mean the row is not deleted.
	 *
	 * @var array<int, mixed>
	 */
	private const NOT_DELETED = [null, '', 'null', [], '[]'];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Insert or update the index row of every magic-table row that has a uuid.
	 *
	 * @param array{0: int, 1: int}             $ids  The register id and the schema id.
	 * @param array<int, array<string, mixed>> $rows The magic-table rows.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function upsert(array $ids, array $rows): void {
		foreach ($rows as $row) {
			$uuid = self::text(value: $row['_uuid'] ?? null);
			if ($uuid !== null) {
				$this->upsertEntry(entry: new ObjectIndexEntry(ids: $ids, uuid: $uuid, values: self::indexValues(row: $row)));
			}
		}
	}//end upsert()

	/**
	 * Delete the index rows of a set.
	 *
	 * @param ObjectIndexRowSet $set The rows.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function delete(ObjectIndexRowSet $set): void {
		foreach ($set->chunks(size: self::IN_CHUNK) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete(ObjectIndexMapper::TABLE);
			$this->whereRows(qb: $qb, set: $chunk);
			$qb->executeStatement();
		}
	}//end delete()

	/**
	 * Mark the index rows of a set soft-deleted, as of now.
	 *
	 * @param ObjectIndexRowSet $set The rows.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function markDeleted(ObjectIndexRowSet $set): void {
		$this->stamp(set: $set, deletedAt: gmdate('Y-m-d H:i:s'));
	}//end markDeleted()

	/**
	 * Mark the index rows of a set live again.
	 *
	 * @param ObjectIndexRowSet $set The rows.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function markRestored(ObjectIndexRowSet $set): void {
		$this->stamp(set: $set, deletedAt: null);
	}//end markRestored()

	/**
	 * Update the columns of one index row.
	 *
	 * @param ObjectIndexEntry $entry The row and its new column values.
	 *
	 * @return int The number of rows updated.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function update(ObjectIndexEntry $entry): int {
		$update = $this->db->getQueryBuilder();
		$update->update(ObjectIndexMapper::TABLE);
		foreach ($entry->values as $column => $value) {
			$update->set($column, $update->createNamedParameter($value));
		}

		$this->whereRows(qb: $update, set: new ObjectIndexRowSet(ids: $entry->ids, uuids: [$entry->uuid]));

		return (int)$update->executeStatement();
	}//end update()

	/**
	 * Delete every index row of one magic table.
	 *
	 * @param array{0: int, 1: int} $ids The register id and the schema id.
	 *
	 * @return int The number of rows deleted.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function deleteTable(array $ids): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(ObjectIndexMapper::TABLE)
			->where($qb->expr()->eq('register_id', $qb->createNamedParameter($ids[0], IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('schema_id', $qb->createNamedParameter($ids[1], IQueryBuilder::PARAM_INT)));

		return (int)$qb->executeStatement();
	}//end deleteTable()

	/**
	 * Copy every row of one magic table into the index.
	 *
	 * @param string                $tableName The unprefixed magic table name, checked by ObjectIndexMapper::tableIds().
	 * @param array{0: int, 1: int} $ids       The register id and the schema id.
	 *
	 * @return int The number of rows copied.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function copyTable(string $tableName, array $ids): int {
		// The table name passed the strict pattern of tableIds(), so it is safe to embed.
		return (int)$this->db->executeStatement(
			'INSERT INTO *PREFIX*' . ObjectIndexMapper::TABLE . ' (uuid, slug, uri, register_id, schema_id, deleted_at)'
			. ' SELECT _uuid, _slug, _uri, ?, ?, CASE WHEN _deleted IS NULL THEN NULL ELSE CURRENT_TIMESTAMP END'
			. ' FROM *PREFIX*' . $tableName . ' WHERE _uuid IS NOT NULL',
			[$ids[0], $ids[1]],
			[IQueryBuilder::PARAM_INT, IQueryBuilder::PARAM_INT]
		);
	}//end copyTable()

	/**
	 * Update one row, or insert it when it is not there yet.
	 *
	 * @param ObjectIndexEntry $entry The row.
	 *
	 * @return void
	 */
	private function upsertEntry(ObjectIndexEntry $entry): void {
		if ($this->update(entry: $entry) <= 0) {
			$this->insert(entry: $entry);
		}
	}//end upsertEntry()

	/**
	 * Insert one row.
	 *
	 * @param ObjectIndexEntry $entry The row.
	 *
	 * @return void
	 */
	private function insert(ObjectIndexEntry $entry): void {
		$insert = $this->db->getQueryBuilder();
		$insert->insert(ObjectIndexMapper::TABLE)
			->setValue('uuid', $insert->createNamedParameter($entry->uuid))
			->setValue('register_id', $insert->createNamedParameter($entry->ids[0], IQueryBuilder::PARAM_INT))
			->setValue('schema_id', $insert->createNamedParameter($entry->ids[1], IQueryBuilder::PARAM_INT));
		foreach ($entry->values as $column => $value) {
			$insert->setValue($column, $insert->createNamedParameter($value));
		}

		$insert->executeStatement();
	}//end insert()

	/**
	 * Set the deleted_at column of the rows of a set.
	 *
	 * @param ObjectIndexRowSet $set       The rows.
	 * @param string|null       $deletedAt The moment, or null for live.
	 *
	 * @return void
	 */
	private function stamp(ObjectIndexRowSet $set, ?string $deletedAt): void {
		foreach ($set->chunks(size: self::IN_CHUNK) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->update(ObjectIndexMapper::TABLE)->set('deleted_at', $qb->createNamedParameter($deletedAt));
			$this->whereRows(qb: $qb, set: $chunk);
			$qb->executeStatement();
		}
	}//end stamp()

	/**
	 * Limit a query to the rows of a set.
	 *
	 * @param IQueryBuilder     $qb  The query.
	 * @param ObjectIndexRowSet $set The rows.
	 *
	 * @return void
	 */
	private function whereRows(IQueryBuilder $qb, ObjectIndexRowSet $set): void {
		$qb->where($qb->expr()->in('uuid', $qb->createNamedParameter($set->uuids, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->eq('register_id', $qb->createNamedParameter($set->ids[0], IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('schema_id', $qb->createNamedParameter($set->ids[1], IQueryBuilder::PARAM_INT)));
	}//end whereRows()

	/**
	 * The index columns of a magic-table row.
	 *
	 * @param array<string, mixed> $row The magic-table row.
	 *
	 * @return array{slug: ?string, uri: ?string, deleted_at: ?string}
	 */
	private static function indexValues(array $row): array {
		$deletedAt = null;
		if (in_array($row['_deleted'] ?? null, self::NOT_DELETED, true) === false) {
			$deletedAt = gmdate('Y-m-d H:i:s');
		}

		return [
			'slug' => self::text(value: $row['_slug'] ?? null),
			'uri' => self::text(value: $row['_uri'] ?? null),
			'deleted_at' => $deletedAt,
		];
	}//end indexValues()

	/**
	 * A non-empty scalar as a string, anything else as null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function text(mixed $value): ?string {
		if (is_scalar($value) === false || (string)$value === '') {
			return null;
		}

		return (string)$value;
	}//end text()
}//end class
