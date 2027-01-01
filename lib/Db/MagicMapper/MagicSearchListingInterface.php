<?php

/**
 * MagicSearchListingInterface: Searches objects, as a list or a page.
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

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Searches objects, as a list or a page.
 *
 * One role of MagicObjectSearchInterface: a caller that needs only this role types against it.
 */
interface MagicSearchListingInterface {
	/**
	 * Search objects.
	 *
	 * @param array $query Search query
	 * @param string|null $_activeOrgUuid Organisation UUID
	 * @param bool $_rbac Apply RBAC
	 * @param bool $_multitenancy Apply multitenancy
	 * @param array|null $ids Specific IDs
	 * @param string|null $uses Uses filter
	 *
	 * @return list<ObjectEntity>|int
	 *
	 * @psalm-suppress                              LessSpecificImplementedReturnType
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 *
	 * @deprecated Since this release; removed in the next major. Call searchBy() with a MagicSearchRequest instead.
	 */
	public function searchObjects(
		array $query = [], ?string $_activeOrgUuid = null, bool $_rbac = true, bool $_multitenancy = true, ?array $ids = null,
		?string $uses = null
	): array|int;

	/**
	 * Search objects of the register(s) and schema(s) the query names, as one timed select.
	 *
	 * @param MagicSearchRequest $search        The search parameters and the ids and relation to narrow to.
	 * @param bool               $_rbac         Whether to apply RBAC checks.
	 * @param bool               $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return array<int, ObjectEntity>|int The objects.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy), passed by name.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	public function searchBy(MagicSearchRequest $search, bool $_rbac=true, bool $_multitenancy=true): array|int;

	/**
	 * Optimized paginated search that loads register/schema once and performs both search and count.
	 *
	 * @param array $searchQuery Query for search (with _limit, _offset).
	 * @param array $countQuery Query for count (without pagination).
	 * @param string|null $_activeOrgUuid Active organization UUID.
	 * @param bool $_rbac Whether to apply RBAC.
	 * @param bool $_multitenancy Whether to apply multitenancy.
	 * @param array|null $ids Optional ID filter.
	 * @param string|null $uses Optional uses filter.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 *
	 * @deprecated Since this release; removed in the next major. Call MagicMapper::searchPaginatedBy() with a MagicPaginatedSearch instead.
	 */
	public function searchObjectsPaginated(
		array $searchQuery = [], array $countQuery = [], ?string $_activeOrgUuid = null, bool $_rbac = true, bool $_multitenancy = true,
		?array $ids = null, ?string $uses = null
	): array;

	/**
	 * Search one page of objects and count the total for a typed paginated search.
	 *
	 * @param MagicPaginatedSearch $search         The page query, the count query and the ids and relation to narrow to.
	 * @param bool                 $_rbac          Whether to apply RBAC checks.
	 * @param bool                 $_multitenancy  Whether to apply multitenancy filtering.
	 * @param string|null          $_activeOrgUuid Active organization UUID.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy), passed by name.
	 */
	public function searchPaginatedBy(MagicPaginatedSearch $search, bool $_rbac=true, bool $_multitenancy=true, ?string $_activeOrgUuid=null): array;
}//end interface
