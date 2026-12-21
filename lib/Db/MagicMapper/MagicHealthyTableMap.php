<?php

/**
 * MagicHealthyTableMap: the one distributed-cache entry that vouches for every healthy magic table.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCP\ICache;

/**
 * The healthy-table map: bare table name => unix time the healthy answer expires.
 *
 * The map is ONE distributed-cache entry per metadata column version, so a
 * request that touches every magic table (the dashboard walks 573 on a fleet
 * install) reads one key instead of one key per table. The per-table keys
 * stay the answer when a table is not in the map.
 *
 * @spec openspec/changes/archive/2026-11-30-healer-reads-one-cache-entry/tasks.md#task-1
 */
final class MagicHealthyTableMap {

	/**
	 * Per-process copy of the map. Null until first read in this process.
	 *
	 * Static so a second MagicMapper built in the same process shares it.
	 *
	 * @var array<string, int>|null
	 */
	private static ?array $healthyMap = null;

	/**
	 * Constructor.
	 *
	 * @param ICache|null               $cache Distributed cache shared across requests, null for none.
	 * @param MagicHealerCacheKeys|null $keys  The versioned key of the map (null only without a cache).
	 */
	public function __construct(
		private readonly ?ICache $cache,
		private readonly ?MagicHealerCacheKeys $keys,
	) {
	}//end __construct()

	/**
	 * Drop this process's copy of the map, so the next read goes to the distributed cache.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-healer-reads-one-cache-entry/tasks.md#task-1
	 */
	public function dropProcessCopy(): void {
		self::$healthyMap = null;
	}//end dropProcessCopy()

	/**
	 * Whether the map holds an unexpired healthy answer for a table.
	 *
	 * The map is read from the distributed cache once per process.
	 *
	 * @param string $tableName Bare magic table name.
	 *
	 * @return bool True when the map vouches for the table.
	 *
	 * @spec openspec/changes/archive/2026-11-30-healer-reads-one-cache-entry/tasks.md#task-1
	 */
	public function healthyInMap(string $tableName): bool {
		if (self::$healthyMap === null) {
			self::$healthyMap = $this->readHealthyMap();
		}

		return (self::$healthyMap[$tableName] ?? 0) > time();
	}//end healthyInMap()

	/**
	 * The map as the distributed cache holds it, expired entries left out.
	 *
	 * @return array<string, int> Bare table name => expiry time.
	 *
	 * @spec openspec/changes/archive/2026-11-30-healer-reads-one-cache-entry/tasks.md#task-1
	 */
	public function readHealthyMap(): array {
		return $this->unexpired(stored: $this->storedHealthyMap());
	}//end readHealthyMap()

	/**
	 * Put a table into the map, or take it out, and store the map.
	 *
	 * Adding merges into this process's copy (one write, no read): a write lost
	 * to a concurrent request only leaves that table to its per-table key.
	 * Removing re-reads the map first, so a dropped table is not vouched for by
	 * an older copy.
	 *
	 * @param string   $tableName Bare magic table name.
	 * @param int|null $expires   The expiry time to record, or null to remove the table.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-healer-reads-one-cache-entry/tasks.md#task-1
	 */
	public function storeInMap(string $tableName, ?int $expires): void {
		if ($this->cache === null) {
			return;
		}

		if ($expires === null) {
			$this->removeFromMap(tableName: $tableName);
			return;
		}

		if (self::$healthyMap === null) {
			self::$healthyMap = $this->readHealthyMap();
		}

		self::$healthyMap[$tableName] = $expires;
		$this->writeHealthyMap();
	}//end storeInMap()

	/**
	 * The map as the distributed cache holds it, or an empty one when there is no cache, it fails or holds no map.
	 *
	 * @return array<mixed> The stored map, unchecked.
	 */
	private function storedHealthyMap(): array {
		if ($this->cache === null) {
			return [];
		}

		try {
			$stored = $this->cache->get($this->mapKey());
		} catch (\Throwable $e) {
			return [];
		}

		if (is_array($stored) === false) {
			return [];
		}

		return $stored;
	}//end storedHealthyMap()

	/**
	 * The entries of a stored map whose expiry is an integer still in the future.
	 *
	 * @param array<mixed> $stored The stored map.
	 *
	 * @return array<string, int> Bare table name => expiry time.
	 */
	private function unexpired(array $stored): array {
		$now = time();
		$map = [];
		foreach ($stored as $table => $expires) {
			if (is_int($expires) === true && $expires > $now) {
				$map[(string)$table] = $expires;
			}
		}

		return $map;
	}//end unexpired()

	/**
	 * Take a table out of the map, re-read first, and store the map when it was in it.
	 *
	 * @param string $tableName Bare magic table name.
	 *
	 * @return void
	 */
	private function removeFromMap(string $tableName): void {
		self::$healthyMap = $this->readHealthyMap();
		if (isset(self::$healthyMap[$tableName]) === false) {
			return;
		}

		unset(self::$healthyMap[$tableName]);
		$this->writeHealthyMap();
	}//end removeFromMap()

	/**
	 * Store this process's map in the distributed cache.
	 *
	 * @return void
	 */
	private function writeHealthyMap(): void {
		try {
			$this->cache?->set($this->mapKey(), self::$healthyMap, MagicMetadataColumnHealer::HEALTHY_TTL);
		} catch (\Throwable $e) {
			// A cache that cannot be written only costs per-table reads later.
			return;
		}
	}//end writeHealthyMap()

	/**
	 * The map's versioned cache key.
	 *
	 * @return string The key.
	 */
	private function mapKey(): string {
		return (string)$this->keys?->healthyMapKey();
	}//end mapKey()
}//end class
