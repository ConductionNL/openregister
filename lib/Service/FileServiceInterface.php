<?php

/**
 * FileServiceInterface: what callers outside the Service component use of FileService.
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
use OCA\OpenRegister\Kernel\Contracts\Core\FileTagCatalogueInterface;

/**
 * The file operations controllers and the Files component call on FileService.
 *
 * It names FileReaderInterface and FileWriterInterface as well as ObjectFilesInterface,
 * whose read and write halves are the Core ports those two extend.
 */
interface FileServiceInterface extends
	ObjectFilesInterface, FileReaderInterface, FileWriterInterface, FileFolderServiceInterface,
	FileTagCatalogueInterface, FileHandlerAccessInterface, FileAnonymizationInterface,
	FileAttachmentChangesInterface, FileContentInterface
{
}//end interface
