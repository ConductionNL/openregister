<?php

/**
 * The caller of the file sidebar API and the root folder their files are opened from.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/files-sidebar-tabs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCP\Files\IRootFolder;
use OCP\IUserSession;

/**
 * The caller and the root folder a caller's file is opened from.
 *
 * The two travel together into the per-user file access check, so they sit in one value object
 * and FileSidebarControllerServices keeps four parameters.
 *
 * @spec openspec/specs/files-sidebar-tabs/spec.md
 */
final readonly class FileSidebarCaller {
	/**
	 * Bundle the caller and the root folder.
	 *
	 * @param IRootFolder  $rootFolder  Root folder for per-user file access checks.
	 * @param IUserSession $userSession The caller whose file access is checked.
	 *
	 * @spec openspec/specs/files-sidebar-tabs/spec.md
	 */
	public function __construct(
		public IRootFolder $rootFolder,
		public IUserSession $userSession,
	) {
	}//end __construct()
}//end class
