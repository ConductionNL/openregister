<?php

/**
 * SchemaPreloadInterface: the find-cache preloading of SchemaMapper.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * Filling and clearing the request's find cache before many finds.
 *
 * A role of {@see SchemaMapperInterface}, which extends it.
 */
interface SchemaPreloadInterface {

	/**
	 * Load the schemas with the given ids in one query, for find() without the organisation filter.
	 *
	 * A caller about to call find($id, _multitenancy: false) for many ids asks
	 * this first; each of those finds is then answered from the request's find
	 * cache. Ids already cached, unknown ids and fewer than two ids read nothing.
	 *
	 * @param array<int, int|string> $ids The ids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-search-across-every-table-loads-its-registers-and-schemas-in-one-query-each
	 */
	public function preloadUnfiltered(array $ids): void;

	/**
	 * Load the schemas with the given ids in one query, for find() with the organisation filter.
	 *
	 * A caller about to call find($id) for many ids asks this first; each of those finds is
	 * then answered from the request's find cache. Ids the organisation filter refuses, unknown
	 * ids, ids already cached and fewer than two ids are not read: find() treats them as before.
	 *
	 * @param array<int, int|string> $ids The ids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 */
	public function preloadFiltered(array $ids): void;

	/**
	 * Clear the request-scoped find cache for a specific schema
	 *
	 * Used by the runtime-schema-api CRUD path to drop the in-memory
	 * cache entry after a mutation, so the next find() call re-reads
	 * from the database. Clears every cache key that referenced the
	 * given schema (by id, uuid, slug) across both RBAC/multi-tenancy
	 * flag combinations.
	 *
	 * @param int $schemaId The schema ID to drop from the find cache.
	 *
	 * @return void
	 */
	public function clearFindCache(int $schemaId): void;
}//end interface
