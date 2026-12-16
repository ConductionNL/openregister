<?php

/**
 * ManagedRegisterFoldersInterface: Reads, creates and deletes the folder of a register.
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
use OCA\OpenRegister\Db\Register;
use OCP\Files\Folder;
use OCP\Files\NotPermittedException;
use OCP\IUser;

/**
 * Reads, creates and deletes the folder of a register.
 *
 * One role of ManagedFoldersInterface: a caller that needs only this role types against it.
 */
interface ManagedRegisterFoldersInterface {
	/**
	 * Create a register's folder and record its id.
	 *
	 * @param Register   $register    The register.
	 * @param IUser|null $currentUser Kept for callers.
	 *
	 * @return Folder The register folder.
	 *
	 * @throws Exception If folder creation fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function createRegisterFolderById(Register $register, ?IUser $currentUser = null): Folder;

	/**
	 * Remove the folder of a register whose row was just deleted.
	 *
	 * @param Register $register The register.
	 *
	 * @return bool True when the folder was removed.
	 *
	 * @throws NotPermittedException When Nextcloud refuses to delete the folder.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function deleteRegisterFolder(Register $register): bool;

	/**
	 * A register's folder, created when the stored id no longer resolves.
	 *
	 * @param Register $register The register.
	 *
	 * @return Folder|null The register folder, or null.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getRegisterFolderById(Register $register): ?Folder;
}//end interface
