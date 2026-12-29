<?php

/**
 * Browse and change one object's folder, its subfolders included.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\UploadMalwareCheck;
use OCA\OpenRegister\Service\FileServiceInterface;

/**
 * The object folder as a small tree the files browser can walk.
 *
 * This class never decides who may do what: the caller has already checked the
 * object (read for a listing, update for a change) through
 * {@see ObjectFileAccess}. What it does guarantee is that nothing it touches
 * lies outside the object's folder. A path is relative to that folder and is
 * refused when a segment is empty, `.` or `..`; a node id is looked up inside
 * that folder only; and the folder itself is never renamed or deleted here.
 *
 * Files keep going through FileService where it already has the rule (an
 * upload's executable block and object tag, a file rename's or delete's lock
 * check), so a file in a subfolder is treated exactly like one at the top.
 *
 * A refusal comes from the collaborators, with the codes below: an
 * InvalidArgumentException for a path that could leave the object folder
 * (BAD_PATH) or a name that cannot be used (BAD_NAME); a NotFoundException
 * when the object has no folder, a path is not a folder of it or a node is
 * not inside it; an ObjectFolderConflictException for a name already taken
 * (TAKEN) or a file below a folder locked by someone else (LOCKED); and a
 * MalwareScanRefusal when an upload cannot be scanned or is infected.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFolderBrowser {

	/**
	 * Code of the InvalidArgumentException for a path that could leave the object folder.
	 */
	public const BAD_PATH = 1;

	/**
	 * Code of the InvalidArgumentException for a name that cannot be used.
	 */
	public const BAD_NAME = 2;

	/**
	 * Code of the ObjectFolderConflictException for a name already taken.
	 */
	public const TAKEN = 1;

	/**
	 * Code of the ObjectFolderConflictException for a file below a folder locked by someone else.
	 */
	public const LOCKED = 2;

	/**
	 * Finds the object folder and the paths and nodes inside it.
	 *
	 * @var ObjectFolderTree
	 */
	private readonly ObjectFolderTree $tree;

	/**
	 * Renames and deletes a node the tree found.
	 *
	 * @var ObjectFolderNodeWrites
	 */
	private readonly ObjectFolderNodeWrites $nodeWrites;

	/**
	 * Scans and writes an uploaded file.
	 *
	 * @var ObjectFolderFileWrite
	 */
	private readonly ObjectFolderFileWrite $fileWrite;

	/**
	 * Constructor.
	 *
	 * @param FileServiceInterface               $fileService  Resolves the object folder and runs the file pipeline.
	 * @param FileRestrictionGuard|null $restrictions Leaves out a restricted file the caller is not admitted to. Null only in legacy fixtures.
	 * @param UploadMalwareCheck|null   $malwareCheck Scans an upload before it is written; without it an upload is refused.
	 */
	public function __construct(
		FileServiceInterface $fileService,
		?FileRestrictionGuard $restrictions = null,
		?UploadMalwareCheck $malwareCheck = null,
	) {
		$this->tree = new ObjectFolderTree(fileService: $fileService, restrictions: $restrictions);
		$this->nodeWrites = new ObjectFolderNodeWrites(fileService: $fileService, tree: $this->tree);
		$this->fileWrite = new ObjectFolderFileWrite(fileService: $fileService, malwareCheck: $malwareCheck);
	}//end __construct()

	/**
	 * List one folder of the object: its root, or a subfolder by relative path.
	 *
	 * @param ObjectEntity $object The object, already known to be readable.
	 * @param string       $path   The folder, relative to the object folder; empty for its root.
	 *
	 * @return array{path: string, folderId: int, entries: list<array<string, mixed>>} The listing.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function listFolder(ObjectEntity $object, string $path = ''): array {
		$root = $this->tree->objectFolder(object: $object);
		$folder = $this->tree->folderAt(root: $root, path: $path);

		$entries = [];
		foreach ($this->tree->readableListing(folder: $folder) as $node) {
			$entries[] = $this->tree->describe(root: $root, node: $node);
		}

		return [
			'path' => $this->tree->relativePath(root: $root, node: $folder),
			'folderId' => (int)$folder->getId(),
			'entries' => $entries,
		];
	}//end listFolder()

	/**
	 * Create a folder inside the object folder.
	 *
	 * @param ObjectEntity   $object   The object, already known to be changeable.
	 * @param FolderCreation $creation Where, relative to the object folder, and the new folder's name: one segment.
	 *
	 * @return array<string, mixed> The new folder, described like a listing entry.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function createFolder(ObjectEntity $object, FolderCreation $creation): array {
		$root = $this->tree->objectFolder(object: $object);
		$parent = $this->tree->folderAt(root: $root, path: $creation->path);
		$name = $this->tree->validName(name: $creation->name);
		$this->tree->assertFree(folder: $parent, name: $name);

		return $this->tree->describe(root: $root, node: $parent->newFolder($name));
	}//end createFolder()

	/**
	 * Store an uploaded file in a folder of the object, through the upload pipeline.
	 *
	 * @param FolderUpload $upload The target folder of the object, the file's name and its bytes.
	 *
	 * @return array<string, mixed> The stored file, described like a listing entry.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function upload(FolderUpload $upload): array {
		$object = $upload->folder->object;
		$root = $this->tree->objectFolder(object: $object);
		$target = $this->tree->folderAt(root: $root, path: $upload->folder->path);
		$name = $this->tree->validName(name: $upload->name);
		$this->tree->assertFree(folder: $target, name: $name);

		$fileName = self::pathPrefix(relative: $this->tree->relativePath(root: $root, node: $target)) . $name;
		$file = $this->fileWrite->store(
			object: $object,
			upload: new FileUpload(fileName: $fileName, content: $upload->content, share: false)
		);

		return $this->tree->describe(root: $root, node: $file);
	}//end upload()

	/**
	 * What goes before a file's name in the upload pipeline for a folder of the object.
	 *
	 * The pipeline writes relative to the object folder, so a file in a
	 * subfolder is named by its path from there.
	 *
	 * @param string $relative The target folder's path from the object folder, empty for the object folder itself.
	 *
	 * @return string `<path>/`, or an empty string for the object folder itself.
	 */
	private static function pathPrefix(string $relative): string {
		if ($relative === '') {
			return '';
		}

		return $relative . '/';
	}//end pathPrefix()

	/**
	 * Rename a file or folder inside the object folder, in place.
	 *
	 * @param ObjectEntity      $object      The object, already known to be changeable.
	 * @param RenameInstruction $instruction The node and its new name: one segment.
	 *
	 * @return array<string, mixed> The renamed node, described like a listing entry.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function rename(ObjectEntity $object, RenameInstruction $instruction): array {
		$root = $this->tree->objectFolder(object: $object);
		$node = $this->tree->nodeIn(root: $root, nodeId: $instruction->nodeId);
		$rename = new NodeRename(object: $object, node: $node, name: $this->tree->validName(name: $instruction->name));

		return $this->tree->describe(root: $root, node: $this->nodeWrites->renamed(rename: $rename));
	}//end rename()

	/**
	 * Delete a file or folder inside the object folder.
	 *
	 * @param ObjectEntity $object The object, already known to be changeable.
	 * @param int          $nodeId The node.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function delete(ObjectEntity $object, int $nodeId): void {
		$root = $this->tree->objectFolder(object: $object);
		$this->nodeWrites->delete(object: $object, node: $this->tree->nodeIn(root: $root, nodeId: $nodeId));
	}//end delete()
}//end class
