<?php

/**
 * FileFolderServiceInterface: the register and object folders FileService provisions.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\EntityFolderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderLookupInterface;
use OCP\Files\Folder;

/**
 * Creating, resolving, listing, re-validating and removing the folder behind a register or object.
 *
 * Creating an entity's folder, listing its files and removing a register's folder are declared on the Core port it extends.
 */
interface FileFolderServiceInterface extends EntityFolderInterface, ObjectFolderLookupInterface, ObjectFolderAccessInterface {

	/**
	 * Get an object folder by its stored ID.
	 *
	 * @param ObjectEntity|string $objectEntity The object entity to get the folder for
	 * @param int|string|null $registerId The register of the object to add the file to
	 *
	 * @return Folder|null The folder Node or null if not found
	 *
	 * @psalm-return   Folder|null
	 * @phpstan-return Folder|null
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function getObjectFolder(ObjectEntity|string $objectEntity, int|string|null $registerId = null): ?Folder;
}//end interface
