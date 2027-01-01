<?php

/**
 * MagicTableCacheInterface: Clears the table caches and request-scoped table memos of the magic mapper.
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
 * Clears the table caches and request-scoped table memos of the magic mapper.
 *
 * One role of MagicTableMaintenanceInterface: a caller that needs only this role types against it.
 */
interface MagicTableCacheInterface {
	/**
	 * Invalidate table cache for specific register+schema
	 *
	 * @param string $cacheKey The cache key to invalidate
	 *
	 * @return void
	 */
	public function invalidateTableCache(string $cacheKey): void;

	/**
	 * Clear all caches for MagicMapper.
	 *
	 * @param int|null $registerId Optional register ID to clear cache for specific register
	 * @param int|null $schemaId Optional schema ID to clear cache for specific schema
	 *
	 * @return void
	 */
	public function clearCache(?int $registerId = null, ?int $schemaId = null): void;

	/**
	 * Drop the request-scoped table memos.
	 *
	 * Called whenever a magic table is created, so a write that follows a table
	 * creation in the same request sees the new table rather than a cached
	 * "does not exist" / stale enumeration. A background job calls it before it
	 * looks objects up: a long-running `background-job:worker` outlives the
	 * request the memos were made for, and would not see tables created since.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function invalidateTableMemos(): void;
}//end interface
