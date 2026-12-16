<?php

/**
 * FileAttachmentChangesInterface: attached-file moves and metadata of FileService.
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

use OCA\OpenRegister\Service\File\FileMetadataChange;
use OCA\OpenRegister\Service\File\FileRename;
use OCA\OpenRegister\Service\File\FileTransfer;
use OCP\Files\File;

/**
 * Copying, moving and renaming an attached file, and changing its metadata.
 *
 * A role of {@see FileServiceInterface}, which extends it.
 */
interface FileAttachmentChangesInterface {

	/**
	 * Copy a file to another object.
	 *
	 * @param FileTransfer $transfer The source object, the source file ID and the target object.
	 *
	 * @return File The new file copy.
	 *
	 * @throws \Exception If the copy fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function copyAttachedFile(FileTransfer $transfer): File;

	/**
	 * Move a file to another object (copy + delete source).
	 *
	 * @param FileTransfer $transfer The source object, the source file ID and the target object.
	 *
	 * @return File The moved file.
	 *
	 * @throws \Exception If the move fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function moveAttachedFile(FileTransfer $transfer): File;

	/**
	 * Rename a file attached to an object.
	 *
	 * @param FileRename $rename The parent object entity, the file ID and the new file name.
	 *
	 * @return File The renamed file.
	 *
	 * @throws \Exception If the rename fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function renameAttachedFile(FileRename $rename): File;

	/**
	 * Update a file's OpenRegister-side metadata.
	 *
	 * Fronts `UpdateFileHandler::updateFileMetadata()` the same way this
	 * service already fronts `overwriteFile()`, so the controller keeps talking to
	 * one collaborator instead of reaching through this one to the handler.
	 *
	 * @param FileMetadataChange $change The Nextcloud filecache fileid and the new description, category and labels
	 *                                   ('' or [] clears, null skips).
	 *
	 * @return \OCA\OpenRegister\Files\Db\File The persisted metadata row.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function changeFileMetadata(FileMetadataChange $change): \OCA\OpenRegister\Files\Db\File;
}//end interface
