<?php

/**
 * FileHandlerSupportInterface: what the file handlers in lib/Service/File call back on FileService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface;

/**
 * Ownership, path, tag and share helpers the file handlers reach through FileService, on top of
 * the object-file and folder operations.
 *
 * Its own methods live in four role interfaces; a file handler that needs one role can depend on that role alone.
 */
interface FileHandlerSupportInterface extends
	ObjectFilesInterface,
	FileFolderServiceInterface,
	FileShareLinksInterface,
	FileHandlerPublicationInterface,
	FileTaggingInterface,
	FileHandlerContextInterface {
}//end interface
