<?php

/**
 * The trash page and its recent-deletion counts across every magic table.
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
 * One page of deleted objects, and the deletions since given moments.
 *
 * Every method is described on the implementation of MagicCrossTableReaderInterface.
 */
interface MagicTrashPageInterface {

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
	 * @return array{total: int, since: array<string, int>, byDeleter: array<string, int>, oldest: \DateTimeImmutable|null}
	 *     The total, the count since each moment by its key, the count per deleting user and the oldest deletion.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-every-window-in-one-walk
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 */
	public function countDeletedSinceAcrossAllMagicTables(array $since, bool $_rbac = true, bool $_multitenancy = true): array;
}//end interface
