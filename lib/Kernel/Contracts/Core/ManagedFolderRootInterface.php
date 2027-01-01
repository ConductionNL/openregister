<?php

/**
 * ManagedFolderRootInterface: The Open Registers root folder, plain folder creation, and the file service the folders are made with.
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

use Exception;
use OCP\Files\Folder;

/**
 * The Open Registers root folder, plain folder creation, and the file service the folders are made with.
 *
 * One role of ManagedFoldersInterface: a caller that needs only this role types against it.
 */
interface ManagedFolderRootInterface {
	/**
	 * Create a folder by path.
	 *
	 * @param string $folderPath The folder path to create.
	 *
	 * @return Folder The created folder node.
	 *
	 * @throws Exception If folder creation fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function createFolder(string $folderPath): Folder;

	/**
	 * The OpenRegister user's root folder.
	 *
	 * @return Folder The root folder.
	 *
	 * @throws Exception If the user folder cannot be accessed.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getOpenRegisterUserFolder(): Folder;

	/**
	 * Hand in the openregister file account; the file service passes itself as it is constructed.
	 *
	 * @param FileAccountInterface $fileService The file account.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function setFileService(FileAccountInterface $fileService): void;
}//end interface
