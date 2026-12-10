<?php

/**
 * FolderBindingCheckInterface: may a caller bind an object to the folder it supplies.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Service\File\FolderAccessCheck;
use OCP\Files\Folder;

/**
 * Checks a folder a caller supplies on save before the object is bound to it.
 *
 * Core asks (the save path, when the payload names a folder); file storage
 * answers. It is not ObjectFolderAccessInterface: that one re-validates a
 * folder openregister wrote, this one checks a folder a caller supplies.
 */
interface FolderBindingCheckInterface {

	/**
	 * The supplied folder, refused unless the acting user can read it through their own user folder.
	 *
	 * @param FolderAccessCheck $check The folder id, the acting user (null: the session user) and the object.
	 *
	 * @return Folder The folder the object may be bound to.
	 *
	 * @throws \OCA\OpenRegister\Exception\FolderAccessDeniedException When the folder cannot be resolved, is not a folder or is not readable.
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	public function assertFolderIsAccessible(FolderAccessCheck $check): Folder;
}//end interface
