<?php

/**
 * The handlers that follow a file through its life.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Service\FileActionHandlersInterface;

/**
 * The history, batch and preview handlers of the file service.
 *
 * Also what FilesController's batch, preview and version actions run on, so FileService
 * does not hand these collaborators out.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class FileLifecycleHandlers implements FileActionHandlersInterface {
	/**
	 * Bundle the collaborators.
	 *
	 * @param FileHistoryHandlers $history            The versioning, lock and audit handlers
	 * @param FileBatchHandler    $fileBatchHandler   File batch handler
	 * @param FilePreviewHandler  $filePreviewHandler File preview handler
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly FileHistoryHandlers $history,
		public readonly FileBatchHandler $fileBatchHandler,
		public readonly FilePreviewHandler $filePreviewHandler,
	) {
	}//end __construct()

	/**
	 * Get the file batch handler.
	 *
	 * @return FileBatchHandler The batch handler.
	 */
	#[\Override]
	public function getBatchHandler(): FileBatchHandler {
		return $this->fileBatchHandler;
	}//end getBatchHandler()

	/**
	 * Get the file preview handler.
	 *
	 * @return FilePreviewHandler The preview handler.
	 */
	#[\Override]
	public function getPreviewHandler(): FilePreviewHandler {
		return $this->filePreviewHandler;
	}//end getPreviewHandler()

	/**
	 * Get the file versioning handler.
	 *
	 * @return FileVersioningHandler The versioning handler.
	 *
	 * @spec openspec/specs/content-versioning/spec.md
	 */
	#[\Override]
	public function getVersioningHandler(): FileVersioningHandler {
		return $this->history->fileVerHandler;
	}//end getVersioningHandler()
}//end class
