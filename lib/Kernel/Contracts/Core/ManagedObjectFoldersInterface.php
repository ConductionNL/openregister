<?php

/**
 * ManagedObjectFoldersInterface: Reads and creates the folder of an object.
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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFolderOptions;
use OCP\Files\Folder;
use OCP\Files\NotPermittedException;
use OCP\IUser;

/**
 * Reads and creates the folder of an object.
 *
 * One role of ManagedFoldersInterface: a caller that needs only this role types against it.
 */
interface ManagedObjectFoldersInterface {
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
}//end interface
