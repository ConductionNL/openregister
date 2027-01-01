<?php

/**
 * FileActionHandlersInterface: the batch, preview and versioning handlers of the file actions.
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

use OCA\OpenRegister\Service\File\FileBatchHandler;
use OCA\OpenRegister\Service\File\FilePreviewHandler;
use OCA\OpenRegister\Service\File\FileVersioningHandler;

/**
 * The handlers FilesController's batch, preview and version actions run on.
 *
 * Held by {@see \OCA\OpenRegister\Service\File\FileLifecycleHandlers}, not by FileService, so the
 * file facade no longer hands its collaborators out.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
interface FileActionHandlersInterface {

	/**
	 * Get the file batch handler.
	 *
	 * @return FileBatchHandler The batch handler.
	 */
	public function getBatchHandler(): FileBatchHandler;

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
