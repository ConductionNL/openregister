<?php

/**
 * OpenRegister schema cache table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

namespace OCA\OpenRegister\Service\Schemas;

use DateInterval;
use DateTime;
use OCP\IDBConnection;

/**
 * Reads and writes one row of the schema cache table: a schema's cached value
 * under one cache key, as JSON, with an optional expiry.
 *
 * Moved out of SchemaCacheHandler unchanged. The handler decides what to cache
 * and when to drop it; this class only knows the row.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class SchemaCacheTable {
	/**
	 * The cache table, without the Nextcloud prefix (the query builder adds it).
	 *
	 * @var string
	 */
	public const TABLE = 'openregister_schema_cache';

	/**
	 * The longest a row may live, in seconds (8 hours), whatever TTL is asked.
	 *
	 * @var int
	 */
	public const MAX_TTL = 28800;

	/**
	 * Use the given connection.
	 *
	 * @param IDBConnection $db The database the cache table lives in.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * The cached value of one slot; an expired row is deleted and reads as a miss.
	 *
	 * @param SchemaCacheSlot $slot The schema and cache key.
	 *
	 * @return mixed The decoded value, or null when there is none or it expired.
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function read(SchemaCacheSlot $slot): mixed {
		$row = $this->fetch(slot: $slot);
		if ($row === false || $row === null) {
			return null;
		}

		if ($row['expires'] !== null && new DateTime($row['expires']) <= new DateTime()) {
			$this->remove(slot: $slot);
			return null;
		}

		return json_decode($row['cache_data'], true);
	}//end read()

	/**
	 * Store a value in one slot: update its row, or insert one when there is none.
	 *
	 * @param SchemaCacheSlot $slot The schema and cache key.
	 * @param mixed           $data The value, stored as JSON.
	 * @param int             $ttl  Seconds it lives, capped at MAX_TTL; 0 or less never expires.
	 *
	 * @return void
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function write(SchemaCacheSlot $slot, mixed $data, int $ttl): void {
		$now = new DateTime();
		$row = [
			'schema_id'  => $slot->schemaId,
			'cache_key'  => $slot->cacheKey,
			'cache_data' => json_encode($data),
			'now'        => $now,
			'expires'    => $this->expiresAt(now: $now, ttl: min($ttl, self::MAX_TTL)),
		];

		if ($this->update(row: $row) === 0) {
			$this->insert(row: $row);
		}
	}//end write()

	/**
	 * Delete the row of one slot.
	 *
	 * @param SchemaCacheSlot $slot The schema and cache key.
	 *
	 * @return void
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function remove(SchemaCacheSlot $slot): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq('schema_id', $qb->createNamedParameter($slot->schemaId)))
			->andWhere($qb->expr()->eq('cache_key', $qb->createNamedParameter($slot->cacheKey)));
		$qb->executeStatement();
	}//end remove()

	/**
	 * Delete every row whose expiry has passed.
	 *
	 * @return int The number of rows deleted.
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function deleteExpired(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->isNotNull('expires'))
			->andWhere($qb->expr()->lt('expires', $qb->createNamedParameter(new DateTime(), 'datetime')));

		return $qb->executeStatement();
	}//end deleteExpired()

	/**
	 * How many rows there are, and how many of them expire.
	 *
	 * @return mixed The `total_entries` and `entries_with_ttl` row.
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function count(): mixed {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id', 'total_entries'))
			->addSelect($qb->func()->count('expires', 'entries_with_ttl'))
			->from(self::TABLE);

		return $qb->executeQuery()->fetch();
	}//end count()

	/**
	 * The stored row of one slot.
	 *
	 * @param SchemaCacheSlot $slot The schema and cache key.
	 *
	 * @return mixed The `cache_data` and `expires` row, or false/null when there is none.
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 */
	private function fetch(SchemaCacheSlot $slot): mixed {
		$qb = $this->db->getQueryBuilder();
		$qb->select('cache_data', 'expires')
			->from(self::TABLE)
			->where($qb->expr()->eq('schema_id', $qb->createNamedParameter($slot->schemaId)))
			->andWhere($qb->expr()->eq('cache_key', $qb->createNamedParameter($slot->cacheKey)));

		return $qb->executeQuery()->fetch();
	}//end fetch()

	/**
	 * When an entry written now expires.
	 *
	 * @param DateTime $now The write time.
	 * @param int      $ttl The TTL in seconds; 0 or less never expires.
	 *
	 * @return DateTime|null The expiry, or null for none.
	 */
	private function expiresAt(DateTime $now, int $ttl): ?DateTime {
		if ($ttl <= 0) {
			return null;
		}

		return (clone $now)->add(new DateInterval("PT{$ttl}S"));
	}//end expiresAt()

	/**
	 * Update the row of one slot.
	 *
	 * @param array{schema_id: int, cache_key: string, cache_data: string|false, now: DateTime, expires: DateTime|null} $row The row.
	 *
	 * @return int The number of rows updated.
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 */
	private function update(array $row): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('cache_data', $qb->createNamedParameter($row['cache_data']))
			->set('updated', $qb->createNamedParameter($row['now'], 'datetime'))
			->set('expires', $qb->createNamedParameter($row['expires'], 'datetime'))
			->where($qb->expr()->eq('schema_id', $qb->createNamedParameter($row['schema_id'])))
			->andWhere($qb->expr()->eq('cache_key', $qb->createNamedParameter($row['cache_key'])));

		return $qb->executeStatement();
	}//end update()

	/**
	 * Insert the row of one slot.
	 *
	 * @param array{schema_id: int, cache_key: string, cache_data: string|false, now: DateTime, expires: DateTime|null} $row The row.
	 *
	 * @return void
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 */
	private function insert(array $row): void {
		$qb = $this->db->getQueryBuilder();
		$qb->insert(self::TABLE)
			->values(
				values: [
					'schema_id'  => $qb->createNamedParameter($row['schema_id']),
					'cache_key'  => $qb->createNamedParameter($row['cache_key']),
					'cache_data' => $qb->createNamedParameter($row['cache_data']),
					'created'    => $qb->createNamedParameter($row['now'], 'datetime'),
					'updated'    => $qb->createNamedParameter($row['now'], 'datetime'),
					'expires'    => $qb->createNamedParameter($row['expires'], 'datetime'),
				]
			);
		$qb->executeStatement();
	}//end insert()
}//end class
