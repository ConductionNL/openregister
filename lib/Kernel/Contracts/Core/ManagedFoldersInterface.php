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

/**
 * The register and object folders under "Open Registers", as the file service and its handlers read, create
 * and re-validate them.
 *
 * Core owns the folder tree (FolderManagementHandler); file storage asks through this contract, or
 * through the role it uses. The interface is the union of its role interfaces.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
interface ManagedFoldersInterface extends
	ManagedNodesInterface,
	ManagedObjectFoldersInterface,
	ManagedRegisterFoldersInterface,
	ManagedFolderRootInterface {
}//end interface
