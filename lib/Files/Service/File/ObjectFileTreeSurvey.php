<?php

/**
 * Reads what a managed tree holds, which storage it lives on, and where a moved node can land.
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
 * The tree reads behind the object file move: the storage kind of a node, the
 * folders and files under a managed tree (null when the storage cannot be
 * read, so the move and its dry run can count it instead), the file ids under
 * a folder, a free name in a folder and a child folder made when missing.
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
	 * The dry run with one managed tree counted in: as unreadable, or with its storage, folders and files.
	 *
	 * @param array{homes: int, folders: int, files: int, storages: array<string, int>, encrypted: bool, unreadable: int} $plan   The dry run so far.
	 * @param Folder                                                                                                     $source The managed tree.
	 *
	 * @return array{homes: int, folders: int, files: int, storages: array<string, int>, encrypted: bool, unreadable: int}
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function planWith(array $plan, Folder $source): array {
		$measured = $this->measure(source: $source);
		if ($measured === null) {
			$plan['unreadable']++;
			return $plan;
		}

		return self::withHome(plan: $plan, measured: $measured);
	}//end planWith()

	/**
	 * The dry run with one readable home counted in.
	 *
	 * @param array{homes: int, folders: int, files: int, storages: array<string, int>, encrypted: bool, unreadable: int} $plan     The dry run so far.
	 * @param array{0: string, 1: int, 2: int}                                                                            $measured Kind, folders, files.
	 *
	 * @return array{homes: int, folders: int, files: int, storages: array<string, int>, encrypted: bool, unreadable: int}
	 */
	private static function withHome(array $plan, array $measured): array {
		[$kind, $folders, $files] = $measured;
		$plan['homes']++;
		$plan['folders'] += $folders;
		$plan['files'] += $files;
		$plan['storages'][$kind] = ($plan['storages'][$kind] ?? 0) + 1;
		return $plan;
	}//end withHome()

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
	 * A name not yet taken in a folder: `name.ext`, then `name (1).ext`, and so on.
	 *
	 * @param Folder $folder  The folder.
	 * @param string $desired The name wanted.
	 *
	 * @return string A free name.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function freeName(Folder $folder, string $desired): string {
		if ($folder->nodeExists($desired) === false) {
			return $desired;
		}

		[$base, $extension] = self::splitExtension(name: $desired);
		for ($i = 1; $i < 1000; $i++) {
			$candidate = $base . ' (' . $i . ')' . $extension;
			if ($folder->nodeExists($candidate) === false) {
				return $candidate;
			}
		}

		return $base . ' (' . bin2hex(random_bytes(4)) . ')' . $extension;
	}//end freeName()

	/**
	 * A file name split into its base and its extension (with the dot); a leading dot is part of the base.
	 *
	 * @param string $name The file name.
	 *
	 * @return array{0: string, 1: string} Base, extension.
	 */
	private static function splitExtension(string $name): array {
		$dot = strrpos($name, '.');
		if ($dot === false || $dot === 0) {
			return [$name, ''];
		}

		return [substr($name, 0, $dot), substr($name, $dot)];
	}//end splitExtension()

	/**
	 * A child folder, made when it is missing.
	 *
	 * @param Folder $parent The parent.
	 * @param string $name   The child name.
	 *
	 * @return Folder The child folder.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function folderIn(Folder $parent, string $name): Folder {
		if ($parent->nodeExists($name) === true) {
			$node = $parent->get($name);
			if ($node instanceof Folder) {
				return $node;
			}
		}

		return $parent->newFolder($name);
	}//end folderIn()

	/**
	 * The ids of every file under a folder.
	 *
	 * @param Folder $node The folder.
	 *
	 * @return array<int, int> File ids.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function fileIdsIn(Folder $node): array {
		$ids = [];
		foreach ($node->getDirectoryListing() as $child) {
			if ($child instanceof Folder) {
				$ids = array_merge($ids, $this->fileIdsIn(node: $child));
				continue;
			}

			$ids[] = (int)$child->getId();
		}

		return $ids;
	}//end fileIdsIn()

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
