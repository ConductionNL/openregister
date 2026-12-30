<?php

/**
 * MagicBulkWriterInterface: Saves and upserts objects in bulk.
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

use Exception;

/**
 * Saves and upserts objects in bulk.
 *
 * One role of MagicObjectWriterInterface: a caller that needs only this role types against it.
 */
interface MagicBulkWriterInterface {
	/**
	 * Perform bulk upsert operation on register+schema table
	 *
	 * This method provides high-performance bulk insert/update operations for dynamic tables.
	 * It delegates to MagicBulkHandler for the actual database operations.
	 *
	 * @param BulkUpsertCommand $command The rows, their register and schema, the target table
	 *                                   name, and whether anything downstream reads the
	 *                                   pre-update rows.
	 *
	 * @return array[] Array of complete objects with object_status field
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @psalm-return list<array<string, mixed>>
	 */
	public function bulkUpsert(BulkUpsertCommand $command): array;

	/**
	 * Ultra-fast bulk save operation with automatic routing.
	 *
	 * Saves a batch of new objects and returns complete objects with database-computed
	 * classification (created/updated/unchanged). Without a schema in the group, objects
	 * of different schemas are saved per register+schema.
	 *
	 * @param MagicBulkSaveGroup $group The objects, the pre-update-state flag and the
	 *                                  register and schema, if known.
	 *
	 * @return array Array of complete objects with object_status field
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	public function ultraFastBulkSaveGroup(MagicBulkSaveGroup $group): array;
}//end interface
