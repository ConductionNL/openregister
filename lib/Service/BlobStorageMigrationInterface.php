<?php

/**
 * BlobStorageMigrationInterface: moving objects from the magic table back to blob storage.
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
 * Move the objects of a register and schema back to blob storage.
 */
interface BlobStorageMigrationInterface {

	/**
	 * Migrate objects from a magic table to blob storage.
	 *
	 * NOTE: Blob storage (ObjectEntityMapper) has been removed. Reverse migration
	 * to blob storage is no longer supported.
	 *
	 * @param Register $register The register.
	 * @param Schema $schema The schema.
	 * @param int $batchSize Number of objects per batch.
	 * @param bool $dryRun If true, report what would happen without changes.
	 *
	 * @return array Migration report indicating blob storage is no longer available.
	 *
	 * @spec exclude Deprecated no-op stub; reverse migration to retired blob storage is no longer supported.
	 */
	public function migrateToBlobStorage(
		Register $register,
		Schema $schema,
		int $batchSize,
		bool $dryRun,
	): array;
}//end interface
