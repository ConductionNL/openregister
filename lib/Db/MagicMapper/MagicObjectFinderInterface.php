<?php

/**
 * MagicObjectFinderInterface: Finds objects by identifier, in one table or across every source.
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
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;

/**
 * Finds objects by identifier, in one table or across every source.
 *
 * One role of MagicMapperInterface: a caller that needs only this role types against it.
 */
interface MagicObjectFinderInterface {
	/**
	 * Find an object entity by identifier (ID, UUID, slug, or URI).
	 *
	 * When register+schema context is available, searches the specific magic table.
	 * Otherwise searches across all magic tables.
	 *
	 * @param string|int $identifier Object identifier (ID, UUID, slug, or URI).
	 * @param Register|null $register Optional register to filter by.
	 * @param Schema|null $schema Optional schema to filter by.
	 * @param bool $includeDeleted Whether to include deleted objects.
	 * @param bool $_rbac Whether to apply RBAC checks (default: true).
	 * @param bool $_multitenancy Whether to apply multitenancy filtering (default: true).
	 *
	 * @return ObjectEntity The found object.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If object not found.
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple objects found.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 *
	 * @deprecated Since this release; removed in the next major. Call findObject() with a MagicIdentifierFind instead.
	 */
	public function find(
		string|int $identifier, ?Register $register = null, ?Schema $schema = null, bool $includeDeleted = false, bool $_rbac = true,
		bool $_multitenancy = true
	): ObjectEntity;

	/**
	 * Find an object by identifier, as one timed select: in its register+schema table when given, else across the magic tables.
	 *
	 * @param MagicIdentifierFind $find          The identifier, whether deleted objects count and, without a table, the register to narrow to.
	 * @param RegisterSchema|null $table         The register and schema whose table to search, or null to scan.
	 * @param bool                $_rbac         Whether to apply RBAC checks.
	 * @param bool                $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return ObjectEntity The found object.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If object not found.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy), passed by name.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	public function findObject(MagicIdentifierFind $find, ?RegisterSchema $table=null, bool $_rbac=true, bool $_multitenancy=true): ObjectEntity;

	/**
	 * Find an object by identifier in any magic table.
	 *
	 * @param MagicIdentifierFind $find          The identifier, whether deleted objects count, and the register to scan.
	 * @param bool                $_rbac         Whether to apply RBAC checks.
	 * @param bool                $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return array{object: ObjectEntity, register: Register|null, schema: Schema|null}
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If object not found in any source.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy), passed by name.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	public function findAcross(MagicIdentifierFind $find, bool $_rbac=true, bool $_multitenancy=true): array;

	/**
	 * Find all ObjectEntities of one register+schema table with filtering, pagination, ids, search and relation narrowing.
	 *
	 * @param MagicListRequest $request The table, the listing (limit unbounded for all rows) and the ids and relation to narrow to.
	 *
	 * @return ObjectEntity[]
	 *
	 * @throws \OCP\DB\Exception If a database error occurs.
	 *
	 * @psalm-return list<ObjectEntity>
	 */
	public function findAllListed(MagicListRequest $request): array;

	/**
	 * Find multiple objects by their IDs or UUIDs.
	 *
	 * @param array $ids Array of IDs or UUIDs.
	 *
	 * @return ObjectEntity[]
	 *
	 * @psalm-return list<ObjectEntity>
	 */
	public function findMultiple(array $ids): array;

	/**
	 * Find one live object by id, uuid or slug, in its table when given, else across the tables.
	 *
	 * With the RBAC and multitenancy filters: the mapper's own timed find().
	 *
	 * @param string|int          $identifier The id, uuid or slug.
	 * @param RegisterSchema|null $table      The register and schema whose table to search, or null to scan.
	 *
	 * @return ObjectEntity
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findOne(string|int $identifier, ?RegisterSchema $table=null): ObjectEntity;

	/**
	 * The same lookup as findOne() without the RBAC and multitenancy filters, for system work (sweeps, jobs, review outcomes).
	 *
	 * @param string|int          $identifier The id, uuid or slug.
	 * @param RegisterSchema|null $table      The register and schema whose table to search, or null to scan.
	 *
	 * @return ObjectEntity
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findUnscoped(string|int $identifier, ?RegisterSchema $table=null): ObjectEntity;

	/**
	 * Find all objects for a given schema.
	 *
	 * Searches across all magic tables that belong to the given schema.
	 *
	 * PERF-13: the optional $limit/$offset/$filter arguments are pushed down
	 * into SQL (via findAllInRegisterSchemaTable) so callers that only need a
	 * bounded/filtered slice no longer pull every row of the schema into PHP.
	 * They are optional and default to the previous unbounded full-table read,
	 * so existing callers are unaffected.
	 *
	 * @param int $schemaId Schema ID.
	 * @param int|null $limit Optional maximum number of rows (pushed to SQL).
	 * @param int|null $offset Optional rows to skip for pagination (pushed to SQL).
	 * @param array|null $filter Optional filter criteria (pushed to SQL).
	 *
	 * @return ObjectEntity[]
	 *
	 * @psalm-return list<ObjectEntity>
	 */
	public function findBySchema(int $schemaId, ?int $limit = null, ?int $offset = null, ?array $filter = null): array;

}//end interface
