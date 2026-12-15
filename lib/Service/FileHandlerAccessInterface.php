<?php

/**
 * FileHandlerAccessInterface: the handler accessors of FileService.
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

use OCA\OpenRegister\Files\Service\File\FileAuditHandlerInterface;
use OCA\OpenRegister\Service\File\FileBatchHandler;
use OCA\OpenRegister\Service\File\FileLockHandler;
use OCA\OpenRegister\Service\File\FilePreviewHandler;
use OCA\OpenRegister\Service\File\FileVersioningHandler;

/**
 * The audit, batch, lock, preview and versioning handlers FileService delegates to.
 *
 * A role of {@see FileServiceInterface}, which extends it.
 */
interface FileHandlerAccessInterface {

	/**
	 * Get the file audit handler.
	 *
	 * @return FileAuditHandlerInterface The audit handler.
	 */
	public function getAuditHandler(): FileAuditHandlerInterface;

	/**
	 * Get the file batch handler.
	 *
	 * @return FileBatchHandler The batch handler.
	 */
	public function getBatchHandler(): FileBatchHandler;

	/**
	 * Get the file lock handler.
	 *
	 * @return FileLockHandler The lock handler.
	 */
	public function getLockHandler(): FileLockHandler;

	/**
	 * Get the file preview handler.
	 *
	 * @return FilePreviewHandler The preview handler.
	 */
	public function getPreviewHandler(): FilePreviewHandler;

	/**
	 * Get the file versioning handler.
	 *
	 * @return FileVersioningHandler The versioning handler.
	 *
	 * @spec openspec/specs/content-versioning/spec.md
	 */
	public function getVersioningHandler(): FileVersioningHandler;
}//end interface
