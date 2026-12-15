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
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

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
	 * Returns complete objects with database-computed classification (created/updated/unchanged).
	 *
	 * @param array $insertObjects Objects to insert/upsert
	 * @param array $updateObjects Objects to update (legacy parameter)
	 * @param Register|null $register Optional register context
	 * @param Schema|null $schema Optional schema context
	 * @param bool $needsPreUpdateState Whether anything downstream will read the
	 *                                  pre-update rows (audit changeset or update
	 *                                  event). False narrows the fetch to the uuid.
	 *
	 * @return array Array of complete objects with object_status field
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Every parameter must stay optional: the method implements
	 *                                             AbstractObjectMapper::ultraFastBulkSave(array, array).
	 */
	public function ultraFastBulkSave(
		array $insertObjects = [], array $updateObjects = [], ?Register $register = null, ?Schema $schema = null,
		bool $needsPreUpdateState = true
	): array;
}//end interface
