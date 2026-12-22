<?php

/**
 * Reads of objects by uuid or relation across every magic table.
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
 * Finds objects by uuid or by relation, wherever their schema stores them.
 *
 * Every method is described on the implementation of MagicCrossTableReaderInterface.
 */
interface MagicUuidReaderInterface {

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
	 * Soft-deleted objects are left out.
	 *
	 * @param array $uuids The uuids to search for.
	 *
	 * @return ObjectEntity[] The found objects (may be fewer than requested).
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	public function findStoredAcrossAllMagicTables(array $uuids): array;

	/**
	 * Find objects by uuid across all magic tables, each with every stored column, soft-deleted ones included.
	 *
	 * @param array $uuids The uuids to search for.
	 *
	 * @return ObjectEntity[] The found objects (may be fewer than requested).
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	public function findStoredAcrossAllMagicTablesIncludingDeleted(array $uuids): array;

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
}//end interface
