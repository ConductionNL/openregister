<?php

/**
 * MagicHealerCacheKeys: the distributed-cache keys of MagicMetadataColumnHealer, versioned by the metadata column list.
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
 * The healer's cache keys and the per-table answer they hold.
 *
 * Every key carries a version hash of the metadata column list, so an answer
 * cached before a new metadata column was declared is never read for the new list.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
 */
final class MagicHealerCacheKeys {

	/**
	 * The version hash of the metadata column list, computed once.
	 *
	 * @var string|null
	 */
	private ?string $version = null;

	/**
	 * Constructor.
	 *
	 * @param MagicMapperInterface $magicMapper The metadata column definitions.
	 */
	public function __construct(
		private readonly MagicMapperInterface $magicMapper,
	) {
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
	 * Cache key for a healthy answer.
	 *
	 * @param string $tableName Bare magic table name.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	public function healthyKey(string $tableName): string {
		return 'meta_ok_'.$this->version().'_'.$tableName;
	}//end healthyKey()

	/**
	 * Cache key for the healthy-table map.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/changes/archive/2026-11-30-healer-reads-one-cache-entry/tasks.md#task-1
	 */
	public function healthyMapKey(): string {
		return 'meta_ok_map_'.$this->version();
	}//end healthyMapKey()

	/**
	 * Cache key for a degraded table.
	 *
	 * @param string $tableName Bare magic table name.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-table-that-cannot-be-healed-degrades-quietly-req-mth-002
	 */
	public function failedKey(string $tableName): string {
		return 'meta_fail_'.$this->version().'_'.$tableName;
	}//end failedKey()

	/**
	 * The healthy or degraded answer the distributed cache holds for a table.
	 *
	 * @param ICache $cache     The distributed cache.
	 * @param string $tableName Bare magic table name.
	 *
	 * @return list<string>|null Missing columns ([] for healthy), or null when nothing is cached.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-magic-table-missing-metadata-columns-heals-itself-on-first-use-req-mth-001
	 */
	public function cachedAnswer(ICache $cache, string $tableName): array|null {
		if ($cache->get($this->healthyKey(tableName: $tableName)) === true) {
			return [];
		}

		$failed = $cache->get($this->failedKey(tableName: $tableName));
		if (is_array($failed) === true) {
			return array_values(array_map('strval', $failed));
		}

		return null;
	}//end cachedAnswer()
}//end class
