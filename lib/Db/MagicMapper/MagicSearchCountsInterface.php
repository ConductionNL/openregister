<?php

/**
 * MagicSearchCountsInterface: Counts the objects a search, a filter or a schema without organisation matches.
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

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Counts the objects a search, a filter or a schema without organisation matches.
 *
 * One role of MagicObjectSearchInterface: a caller that needs only this role types against it.
 */
interface MagicSearchCountsInterface {
	/**
	 * Count search objects.
	 *
	 * @param array $query Search query
	 * @param string|null $_activeOrgUuid Organisation UUID
	 * @param bool $_rbac Apply RBAC
	 * @param bool $_multitenancy Apply multitenancy
	 * @param array|null $ids Specific IDs
	 * @param string|null $uses Uses filter
	 *
	 * @return int Object count
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 *
	 * @deprecated Since this release; removed in the next major. Call MagicMapper::countBy() with a MagicSearchRequest instead.
	 */
	public function countSearchObjects(
		array $query = [], ?string $_activeOrgUuid = null, bool $_rbac = true, bool $_multitenancy = true, ?array $ids = null,
		?string $uses = null
	): int;

	/**
	 * Count all objects with optional filtering.
	 *
	 * @param array|null $_filters Filters
	 * @param Schema|null $schema Schema filter
	 * @param Register|null $register Register filter
	 *
	 * @return int Object count
	 */
	public function countAll(?array $_filters = null, ?Schema $schema = null, ?Register $register = null): int;

	/**
	 * Count the rows with no organisation in every table of a schema that match the filters.
	 *
	 * Ignores RBAC and any active organisation context.
	 *
	 * @param array  $filters The filters.
	 * @param Schema $schema  The schema.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	public function countOrganisationless(array $filters, Schema $schema): int;

	/**
	 * Count the objects a typed search request matches.
	 *
	 * @param MagicSearchRequest $search        The search parameters and the ids and relation to narrow to.
	 * @param bool               $_rbac         Whether to apply RBAC checks.
	 * @param bool               $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy), passed by name.
	 */
	public function countBy(MagicSearchRequest $search, bool $_rbac=true, bool $_multitenancy=true): int;
}//end interface
