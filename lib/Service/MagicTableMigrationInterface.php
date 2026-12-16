<?php

/**
 * MagicTableMigrationInterface: moving objects from blob storage to the magic table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Move the objects of a register and schema into their magic table.
 */
interface MagicTableMigrationInterface {

	/**
	 * Migrate objects from blob storage to a magic table.
	 *
	 * NOTE: Blob storage (ObjectEntityMapper) has been removed. Use the
	 * BlobMigrationJob background job instead, which reads directly from the
	 * raw objects table.
	 *
	 * @param Register $register The register.
	 * @param Schema $schema The schema.
	 * @param int $batchSize Number of objects per batch.
	 * @param bool $dryRun If true, report what would happen without changes.
	 *
	 * @return array Migration report indicating blob storage is no longer available.
	 *
	 * @spec exclude Deprecated no-op stub; blob storage retired, returns a static report pointing to BlobMigrationJob.
	 */
	public function migrateToMagicTable(
		Register $register,
		Schema $schema,
		int $batchSize,
		bool $dryRun,
	): array;
}//end interface
