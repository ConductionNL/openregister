<?php

/**
 * SchemaCacheHandlerInterface: Core's port for what callers outside the Service component ask of SchemaCacheHandler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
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

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Schema cache invalidation, as the schemas controller uses it, and the
 * administrative clear and statistics the cache settings use. Only the
 * methods those callers call.
 */
interface SchemaCacheHandlerInterface {

	/**
	 * Drop every cached entry of one schema.
	 *
	 * @param integer $schemaId The schema ID to invalidate.
	 *
	 * @return void
	 *
	 * @throws \OCP\DB\Exception If a database error occurs.
	 */
	public function invalidate(int $schemaId): void;

	/**
	 * Invalidate a schema's cache after it was created, updated or deleted.
	 *
	 * @param integer $schemaId  The schema ID to invalidate.
	 * @param string  $operation The operation performed (create/update/delete).
	 *
	 * @return void
	 *
	 * @throws \OCP\DB\Exception If a database error occurs.
	 */
	public function invalidateForSchemaChange(int $schemaId, string $operation = 'update'): void;

	/**
	 * Remove one schema from the cache.
	 *
	 * @param integer $schemaId The schema ID to remove from cache.
	 *
	 * @return void
	 */
	public function clearSchemaCache(int $schemaId): void;

	/**
	 * Clear every schema cache, in the database and in memory.
	 *
	 * @return void
	 *
	 * @throws \OCP\DB\Exception If a database error occurs.
	 */
	public function clearAllCaches(): void;

	/**
	 * The schema cache's statistics: entries, TTL, memory size and timing.
	 *
	 * @return array Cache statistics.
	 *
	 * @throws \OCP\DB\Exception If a database error occurs.
	 */
	public function getCacheStatistics(): array;
}//end interface
