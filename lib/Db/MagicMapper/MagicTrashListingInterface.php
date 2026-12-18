<?php

/**
 * The trash listing across every magic table.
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
 * Deleted objects as one list, and their total.
 *
 * Every method is described on the implementation of MagicCrossTableReaderInterface.
 */
interface MagicTrashListingInterface {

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
}//end interface
