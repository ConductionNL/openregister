<?php

/**
 * DossierFiles
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use Throwable;

/**
 * The dossier of an anonymisation run: the folder a file key or the file's
 * parent names, and every file id below it, for per-dossier placeholder numbering.
 *
 * Moved out of DocumentProcessingHandler unchanged; every lookup is best-effort
 * and degrades to null or an empty list so the run falls back to per-document numbering.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-per-dossier-scope-is-opt-in-and-consistent-across-the-folders-files
 */
final class DossierFiles
{
	/**
	 * Constructor.
	 *
	 * @param IRootFolder $rootFolder Root folder, to resolve a folder id.
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
	) {
	}//end __construct()

	/**
	 * Resolve the dossier folder for per-dossier numbering: prefer the
	 * explicit $fileKey (a stable folder id), else fall back to the file's
	 * parent folder (Decision 2). Returns null when neither resolves to a
	 * usable folder (caller then degrades to per-document).
	 *
	 * @param Node $node The file being anonymised.
	 * @param string|null $fileKey Stable folder id, or null for the parent-folder fallback.
	 *
	 * @return Folder|null The dossier folder, or null when unresolved.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-per-dossier-scope-is-opt-in-and-consistent-across-the-folders-files
	 */
	public function folderFor(Node $node, ?string $fileKey): ?Folder {
		// Explicit, authoritative signal: the folder id; else the forgiving
		// fallback: the file's parent folder IS the dossier.
		return $this->folderByKey(fileKey: $fileKey) ?? $this->parentFolderOf(node: $node);
	}//end folderFor()

	/**
	 * The folder an all-digit $fileKey names, or null when the key is not a
	 * folder id, the lookup fails or no folder carries that id.
	 *
	 * @param string|null $fileKey Stable folder id, or null.
	 *
	 * @return Folder|null The folder, or null.
	 */
	private function folderByKey(?string $fileKey): ?Folder {
		$folderId = $this->folderIdOf(fileKey: $fileKey);
		if ($folderId === null) {
			return null;
		}

		try {
			return $this->firstFolder(nodes: $this->rootFolder->getById($folderId));
		} catch (Throwable $e) {
			// The caller falls back to the parent folder.
			unset($e);
		}

		return null;
	}//end folderByKey()

	/**
	 * The folder id a $fileKey names: its trimmed digits, or null when it holds
	 * anything else.
	 *
	 * @param string|null $fileKey Stable folder id, or null.
	 *
	 * @return int|null The folder id, or null.
	 */
	private function folderIdOf(?string $fileKey): ?int {
		$key = trim((string)$fileKey);
		if ($key === '' || ctype_digit($key) === false) {
			return null;
		}

		return (int)$key;
	}//end folderIdOf()

	/**
	 * The first folder among nodes.
	 *
	 * @param array<int, Node> $nodes The nodes a lookup returned.
	 *
	 * @return Folder|null The first folder, or null.
	 */
	private function firstFolder(array $nodes): ?Folder {
		foreach ($nodes as $candidate) {
			if ($candidate instanceof Folder) {
				return $candidate;
			}
		}

		return null;
	}//end firstFolder()

	/**
	 * The parent folder of a node, or null when it has none or cannot be read.
	 *
	 * @param Node $node The file being anonymised.
	 *
	 * @return Folder|null The parent folder, or null.
	 */
	private function parentFolderOf(Node $node): ?Folder {
		try {
			$parent = $node->getParent();
			if ($parent instanceof Folder) {
				return $parent;
			}
		} catch (Throwable $e) {
			unset($e);
		}

		return null;
	}//end parentFolderOf()

	/**
	 * Enumerate the descendant file ids of a dossier folder (recursive),
	 * via the Nextcloud Node API. Sub-folders are walked; only file nodes
	 * contribute ids.
	 *
	 * @param Folder $folder The dossier folder.
	 *
	 * @return array<int, int> Distinct descendant file ids.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-per-dossier-scope-is-opt-in-and-consistent-across-the-folders-files
	 */
	public function fileIdsIn(Folder $folder): array {
		$fileIds = [];
		try {
			foreach ($folder->getDirectoryListing() as $child) {
				$fileIds = array_merge($fileIds, $this->fileIdsUnder(node: $child));
			}
		} catch (Throwable $e) {
			// Best-effort enumeration; partial/empty list degrades numbering
			// gracefully rather than failing the anonymise run.
			unset($e);
		}

		return array_values(array_unique($fileIds));
	}//end fileIdsIn()

	/**
	 * The file ids a listing entry contributes: a sub-folder's descendants, a
	 * file's own positive id, or nothing.
	 *
	 * @param Node $node The listing entry.
	 *
	 * @return array<int, int> The file ids.
	 */
	private function fileIdsUnder(Node $node): array {
		if ($node instanceof Folder) {
			return $this->fileIdsIn(folder: $node);
		}

		$childId = $node->getId();
		if (is_int($childId) === true && $childId > 0) {
			return [$childId];
		}

		return [];
	}//end fileIdsUnder()
}//end class
