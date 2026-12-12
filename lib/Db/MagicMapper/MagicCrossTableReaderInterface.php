<?php

/**
 * MagicCrossTableReaderInterface: Reads and counts objects across every magic table at once.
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
use OCA\OpenRegister\Db\Schema;
use OCP\AppFramework\Db\DoesNotExistException;
use RuntimeException;

/**
 * Reads and counts objects across every magic table at once.
 *
 * One role of MagicMapperInterface: a caller that needs only this role types against it.
 */
interface MagicCrossTableReaderInterface {
	/**
	 * Find multiple objects by UUIDs across ALL magic tables.
	 *
	 * This method efficiently searches all magic tables for multiple UUIDs in batch.
	 * It's optimized for performance by searching all UUIDs in each table with a single query.
	 *
	 * @param array          $uuids           Array of UUIDs to search for.
	 * @param bool           $includeDeleted  Whether to include soft-deleted objects.
	 * @param int|null       $registerIdScope Only look in this register's tables (null: every table).
	 * @param list<int>|null $schemaIdScope   Only look in these schemas' tables, in any register (null: every schema).
	 *
	 * @return ObjectEntity[] Array of found objects (may be fewer than requested if some not found).
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 */
	public function findMultipleAcrossAllMagicTables(
		array $uuids,
		bool $includeDeleted = false,
		?int $registerIdScope = null,
		?array $schemaIdScope = null,
	): array;

	/**
	 * Find objects by uuid across all magic tables, each with every stored column.
	 *
	 * @param array $uuids          The uuids to search for.
	 * @param bool  $includeDeleted Whether to include soft-deleted objects.
	 *
	 * @return ObjectEntity[] The found objects (may be fewer than requested).
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 */
	public function findStoredAcrossAllMagicTables(array $uuids, bool $includeDeleted = false): array;

	/**
	 * Find all soft-deleted objects across ALL magic tables.
	 *
	 * Objects live in per-register/schema magic tables, so there is no single
	 * table to query for `/api/deleted`. This scans every magic table for rows
	 * whose `_deleted` marker is set and returns them newest-first. Replaces the
	 * broken register/schema-less `searchObjectsPaginated()` path which always
	 * fell through to an empty result.
	 *
	 * Each table is narrowed IN THE QUERY to the rows the caller may read, with
	 * the same organisation and RBAC filters the object list applies
	 * ({@see MagicSearchHandler::applyAccessControlToQuery()}), so a trashed
	 * object is never shown to someone who could not read it before it was
	 * deleted, and the total the count answers matches the pages this returns
	 * (openregister#4078). A table whose schema cannot be resolved is skipped:
	 * whether the caller may read it cannot be answered, and the answer is no.
	 *
	 * @param int|null $limit Maximum rows to return.
	 * @param int|null $offset Rows to skip (pagination).
	 * @param bool $_rbac Apply the schema's read rules for the caller (false only for an admin or system caller).
	 * @param bool $_multitenancy Apply the organisation boundary for the caller.
	 * @param DeletedFilter|null $filter Only this register, schema and deletion window; null reads the whole bin.
	 *
	 * @return ObjectEntity[] Soft-deleted objects across all magic tables.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 */
	public function findDeletedAcrossAllMagicTables(
		?int $limit = null,
		?int $offset = null,
		bool $_rbac = true,
		bool $_multitenancy = true,
		?DeletedFilter $filter = null,
	): array;

	/**
	 * One page of the soft-deleted objects the caller may read, with how many there are in all, from one walk.
	 *
	 * The page is what {@see findDeletedAcrossAllMagicTables()} answers for the
	 * same arguments; the total is the number of objects that walk found before
	 * it took the page, so it never counts a row the listing would not return.
	 *
	 * @param int|null           $limit         Maximum rows to return.
	 * @param int|null           $offset        Rows to skip (pagination).
	 * @param bool               $_rbac         Apply the schema's read rules for the caller (false only for an admin or system caller).
	 * @param bool               $_multitenancy Apply the organisation boundary for the caller.
	 * @param DeletedFilter|null $filter        Only this register, schema and deletion window; null reads the whole bin.
	 *
	 * @return array{objects: ObjectEntity[], total: int} The page and the number of deleted objects in all.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-the-trash-list-reads-its-page-and-its-total-in-one-walk
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 */
	public function findDeletedPageAcrossAllMagicTables(
		?int $limit = null,
		?int $offset = null,
		bool $_rbac = true,
		bool $_multitenancy = true,
		?DeletedFilter $filter = null,
	): array;

	/**
	 * Count all soft-deleted objects across ALL magic tables.
	 *
	 * Narrowed per table exactly as {@see findDeletedAcrossAllMagicTables()}
	 * is, so the total never counts a row the listing would not return.
	 *
	 * @param bool $_rbac Apply the schema's read rules for the caller (false only for an admin or system caller).
	 * @param bool $_multitenancy Apply the organisation boundary for the caller.
	 * @param DeletedFilter|null $filter The same filter the listing applies, so the total matches its rows.
	 *
	 * @return int Total soft-deleted object count.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 */
	public function countDeletedAcrossAllMagicTables(bool $_rbac = true, bool $_multitenancy = true, ?DeletedFilter $filter = null): int;

	/**
	 * How many soft-deleted objects the caller may read, in all and since each given moment, from one walk.
	 *
	 * The total is what {@see countDeletedAcrossAllMagicTables()} answers
	 * without a filter; the count since a moment is what it answers with that
	 * moment as the deletion window.
	 *
	 * @param array<string, \DateTimeImmutable> $since         The moments, by the key their count is answered under.
	 * @param bool                               $_rbac         Apply the schema's read rules for the caller (false only for an admin or system caller).
	 * @param bool                               $_multitenancy Apply the organisation boundary for the caller.
	 *
	 * The same walk also answers how many of the markers each deleting user
	 * wrote, and the earliest deletion moment among them (null for an empty trash).
	 *
	 * @return array{total: int, since: array<string, int>, byDeleter: array<string, int>, oldest: \DateTimeImmutable|null} The total, the count since each moment by its key, the count per deleting user and the oldest deletion.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-every-window-in-one-walk
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 */
	public function countDeletedSinceAcrossAllMagicTables(array $since, bool $_rbac = true, bool $_multitenancy = true): array;

	/**
	 * Find all objects across ALL magic tables that have the given UUID in their relations.
	 *
	 * This method searches across all magic tables to find objects that reference the given UUID.
	 * Relations are stored as JSON objects like {"fieldName": "uuid", ...}.
	 *
	 * @param string $uuid The UUID to search for in relations.
	 * @param bool $includeDeleted Whether to include deleted objects.
	 *
	 * @return ObjectEntity[] Array of found ObjectEntity objects.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 */
	public function findByRelationAcrossAllMagicTables(string $uuid, bool $includeDeleted = false): array;

	/**
	 * The magic tables with a live row whose relations mention the uuid anywhere, in one query.
	 *
	 * A superset of the rows any relation filter on the uuid matches (exact or
	 * as the end of a URL), for a caller that then reads only these tables.
	 *
	 * @param string $uuid The referenced uuid.
	 *
	 * @return array<string, array{registerId: int, schemaId: int}>|null By full table name; null when the probe failed.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md#requirement-any-object-reads-the-records-that-reference-it-req-ohc-001
	 */
	public function tablesRelatingTo(string $uuid): ?array;

	/**
	 * The file ids of the object folders that belong to one organisation.
	 *
	 * Scans every magic table for live rows whose `_organisation` is the given
	 * uuid and returns their distinct numeric `_folder` values. Not narrowed to
	 * a caller: it measures the organisation, and the caller decides who may
	 * see the measurement.
	 *
	 * @param string $organisationUuid The organisation uuid.
	 *
	 * @return list<int> The folder file ids.
	 *
	 * @throws RuntimeException When a table could not be read: a sum over the tables that could be read would
	 *                           be too low and look measured, so the whole measurement fails (and is logged).
	 *
	 * @spec openspec/specs/organisation-usage-measured/spec.md
	 */
	public function findFolderIdsByOrganisation(string $organisationUuid): array;

	/**
	 * The stored folder file id of each live object, by uuid.
	 *
	 * @param string[] $uuids The object uuids.
	 *
	 * @return array<string, int> Uuid => folder file id; objects without a numeric folder are absent.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function findFolderIdsByUuids(array $uuids): array;

	/**
	 * Count an organisation's live objects across the magic tables, of the
	 * given schemas only when ids are given.
	 *
	 * A table that cannot be read fails the count after the scan, naming the
	 * tables, so a caller never shows a figure that is too low.
	 *
	 * @param string          $organisationUuid The organisation.
	 * @param array<int, int> $schemaIds        The schemas to count; empty counts every schema.
	 *
	 * @return int The number of live objects.
	 *
	 * @throws RuntimeException When a table could not be read.
	 *
	 * @spec openspec/specs/organisation-quota/spec.md#requirement-an-organisation-quota-limits-its-users-and-its-objects
	 */
	public function countObjectsByOrganisation(string $organisationUuid, array $schemaIds=[]): int;

	/**
	 * Search across multiple register+schema tables simultaneously.
	 *
	 * This method performs a cross-table search by:
	 * 1. Querying each register+schema table separately with fuzzy search.
	 * 2. Combining results using array merge (since we can't easily UNION with different schemas).
	 * 3. Sorting by relevance score globally.
	 *
	 * @param array $query Search parameters including _search term.
	 * @param array $registerSchemaPairs Array of ['register' => Register, 'schema' => Schema] pairs.
	 *
	 * @return array Array of ObjectEntity objects from all tables, sorted by relevance.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-cross-table-searches-honour-the-recent-lens-like-one-schema
	 */
	public function searchAcrossMultipleTables(array $query, array $registerSchemaPairs): array;

	/**
	 * Count every row a cross-table search matches, before paging.
	 *
	 * Follows the search's own path, so the total and the rows agree on
	 * every filter: the UNION path is counted with one `SUM` over `COUNT(*)`
	 * arms built from the same WHERE as its search arms (one statement per
	 * UNION_ARM_BATCH_SIZE tables), the sequential path by summing the
	 * single-table count it pages with.
	 *
	 * @param array $query               Search parameters (`_limit` and `_offset` are ignored).
	 * @param array $registerSchemaPairs Array of ['register' => Register, 'schema' => Schema] pairs.
	 *
	 * @return int The number of matching rows across all tables.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-limit-supports-an-explicit-unlimited-value
	 */
	public function countAcrossMultipleTables(array $query, array $registerSchemaPairs): int;

	/**
	 * Find an object across all magic tables without knowing register/schema upfront.
	 *
	 * This method searches all existing magic tables for an object by its identifier.
	 * It's useful for operations like lock/unlock where the caller doesn't know
	 * which storage backend contains the object.
	 *
	 * @param MagicIdentifierFind $find          The identifier, whether deleted objects count, and the register
	 *                                           to narrow to: a caller that named a register has already said
	 *                                           where the object lives, and null keeps the scan over every table.
	 * @param bool                $_rbac         Whether to apply RBAC checks.
	 * @param bool                $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return array{object: ObjectEntity, register: Register|null, schema: Schema|null}
	 * @throws DoesNotExistException If the object is in no magic table.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 */
	public function findAcross(MagicIdentifierFind $find, bool $_rbac=true, bool $_multitenancy=true): array;
}//end interface
