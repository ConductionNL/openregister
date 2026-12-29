<?php

/**
 * MagicMetadataColumnCache: the cross-request answers about magic table metadata columns.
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

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCP\ICache;

/**
 * Holds what the distributed cache knows about a magic table's metadata columns.
 *
 * Split out of MagicMetadataColumnHealer, which decides what is missing and adds
 * it; this class only stores and reads the answers. Three kinds of entry, all
 * keyed by a version hash of the metadata column list so an answer cached before
 * a new column was declared is never read for the new list:
 *
 * - the healthy-table map: ONE entry holding every table known to be complete,
 *   with its expiry, so a request touching hundreds of tables reads one key;
 * - a per-table healthy key, the answer when a table is not in the map;
 * - a per-table failure key, the columns that could not be added.
 *
 * Every cache error is swallowed: a cache that cannot be read or written only
 * costs a fresh inspection later. With no cache every read answers "unknown".
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
 */
class MagicMetadataColumnCache {

	/**
	 * How long a healthy answer is trusted across requests, in seconds.
	 *
	 * @var int
	 */
	public const HEALTHY_TTL = 3600;

	/**
	 * How long a table that could not be healed is left alone, in seconds.
	 *
	 * @var int
	 */
	public const FAILURE_TTL = 900;

	/**
	 * Per-process copy of the healthy-table map: bare table name => unix time
	 * the healthy answer expires. Null until first read in this process.
	 *
	 * Bound by reference to the healer's static slot, so every healer built in
	 * the same process shares one copy and MagicMetadataColumnHealer::reset()
	 * clears it.
	 *
	 * @var array<string, int>|null
	 */
	private ?array $healthyMap = null;

	/**
	 * The version hash of the metadata column list, computed once.
	 *
	 * @var string|null
	 */
	private ?string $version = null;

	/**
	 * Constructor.
	 *
	 * @param MagicMapperInterface    $magicMapper The metadata column definitions the version hash is taken from.
	 * @param ICache|null             $cache       Distributed cache shared across requests, null for none.
	 * @param array<string, int>|null $healthyMap  The process-wide slot for the healthy-table map, bound by reference.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly MagicMapperInterface $magicMapper,
		private readonly ?ICache $cache = null,
		?array &$healthyMap = null,
	) {
		$this->healthyMap = &$healthyMap;
	}//end __construct()

	/**
	 * The version key: changes whenever the metadata column list changes.
	 *
	 * @return string A short hash of the metadata column names and types.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	public function version(): string {
		if ($this->version !== null) {
			return $this->version;
		}

		$signature = [];
		foreach ($this->magicMapper->getMetadataColumnDefinitions() as $definition) {
			$signature[] = ($definition['name'] ?? '').':'.($definition['type'] ?? '');
		}

		sort($signature);
		// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only fingerprints content to detect a change, not a security value.
		$this->version = substr(md5(implode(',', $signature)), 0, 12);

		return $this->version;
	}//end version()

	/**
	 * Read the cross-request answer for a table.
	 *
	 * @param string $tableName Bare magic table name.
	 *
	 * @return list<string>|null Missing columns ([] for healthy), or null when nothing is cached.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	public function read(string $tableName): array|null {
		if ($this->cache === null) {
			return null;
		}

		try {
			if ($this->healthyInMap(tableName: $tableName) === true) {
				return [];
			}

			return $this->cachedAnswer(cache: $this->cache, tableName: $tableName);
		} catch (\Throwable $e) {
			return null;
		}
	}//end read()

	/**
	 * Record a table as complete: clear its failure, set its healthy key and put it in the map.
	 *
	 * @param string $tableName Bare magic table name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	public function markHealthy(string $tableName): void {
		if ($this->cache === null) {
			return;
		}

		try {
			$this->cache->remove($this->failedKey(tableName: $tableName));
			$this->cache->set($this->healthyKey(tableName: $tableName), true, self::HEALTHY_TTL);
		} catch (\Throwable $e) {
			return;
		}

		$this->storeInMap(tableName: $tableName, expires: time() + self::HEALTHY_TTL);
	}//end markHealthy()

	/**
	 * Record a table as degraded for FAILURE_TTL seconds and take it out of the map.
	 *
	 * @param string       $tableName Bare magic table name.
	 * @param list<string> $names     The metadata columns that could not be added.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-table-that-cannot-be-healed-degrades-quietly-req-mth-002
	 */
	public function markFailed(string $tableName, array $names): void {
		if ($this->cache === null) {
			return;
		}

		try {
			$this->cache->set($this->failedKey(tableName: $tableName), $names, self::FAILURE_TTL);
		} catch (\Throwable $e) {
			return;
		}

		$this->storeInMap(tableName: $tableName, expires: null);
	}//end markFailed()

	/**
	 * Forget every cached answer for a table, so a table recreated under its name is inspected again.
	 *
	 * @param string $tableName Bare magic table name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	public function forget(string $tableName): void {
		if ($this->cache === null) {
			return;
		}

		$this->storeInMap(tableName: $tableName, expires: null);

		try {
			$this->cache->remove($this->healthyKey(tableName: $tableName));
			$this->cache->remove($this->failedKey(tableName: $tableName));
		} catch (\Throwable $e) {
			// A cache that cannot be written only costs a re-inspection later.
			return;
		}
	}//end forget()

	/**
	 * Whether the healthy-table map holds an unexpired healthy answer for a table.
	 *
	 * The map is read from the distributed cache once per process.
	 *
	 * @param string $tableName Bare magic table name.
	 *
	 * @return bool True when the map vouches for the table.
	 *
	 * @spec openspec/changes/archive/2026-11-30-healer-reads-one-cache-entry/tasks.md#task-1
	 */
	private function healthyInMap(string $tableName): bool {
		if ($this->healthyMap === null) {
			$this->healthyMap = $this->readHealthyMap();
		}

		return ($this->healthyMap[$tableName] ?? 0) > time();
	}//end healthyInMap()

	/**
	 * The healthy-table map as the distributed cache holds it, expired entries left out.
	 *
	 * @return array<string, int> Bare table name => expiry time.
	 *
	 * @spec openspec/changes/archive/2026-11-30-healer-reads-one-cache-entry/tasks.md#task-1
	 */
	private function readHealthyMap(): array {
		return self::unexpired(stored: $this->storedHealthyMap());
	}//end readHealthyMap()

	/**
	 * The healthy-table map as the distributed cache holds it, or an empty one when there is no cache, it fails or holds no map.
	 *
	 * @return array<mixed> The stored map, unchecked.
	 */
	private function storedHealthyMap(): array {
		if ($this->cache === null) {
			return [];
		}

		try {
			$stored = $this->cache->get($this->healthyMapKey());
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
	private static function unexpired(array $stored): array {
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
	 * Put a table into the healthy-table map, or take it out, and store the map.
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
	private function storeInMap(string $tableName, ?int $expires): void {
		if ($this->cache === null) {
			return;
		}

		if ($expires === null) {
			$this->removeFromMap(tableName: $tableName);
			return;
		}

		if ($this->healthyMap === null) {
			$this->healthyMap = $this->readHealthyMap();
		}

		$this->healthyMap[$tableName] = $expires;
		$this->writeHealthyMap();
	}//end storeInMap()

	/**
	 * Take a table out of the healthy-table map, re-read first, and store the map when it was in it.
	 *
	 * @param string $tableName Bare magic table name.
	 *
	 * @return void
	 */
	private function removeFromMap(string $tableName): void {
		$this->healthyMap = $this->readHealthyMap();
		if (isset($this->healthyMap[$tableName]) === false) {
			return;
		}

		unset($this->healthyMap[$tableName]);
		$this->writeHealthyMap();
	}//end removeFromMap()

	/**
	 * Store this process's healthy-table map in the distributed cache.
	 *
	 * @return void
	 */
	private function writeHealthyMap(): void {
		try {
			$this->cache?->set($this->healthyMapKey(), $this->healthyMap, self::HEALTHY_TTL);
		} catch (\Throwable $e) {
			// A cache that cannot be written only costs per-table reads later.
			return;
		}
	}//end writeHealthyMap()

	/**
	 * The healthy or degraded answer the distributed cache holds for a table.
	 *
	 * @param ICache $cache     The distributed cache.
	 * @param string $tableName Bare magic table name.
	 *
	 * @return list<string>|null Missing columns ([] for healthy), or null when nothing is cached.
	 */
	private function cachedAnswer(ICache $cache, string $tableName): array|null {
		if ($cache->get($this->healthyKey(tableName: $tableName)) === true) {
			return [];
		}

		$failed = $cache->get($this->failedKey(tableName: $tableName));
		if (is_array($failed) === true) {
			return array_values(array_map('strval', $failed));
		}

		return null;
	}//end cachedAnswer()

	/**
	 * Cache key for a healthy answer.
	 *
	 * @param string $tableName Bare magic table name.
	 *
	 * @return string The key.
	 */
	private function healthyKey(string $tableName): string {
		return 'meta_ok_'.$this->version().'_'.$tableName;
	}//end healthyKey()

	/**
	 * Cache key for the healthy-table map.
	 *
	 * @return string The key.
	 */
	private function healthyMapKey(): string {
		return 'meta_ok_map_'.$this->version();
	}//end healthyMapKey()

	/**
	 * Cache key for a degraded table.
	 *
	 * @param string $tableName Bare magic table name.
	 *
	 * @return string The key.
	 */
	private function failedKey(string $tableName): string {
		return 'meta_fail_'.$this->version().'_'.$tableName;
	}//end failedKey()
}//end class
