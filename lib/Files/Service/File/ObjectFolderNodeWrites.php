<?php

/**
 * Rename or delete a file or folder inside an object's folder.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\ObjectFolderConflictException;
use OCA\OpenRegister\Service\File\FileRename;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;

/**
 * The changes ObjectFolderBrowser makes to a node it already found.
 *
 * A file keeps going through FileService, which holds its lock check and
 * name rules; a folder is moved or deleted only when no file below it is
 * locked by someone else.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFolderNodeWrites {

	/**
	 * Constructor.
	 *
	 * @param FileServiceInterface $fileService Renames and deletes files, and holds the lock handler.
	 * @param ObjectFolderTree     $tree        Tells whether a name is free in a folder.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly FileServiceInterface $fileService,
		private readonly ObjectFolderTree $tree,
	) {
	}//end __construct()

	/**
	 * The node under its new name: unchanged when the name is its own, else renamed in place.
	 *
	 * @param NodeRename $rename The object, the node and the validated new name.
	 *
	 * @return Node The node as it is now.
	 *
	 * @throws ObjectFolderConflictException When the name is taken or a file below a folder is locked by someone else.
	 * @throws Exception                     When the rename fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function renamed(NodeRename $rename): Node {
		$node = $rename->node;
		if ($rename->name === $node->getName()) {
			return $node;
		}

		$this->tree->assertFree(folder: $node->getParent(), name: $rename->name);
		if ($node instanceof File === true) {
			// A file keeps FileService's rename: its lock check and name rules.
			return $this->fileService->renameAttachedFile(
				rename: new FileRename(object: $rename->object, fileId: (int)$node->getId(), newName: $rename->name)
			);
		}

		$this->assertNothingLockedBelow(node: $node);
		return $node->move($node->getParent()->getPath() . '/' . $rename->name);
	}//end renamed()

	/**
	 * Delete a node found inside the object folder.
	 *
	 * @param ObjectEntity $object The object, already known to be changeable.
	 * @param Node         $node   The node, known to be inside the object folder.
	 *
	 * @return void
	 *
	 * @throws ObjectFolderConflictException When a file below a folder is locked by someone else.
	 * @throws Exception                     When the file could not be deleted.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function delete(ObjectEntity $object, Node $node): void {
		if ($node instanceof File === true) {
			// A file keeps FileService's delete: its lock and permission checks.
			if ($this->fileService->deleteFile(file: $node, object: $object) === false) {
				throw new Exception('The file could not be deleted');
			}

			return;
		}

		$this->assertNothingLockedBelow(node: $node);
		$node->delete();
	}//end delete()

	/**
	 * Refuse a folder change when someone else holds a lock on a file below it.
	 *
	 * @param Node $node The folder (or, walking down, anything below it).
	 *
	 * @return void
	 *
	 * @throws ObjectFolderConflictException When a file below is locked by someone else.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function assertNothingLockedBelow(Node $node): void {
		if ($node instanceof Folder === true) {
			foreach ($node->getDirectoryListing() as $child) {
				$this->assertNothingLockedBelow(node: $child);
			}

			return;
		}

		$this->assertUnlocked(node: $node);
	}//end assertNothingLockedBelow()

	/**
	 * Refuse a folder change when someone else holds a lock on this file.
	 *
	 * @param Node $node A file below the folder.
	 *
	 * @return void
	 *
	 * @throws ObjectFolderConflictException When the file is locked by someone else.
	 */
	private function assertUnlocked(Node $node): void {
		try {
			$this->fileService->getLockHandler()->assertCanModify((int)$node->getId());
		} catch (Exception $e) {
			throw new ObjectFolderConflictException(
				message: 'A file in this folder is locked: ' . $node->getName(),
				code: ObjectFolderBrowser::LOCKED
			);
		}
	}//end assertUnlocked()
}//end class
