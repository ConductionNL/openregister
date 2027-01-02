<?php

/**
 * MigrationPackServiceInterface: what callers outside the Service component ask of MigrationPackService.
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

use OCA\OpenRegister\Service\MigrationPack\MigrationPackBuiltinsInterface;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackReaderInterface;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackWriterInterface;

/**
 * Stores migration pack definitions.
 *
 * The union of three roles under Service/MigrationPack, one of which narrows the builtin-packs
 * port; a caller may depend on the thinnest one that covers its use. Previewing and importing a
 * pack document is {@see \OCA\OpenRegister\Service\MigrationPack\MigrationPackImportInterface},
 * implemented by {@see \OCA\OpenRegister\Service\MigrationPack\MigrationPackDocuments}.
 */
interface MigrationPackServiceInterface extends
	MigrationPackReaderInterface,
	MigrationPackWriterInterface,
	MigrationPackBuiltinsInterface
{
}//end interface
