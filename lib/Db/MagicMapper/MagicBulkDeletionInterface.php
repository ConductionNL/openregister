<?php

/**
 * MagicBulkDeletionInterface: Deletes or purges the objects of a register and schema, a table or a list of uuids.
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
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;

/**
 * Deletes or purges the objects of a register and schema, a table or a list of uuids.
 *
 * One role of MagicObjectDeletionInterface: a caller that needs only this role types against it.
 */
interface MagicBulkDeletionInterface {
	/**
	 * Delete all objects belonging to a specific schema from the magic table.
	 *
	 * This method performs an optimized bulk deletion from the magic table
	 * for all objects belonging to a given register/schema combination.
	 *
	 * @param Register $register The register context.
	 * @param Schema $schema The schema context.
	 * @param bool $hardDelete Whether to perform a hard delete (false: soft delete).
	 *
	 * @throws \Exception If deletion fails.
	 *
	 * @return int The number of objects deleted.
	 */
	public function deleteObjectsBySchema(Register $register, Schema $schema, bool $hardDelete): int;

	/**
	 * Mark every not yet deleted object of one register+schema table deleted.
	 *
	 * @param RegisterSchema $table The register and schema whose table to empty.
	 *
	 * @throws \Exception If deletion fails.
	 *
	 * @return int The number of objects deleted.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function softDeleteAllIn(RegisterSchema $table): int;

	/**
	 * Remove every row of one register+schema table.
	 *
	 * @param RegisterSchema $table The register and schema whose table to empty.
	 *
	 * @throws \Exception If deletion fails.
	 *
	 * @return int The number of objects deleted.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function hardDeleteAllIn(RegisterSchema $table): int;

	/**
	 * Hard-delete the rows of a register+schema table whose `_expires` has passed.
	 *
	 * The sweep for rows written through bulkUpsert() with an expiry, i.e. raw
	 * appends. There is no soft-delete and no audit entry: those rows never had
	 * either, and keeping expired telemetry as tombstones would defeat the
	 * retention the expiry expresses. Rows with a NULL `_expires` are never
	 * touched. A table that does not exist yet has nothing to purge and answers 0.
	 *
	 * @param Register $register The register context.
	 * @param Schema   $schema   The schema context.
	 *
	 * @return int The number of rows removed.
	 *
	 * @throws \Exception If the delete fails.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
	 */
	public function purgeExpired(Register $register, Schema $schema): int;

	/**
	 * Batch delete objects by UUID list from a register+schema magic table.
	 *
	 * Performs a single SQL statement for all UUIDs instead of one-by-one.
	 * Supports both soft delete (sets _deleted metadata) and hard delete.
	 *
	 * @param Register $register The register context.
	 * @param Schema $schema The schema context.
	 * @param array $uuids Array of object UUIDs to delete.
	 * @param bool $hardDelete Whether to hard delete instead of soft delete.
	 *
	 * @return int Number of objects deleted.
	 */
	public function deleteObjectsByUuids(Register $register, Schema $schema, array $uuids, bool $hardDelete): int;

	/**
	 * Delete multiple objects.
	 *
	 * @param array $uuids Object UUIDs to delete
	 * @param bool $hardDelete Whether to hard delete
	 *
	 * @return array Delete results
	 *
	 * @psalm-return list<mixed>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The signature is AbstractObjectMapper::deleteObjects(), which
	 *                                             ObjectEntityMapper and MagicMapper both implement; callers pass it by name.
	 */
	public function deleteObjects(array $uuids = [], bool $hardDelete = false): array;
}//end interface
