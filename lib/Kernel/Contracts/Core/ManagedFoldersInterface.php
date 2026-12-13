<?php
/**
 * ManagedFoldersInterface: the folders OpenRegister manages for registers and objects.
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
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Service\File\FolderAccessCheck;
use OCA\OpenRegister\Service\File\ObjectFolderOptions;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\Files\NotPermittedException;
use OCP\IUser;

/**
 * The register and object folders under "Open Registers", as the file service and its handlers read, create
 * and re-validate them.
 *
 * Core owns the folder tree (FolderManagementHandler); file storage asks through this contract.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
interface ManagedFoldersInterface {

	/**
	 * Re-validate a folder binding OpenRegister itself stored.
	 *
	 * @param FolderAccessCheck $check The stored folder id, the acting user and the object it belongs to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function assertManagedFolderIsAccessible(FolderAccessCheck $check): void;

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
	 * Create (or return) an object's folder nested under its register folder.
	 *
	 * @param ObjectEntity|string      $objectEntity The object, or its uuid.
	 * @param ObjectFolderOptions|null $options      The current user, and the register when the object does not name it.
	 *
	 * @return Folder The created or existing folder.
	 *
	 * @throws Exception If folder creation fails.
	 * @throws NotPermittedException If folder creation is not permitted.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function createObjectFolderById(ObjectEntity|string $objectEntity, ?ObjectFolderOptions $options=null): Folder;

	/**
	 * Create an object's folder and return its id without updating the object.
	 *
	 * @param ObjectEntity $objectEntity The object.
	 * @param IUser|null   $currentUser  The current user.
	 *
	 * @return int The folder id.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function createObjectFolderWithoutUpdate(ObjectEntity $objectEntity, ?IUser $currentUser = null): int;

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
	 * A node in the managed tree, looked up in the openregister account's home.
	 *
	 * @param int $nodeId The node id.
	 *
	 * @return Node|null The managed node, or null.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getManagedNodeById(int $nodeId): ?Node;

	/**
	 * A file or folder node by its id.
	 *
	 * @param int $nodeId The node id.
	 *
	 * @return Node|null The node, or null when it is not found.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getNodeById(int $nodeId): ?Node;

	/**
	 * An object's folder.
	 *
	 * @param ObjectEntity|string $objectEntity The object, or its uuid.
	 * @param int|string|null     $registerId   The object's register.
	 *
	 * @return Folder|null The folder, or null when it is not found.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getObjectFolder(ObjectEntity|string $objectEntity, int|string|null $registerId = null): ?Folder;

	/**
	 * The object a managed file belongs to.
	 *
	 * @param Node $file The file.
	 *
	 * @return ObjectEntity|null The object, or null when no object owns the file.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getObjectForFile(Node $file): ?ObjectEntity;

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
	 * A register's folder, created when the stored id no longer resolves.
	 *
	 * @param Register $register The register.
	 *
	 * @return Folder|null The register folder, or null.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getRegisterFolderById(Register $register): ?Folder;

	/**
	 * Whether a node lies in an OpenRegister-managed folder tree.
	 *
	 * @param Node $node The node.
	 *
	 * @return bool True when it is under "Open Registers/" in some home.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function isManagedNode(Node $node): bool;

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
