<?php

/**
 * SchemaListingInterface: schema lists of SchemaMapper.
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

use OCA\OpenRegister\Db\SchemaMapper\SchemaPage;
use OCA\OpenRegister\Db\SchemaMapper\SchemaSearchConditions;

/**
 * Lists of schemas: filtered and paged, by id set, or by a configuration or archive key.
 *
 * A role of {@see SchemaMapperInterface}, which extends it.
 */
interface SchemaListingInterface {

	/**
	 * Finds multiple schemas by id
	 *
	 * @param array $ids The ids of the schemas
	 * @param bool $_rbac Whether to apply RBAC permission checks (default: true)
	 * @param bool $_multitenancy Whether to apply multi-tenancy filtering (default: true)
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If a schema does not exist
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple schemas are found
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @todo: refactor this into find all
	 *
	 * @return Schema[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Schema>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags control security filtering behavior
	 */
	public function findMultiple(array $ids, bool $_rbac = true, bool $_multitenancy = true): array;

	/**
	 * Find multiple schemas by IDs using a single optimized query
	 *
	 * This method performs a single database query to fetch multiple schemas,
	 * register: * significantly improving performance compared to individual queries.
	 *
	 * @param array $ids Array of schema IDs to find
	 *
	 * @return Schema&Schema[]
	 *
	 * @psalm-return array<Entity&Schema>
	 */
	public function findMultipleOptimized(array $ids): array;

	/**
	 * Finds all schemas, files: with optional extension for statistics
	 *
	 * @param int|null $limit The limit of the results
	 * @param int|null $offset The offset of the results
	 * @param array|null $filters The filters to apply
	 * @param array|null $searchConditions The search conditions to apply
	 * @param array|null $searchParams The search parameters to apply
	 * @param array $_extend Optional array of extensions (e.g., ['@self.stats'])
	 * @param bool $_rbac Whether to apply RBAC permission checks (default: true)
	 * @param bool $_multitenancy Whether to apply multi-tenancy filtering (default: true)
	 *
	 * @return Schema[]
	 *
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @psalm-return                                  list<\OCA\OpenRegister\Db\Schema>
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Flags control security filtering behavior
	 *
	 * @deprecated Since this release; removed in the next major. Call SchemaMapper::listSchemas() with SchemaSearchConditions and a SchemaPage instead.
	 */
	public function findAll(
		?int $limit = null, ?int $offset = null, ?array $filters = [], ?array $searchConditions = [], ?array $searchParams = [],
		?array $_extend = [], bool $_rbac = true, bool $_multitenancy = true
	): array;

	/**
	 * The schemas of a listing; an unfiltered read of every row is answered once per request.
	 *
	 * @param SchemaSearchConditions $search The search conditions, ORed together, and their parameters.
	 * @param SchemaPage             $page   The limit, offset and column filters, and whether the organisation filter applies.
	 *
	 * @return list<Schema>
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	public function listSchemas(SchemaSearchConditions $search, SchemaPage $page): array;

	/**
	 * Every schema whose configuration carries a top-level key, without hydrating the rest.
	 *
	 * The same rows findAll() returns, kept to those whose decoded configuration
	 * has the key. The database narrows on the key's quoted name first, so a
	 * caller looking for one rare section (the calendar provider asks this on
	 * every calendar read) no longer builds every schema of the instance.
	 *
	 * @param string $key           The configuration key, e.g. 'calendarProvider'.
	 * @param bool   $_multitenancy Whether to apply multi-tenancy filtering (default: true).
	 *
	 * @return list<Schema> The schemas whose configuration has the key, by id.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Same tenancy flag as findAll()
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function findAllWithConfigurationKey(string $key, bool $_multitenancy = true): array;

	/**
	 * Every schema whose archive settings carry a top-level key, without hydrating the rest.
	 *
	 * @param string $key           The archive key, e.g. 'sourceRelation'.
	 * @param bool   $_multitenancy Whether to apply multi-tenancy filtering (default: true).
	 *
	 * @return list<Schema> The schemas whose archive settings have the key, by id.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Same tenancy flag as findAll()
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function findAllWithArchiveKey(string $key, bool $_multitenancy = true): array;
}//end interface
