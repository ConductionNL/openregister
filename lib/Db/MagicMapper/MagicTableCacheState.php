<?php

/**
 * The per-process and cross-request caches of the magic tables: freshness and clearing.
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
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;

/**
 * Answer whether a cached "table exists" is still fresh, and clear one register+schema's caches.
 *
 * Split from MagicTableHandler; its log lines keep the [MagicTableHandler] prefix.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicTableCacheState {

	/**
	 * Constructor.
	 *
	 * @param MagicTableSql        $sql         The connection, the table prefix and the logger.
	 * @param MagicMapperInterface $magicMapper The mapper that derives and invalidates cache keys.
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
		private readonly MagicMapperInterface $magicMapper,
	) {
	}//end __construct()

	/**
	 * Whether the table-exists cache holds an unexpired entry; an expired one is removed.
	 *
	 * @param string $cacheKey Per-register+schema cache key.
	 *
	 * @return bool True when the cached answer may be used.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function hasFreshExistsCache(string $cacheKey): bool {
		$cachedTime = (new MagicTableCache())->existsAt(key: $cacheKey);
		if ($cachedTime === null) {
			return false;
		}

		if ((time() - $cachedTime) < MagicMapper::TABLE_CACHE_TIMEOUT) {
			return true;
		}

		// Cache expired, remove it.
		(new MagicTableCache())->forgetExists(key: $cacheKey);
		return false;
	}//end hasFreshExistsCache()

	/**
	 * Clear the caches of one register+schema combination.
	 *
	 * @param int $registerId The register ID.
	 * @param int $schemaId   The schema ID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function clearOneCache(int $registerId, int $schemaId): void {
		$cacheKey = $this->magicMapper->getCacheKey(registerId: $registerId, schemaId: $schemaId);
		$this->magicMapper->invalidateTableCache(cacheKey: $cacheKey);

		$this->sql->logger->debug(
			message: '[MagicTableHandler] Cleared MagicMapper cache for register+schema',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'registerId' => $registerId,
				'schemaId' => $schemaId,
				'cacheKey' => $cacheKey,
			]
		);
	}//end clearOneCache()
}//end class
