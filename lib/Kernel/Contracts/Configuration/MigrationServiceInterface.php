<?php

/**
 * MigrationServiceInterface: what callers outside the Service component ask of MigrationService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Configuration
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

namespace OCA\OpenRegister\Kernel\Contracts\Configuration;

use OCA\OpenRegister\Service\BlobStorageMigrationInterface;
use OCA\OpenRegister\Service\MagicTableMigrationInterface;
use OCA\OpenRegister\Service\StorageMigrationStatusInterface;

/**
 * Moves a schema's objects between blob storage and its magic table.
 *
 * The union of three role interfaces; a caller that needs one role can depend on that role alone.
 */
interface MigrationServiceInterface extends
	StorageMigrationStatusInterface,
	MagicTableMigrationInterface,
	BlobStorageMigrationInterface {
}//end interface
