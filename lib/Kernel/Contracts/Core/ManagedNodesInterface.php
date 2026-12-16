<?php

/**
 * ManagedNodesInterface: Finds managed file nodes, the object a file belongs to, and re-validates a managed folder's access.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\FolderAccessCheck;
use OCP\Files\Node;

/**
 * Finds managed file nodes, the object a file belongs to, and re-validates a managed folder's access.
 *
 * One role of ManagedFoldersInterface: a caller that needs only this role types against it.
 */
interface ManagedNodesInterface {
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
	 * Whether a node lies in an OpenRegister-managed folder tree.
	 *
	 * @param Node $node The node.
	 *
	 * @return bool True when it is under "Open Registers/" in some home.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function isManagedNode(Node $node): bool;
}//end interface
