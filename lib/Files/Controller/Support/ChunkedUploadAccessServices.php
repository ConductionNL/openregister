<?php

/**
 * Who may add a file to an object, for the upload-in-parts API.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Files\Service\File\ObjectFileAccessInterface;
use OCA\OpenRegister\Service\Object\FileWriteGuardInterface;
use OCP\IUserSession;

/**
 * Bundles the object rule, the write guard and the signed-in caller of ChunkedUploadController.
 *
 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-2
 */
final class ChunkedUploadAccessServices {

	/**
	 * Bundle the services.
	 *
	 * @param ObjectFileAccessInterface        $access      The object rule: update on the object to add files.
	 * @param FileWriteGuardInterface $writeGuard  Refuses file writes on a frozen or archived object.
	 * @param IUserSession            $userSession The signed-in caller.
	 *
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-2
	 */
	public function __construct(
		public readonly ObjectFileAccessInterface $access,
		public readonly FileWriteGuardInterface $writeGuard,
		public readonly IUserSession $userSession,
	) {
	}//end __construct()
}//end class
