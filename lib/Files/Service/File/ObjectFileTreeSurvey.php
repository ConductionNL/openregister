<?php

/**
 * Reads what a managed tree holds and which storage it lives on.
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

use OCP\Files\Folder;
use OCP\Files\Node;
use Throwable;

/**
 * The read-only side of the object file move: the storage kind of a node and
 * the folders and files under a managed tree. Both answer null when the
 * storage cannot be read, so the move and its dry run can count it instead.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFileTreeSurvey {

	/**
	 * The storage kind of a managed tree and the folders and files under it; null when it cannot be read.
	 *
	 * @param Folder $source The managed tree.
	 *
	 * @return array{0: string, 1: int, 2: int}|null Kind, folders, files.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function measure(Folder $source): ?array {
		$kind = $this->storageKind(node: $source);
		if ($kind === null) {
			return null;
		}

		try {
			return [$kind, ...$this->countIn(folder: $source)];
		} catch (Throwable $e) {
			return null;
		}
	}//end measure()

	/**
	 * Which kind of storage holds a node: local, object store or other; null when it cannot be read.
	 *
	 * @param Node $node The node.
	 *
	 * @return string|null The kind.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function storageKind(Node $node): ?string {
		try {
			$storage = $node->getStorage();
			if ($storage->instanceOfStorage('OC\\Files\\ObjectStore\\ObjectStoreStorage') === true) {
				return 'object store';
			}

			if ($storage->isLocal() === true) {
				return 'local';
			}

			return 'other';
		} catch (Throwable $e) {
			return null;
		}
	}//end storageKind()

	/**
	 * The folders and files under a folder.
	 *
	 * @param Folder $folder The folder.
	 *
	 * @return array{0: int, 1: int} Folders, files.
	 */
	private function countIn(Folder $folder): array {
		$folders = 0;
		$files = 0;
		foreach ($folder->getDirectoryListing() as $child) {
			if ($child instanceof Folder) {
				[$subFolders, $subFiles] = $this->countIn(folder: $child);
				$folders += 1 + $subFolders;
				$files += $subFiles;
				continue;
			}

			$files++;
		}

		return [$folders, $files];
	}//end countIn()
}//end class
