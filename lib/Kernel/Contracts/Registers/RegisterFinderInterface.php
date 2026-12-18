<?php

/**
 * RegisterFinderInterface: one role of RegisterMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Registers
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

namespace OCA\OpenRegister\Kernel\Contracts\Registers;

use OCA\OpenRegister\Db\Register;

/**
 * Find registers by id, one or many, through the request's find cache.
 *
 * A role of {@see \OCA\OpenRegister\Db\RegisterMapperInterface}, which extends it.
 */
interface RegisterFinderInterface {

	/**
	 * Load the registers with the given ids in one query, for find() without the organisation filter.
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
	 * Find a register by its ID, with optional extension for statistics
	 *
	 * Includes RBAC and organisation filtering for multi-tenancy.
	 *
	 * @param int|string $id The ID of the register to find
	 * @param bool $_rbac Whether to apply RBAC permission checks (default: true)
	 * @param bool $_multitenancy Whether to apply multi-tenancy filtering (default: true)
	 *
	 * @return Register The found register, possibly with stats
	 *
	 * @throws \Exception If RBAC permission check fails
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Flags control security filtering behavior
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	public function find(string|int $id, bool $_rbac = true, bool $_multitenancy = true): Register;

	/**
	 * Clear the request-scoped find cache for a specific register
	 *
	 * Used by the runtime-schema-api CRUD path to drop the in-memory
	 * cache entry after a mutation, so the next find() call re-reads
	 * from the database. Clears every cache key that referenced the
	 * given register (by id, uuid, slug) across both RBAC/multi-tenancy
	 * flag combinations.
	 *
	 * @param int $registerId The register ID to drop from the find cache.
	 *
	 * @return void
	 */
	public function clearFindCache(int $registerId): void;

	/**
	 * Finds multiple registers by id
	 *
	 * @param array $ids The ids of the registers
	 * @param bool $_rbac Whether to apply RBAC permission checks (default: true)
	 * @param bool $_multitenancy Whether to apply multi-tenancy filtering (default: true)
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If a register does not exist
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple registers are found
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @todo: refactor this into find all
	 *
	 * @return Register[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Register>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags control security filtering behavior
	 */
	public function findMultiple(array $ids, bool $_rbac = true, bool $_multitenancy = true): array;

	/**
	 * Find multiple registers by IDs using a single optimized query
	 *
	 * This method performs a single database query to fetch multiple registers,
	 * register: * significantly improving performance compared to individual queries.
	 *
	 * @param array $ids Array of register IDs to find.
	 *
	 * @return Register&Register[]
	 *
	 * @psalm-return array<Entity&Register>
	 */
	public function findMultipleOptimized(array $ids): array;
}//end interface
