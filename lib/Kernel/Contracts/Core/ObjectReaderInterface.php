<?php

/**
 * Core port: reading objects out of the register/schema tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use DateTime;
use OCA\OpenRegister\Db\MagicMapper\LinkedEntityRef;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicListRequest;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchRequest;
use OCA\OpenRegister\Db\MagicMapper\RelationBatchLookup;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectReadState;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;

/**
 * What a caller outside Core reads of the stored objects (core.md section 3.2).
 *
 * Implemented by Db/MagicMapper; the methods are the mapper's own, so the
 * access checks, the timing and the failures are the ones the mapper has today.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectReaderInterface {

	/**
	 * One object by id, uuid, slug or uri, in one table or across all of them.
	 *
	 * @param MagicIdentifierFind $find  The identifier, deleted flag and register scope.
	 * @param RegisterSchema|null $table The table to read, or null for every table.
	 *
	 * @return ObjectEntity
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findObject(MagicIdentifierFind $find, ?RegisterSchema $table=null): ObjectEntity;

	/**
	 * One object across every source, with the register and schema it was found in.
	 *
	 * @param string|int $identifier     The id, uuid, slug or uri.
	 * @param bool       $includeDeleted Whether a soft-deleted object counts.
	 * @param bool       $_rbac          Whether the caller's object rights narrow the lookup.
	 * @param bool       $_multitenancy  Whether the active organisation narrows the lookup.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findAcrossAllSources(string|int $identifier, bool $includeDeleted=false, bool $_rbac=true, bool $_multitenancy=true): array; // phpcs:ignore Generic.Files.LineLength.MaxExceeded -- the mapper's own signature, on one line.

	/**
	 * Several objects by id or uuid.
	 *
	 * @param array<int, int|string> $ids The ids or uuids.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findMultiple(array $ids): array;

	/**
	 * The objects of one schema, one page.
	 *
	 * @param int       $schemaId The schema id.
	 * @param ListQuery $listing  The page, filters and order.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findBySchemaListed(int $schemaId, ListQuery $listing): array;

	/**
	 * One object in one table.
	 *
	 * @param RegisterSchema      $table The table.
	 * @param MagicIdentifierFind $find  The identifier and deleted flag.
	 *
	 * @return ObjectEntity
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findInTable(RegisterSchema $table, MagicIdentifierFind $find): ObjectEntity;

	/**
	 * Every object of one table, one page.
	 *
	 * @param RegisterSchema $table   The table.
	 * @param ListQuery      $listing The page; unbounded by default.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findAllInRegisterSchemaTable(RegisterSchema $table, ListQuery $listing=new ListQuery(limit: ListQuery::UNBOUNDED)): array;

	/**
	 * How many objects of one table match a query, 0 when the count fails.
	 *
	 * @param RegisterSchema       $table The table.
	 * @param array<string, mixed> $query The filters, without pagination.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function countIn(RegisterSchema $table, array $query): int;

	/**
	 * A search over the tables the query names; a count when the query asks for one.
	 *
	 * @param MagicSearchRequest $search The query, ids and uses filter.
	 *
	 * @return array<int, ObjectEntity>|int
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function searchBy(MagicSearchRequest $search): array|int;

	/**
	 * The objects of a schema whose link column holds an entity id.
	 *
	 * @param Schema          $schema The schema.
	 * @param LinkedEntityRef $link   The column and the entity id.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findLinkedTo(Schema $schema, LinkedEntityRef $link): array;

	/**
	 * The names of the translatable properties of a schema.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function translatableProperties(Schema $schema): array;

	/**
	 * Whether and when a user last saw an object.
	 *
	 * @param string $userId     The user.
	 * @param string $objectUuid The object.
	 *
	 * @return ObjectReadState|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function readState(string $userId, string $objectUuid): ?ObjectReadState;

	/**
	 * Record that a user saw an object, at $seenAt or now; an existing read state is refreshed.
	 *
	 * @param string        $userId     The user.
	 * @param string        $objectUuid The object.
	 * @param string|null   $register   The object's register, when known.
	 * @param string|null   $schema     The object's schema, when known.
	 * @param DateTime|null $seenAt     When it was seen, or null for now.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function markSeen(string $userId, string $objectUuid, ?string $register=null, ?string $schema=null, ?DateTime $seenAt=null): void;

	/**
	 * Put an object back to unread for a user.
	 *
	 * @param string $userId     The user.
	 * @param string $objectUuid The object.
	 *
	 * @return bool Whether a read state was removed.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function markUnread(string $userId, string $objectUuid): bool;

	/**
	 * One object by id, uuid, slug or uri: the mapper's own timed find().
	 *
	 * Without a register and schema it searches every table. `$_rbac` and `$_multitenancy`
	 * false is a trusted internal read (an export, a sweep), as on the mapper.
	 *
	 * @param string|int    $identifier     The id, uuid, slug or uri.
	 * @param Register|null $register       The register whose table to search, if known.
	 * @param Schema|null   $schema         The schema whose table to search, if known.
	 * @param bool          $includeDeleted Whether a soft-deleted object counts.
	 * @param bool          $_rbac          Whether to apply the RBAC read check.
	 * @param bool          $_multitenancy  Whether to apply the tenant filter.
	 *
	 * @return ObjectEntity
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no object matches.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flags mirror the mapper-wide `_rbac` / `_multitenancy` convention.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function find(string|int $identifier, ?Register $register=null, ?Schema $schema=null, bool $includeDeleted=false, bool $_rbac=true, bool $_multitenancy=true): ObjectEntity; // phpcs:ignore Generic.Files.LineLength.MaxExceeded -- the mapper's own signature, on one line.

	/**
	 * The objects whose indexed `_relations` column holds this uuid, across every table.
	 *
	 * @param string $uuid The uuid referenced.
	 *
	 * @return list<ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findByRelationUsingRelationsColumn(string $uuid): array;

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
	 * The objects of one register+schema table a listing request selects.
	 *
	 * @param MagicListRequest $request The table, the listing and the ids to narrow to.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findAllListed(MagicListRequest $request): array;

	/**
	 * The objects with these uuids, every stored column filled, wherever they live.
	 *
	 * @param array<int, string> $uuids          The uuids.
	 * @param bool               $includeDeleted Whether deleted objects count.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findStoredAcrossAllMagicTables(array $uuids, bool $includeDeleted=false): array;

	/**
	 * The objects of one register+schema table whose relation field points at any of the uuids.
	 *
	 * @param RegisterSchemaRef   $ref    The register and schema ids.
	 * @param RelationBatchLookup $lookup The uuids and the relation field(s) to match.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findByRelationBatchIn(RegisterSchemaRef $ref, RelationBatchLookup $lookup): array;

	/**
	 * Count the objects of one register+schema table that match a query; a count that cannot be made throws instead of reading as 0.
	 *
	 * @param array<string, mixed> $query    Search parameters for filtering (excluding pagination).
	 * @param Register             $register The register context for table selection.
	 * @param Schema               $schema   The schema for table selection.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function countObjectsOrFail(array $query, Register $register, Schema $schema): int;
}//end interface
