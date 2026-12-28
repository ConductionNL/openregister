<?php

/**
 * The file tree FolderManagementHandler works in: the root folder and the mount cache.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCP\Files\Config\IUserMountCache;
use OCP\Files\IRootFolder;

/**
 * The file tree FolderManagementHandler works in: the root folder and the mount cache.
 *
 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-006
 */
final readonly class FolderTree {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IRootFolder     $rootFolder Root folder for file operations.
	 * @param IUserMountCache $mountCache Mount cache, to recognise a folder OpenRegister manages.
	 */
	public function __construct(
		public IRootFolder $rootFolder,
		public IUserMountCache $mountCache,
	) {
	}//end __construct()
}//end class
