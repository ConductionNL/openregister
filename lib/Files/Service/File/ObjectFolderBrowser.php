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

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Exception\ObjectFolderConflictException;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCA\OpenRegister\Service\File\FileRename;
use OCA\OpenRegister\Service\File\MalwareScanRefusal;
use OCA\OpenRegister\Service\File\UploadMalwareCheck;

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
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFolderBrowser {

	/**
	 * Characters a single name may not hold: the set FileService::renameFile()
	 * refuses, so a name accepted here is never refused one call later.
	 *
	 * @var list<string>
	 */
	private const FORBIDDEN_IN_NAME = ['/', '\\', ':', '*', '?', '"', '<', '>', '|', "\0"];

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
	 * Constructor.
	 *
	 * @param FileServiceInterface               $fileService  Resolves the object folder and runs the file pipeline.
	 * @param FileRestrictionGuard|null $restrictions Leaves out a restricted file the caller is not admitted to. Null only in legacy fixtures.
	 * @param UploadMalwareCheck|null   $malwareCheck Scans an upload before it is written; without it an upload is refused.
	 */
	public function __construct(
		private readonly FileServiceInterface $fileService,
		private readonly ?FileRestrictionGuard $restrictions = null,
		private readonly ?UploadMalwareCheck $malwareCheck = null,
	) {
	}//end __construct()

	/**
	 * List one folder of the object: its root, or a subfolder by relative path.
	 *
	 * @param ObjectEntity $object The object, already known to be readable.
	 * @param string       $path   The folder, relative to the object folder; empty for its root.
	 *
	 * @return array{path: string, folderId: int, entries: list<array<string, mixed>>} The listing.
	 *
	 * @throws InvalidArgumentException When the path could leave the object folder.
	 * @throws NotFoundException        When the object has no folder or the path is not a folder of it.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function listFolder(ObjectEntity $object, string $path = ''): array {
		$root = $this->objectFolder(object: $object);
		$folder = $this->folderAt(root: $root, path: $path);

		$nodes = ($this->restrictions?->readableNodes(nodes: $folder->getDirectoryListing()) ?? $folder->getDirectoryListing());

		$entries = [];
		foreach ($nodes as $node) {
			$entries[] = $this->describe(root: $root, node: $node);
		}

		return [
			'path' => $this->relativePath(root: $root, node: $folder),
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
	 * @throws InvalidArgumentException      When the path or the name is not acceptable.
	 * @throws NotFoundException             When the path is not a folder of the object.
	 * @throws ObjectFolderConflictException When the name is taken.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function createFolder(ObjectEntity $object, FolderCreation $creation): array {
		$root = $this->objectFolder(object: $object);
		$parent = $this->folderAt(root: $root, path: $creation->path);
		$name = $this->validName(name: $creation->name);
		$this->assertFree(folder: $parent, name: $name);

		return $this->describe(root: $root, node: $parent->newFolder($name));
	}//end createFolder()

	/**
	 * Create a folder inside the object folder, from the request's path and name.
	 *
	 * @param ObjectEntity                     $object The object, already known to be changeable.
	 * @param array{path: string, name: string} $fields The parent folder (relative to the object folder) and the new folder's name.
	 *
	 * @return array<string, mixed> The new folder, described like a listing entry.
	 *
	 * @throws InvalidArgumentException      When the path or the name is not acceptable.
	 * @throws NotFoundException             When the path is not a folder of the object.
	 * @throws ObjectFolderConflictException When the name is taken.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function createFolderNamed(ObjectEntity $object, array $fields): array {
		return $this->createFolder(object: $object, creation: new FolderCreation(path: $fields['path'], name: $fields['name']));
	}//end createFolderNamed()

	/**
	 * Rename a node of the object folder, from the request's node id and name.
	 *
	 * @param ObjectEntity                       $object The object, already known to be changeable.
	 * @param array{nodeId: int, name: string} $fields The file or folder, and its new name.
	 *
	 * @return array<string, mixed> The renamed node, described like a listing entry.
	 *
	 * @throws InvalidArgumentException      When the name is not acceptable.
	 * @throws NotFoundException             When the node is not inside the object folder.
	 * @throws ObjectFolderConflictException When the name is taken or a file below a folder is locked by someone else.
	 * @throws Exception                     When the rename fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function renameNode(ObjectEntity $object, array $fields): array {
		return $this->rename(object: $object, instruction: new RenameInstruction(nodeId: $fields['nodeId'], name: $fields['name']));
	}//end renameNode()

	/**
	 * Store an uploaded file in a folder of the object, through the upload pipeline.
	 *
	 * @param FolderUpload $upload The target folder of the object, the file's name and its bytes.
	 *
	 * @return array<string, mixed> The stored file, described like a listing entry.
	 *
	 * @throws InvalidArgumentException      When the path or the name is not acceptable.
	 * @throws NotFoundException             When the path is not a folder of the object.
	 * @throws ObjectFolderConflictException When the name is taken.
	 * @throws Exception                     When the pipeline refuses the file (an executable, a write failure).
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function upload(FolderUpload $upload): array {
		$object = $upload->folder->object;
		$root = $this->objectFolder(object: $object);
		$target = $this->folderAt(root: $root, path: $upload->folder->path);
		$name = $this->validName(name: $upload->name);
		$this->assertFree(folder: $target, name: $name);

		// The pipeline writes relative to the object folder, so a file in a
		// subfolder is named by its path from there.
		$relative = $this->relativePath(root: $root, node: $target);
		$fileName = $name;
		if ($relative !== '') {
			$fileName = $relative . '/' . $name;
		}

		// REQ-UMS-001: the upload is scanned before anything is written.
		$check = ($this->malwareCheck ?? throw MalwareScanRefusal::unavailable());
		$verdict = $check->scanPosted(fileName: $name, content: $upload->content);
		$file = $this->fileService->addFile(
			target: new FileTarget(object: $object),
			upload: new FileUpload(fileName: $fileName, content: $upload->content, share: false)
		);
		$check->record(fileId: (int)$file->getId(), verdict: $verdict);

		return $this->describe(root: $root, node: $file);
	}//end upload()

	/**
	 * Rename a file or folder inside the object folder, in place.
	 *
	 * @param ObjectEntity      $object      The object, already known to be changeable.
	 * @param RenameInstruction $instruction The node and its new name: one segment.
	 *
	 * @return array<string, mixed> The renamed node, described like a listing entry.
	 *
	 * @throws InvalidArgumentException      When the name is not acceptable.
	 * @throws NotFoundException             When the node is not inside the object folder.
	 * @throws ObjectFolderConflictException When the name is taken or a file below a folder is locked by someone else.
	 * @throws Exception                     When the rename fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function rename(ObjectEntity $object, RenameInstruction $instruction): array {
		$root = $this->objectFolder(object: $object);
		$node = $this->nodeIn(root: $root, nodeId: $instruction->nodeId);
		$rename = new NodeRename(object: $object, node: $node, name: $this->validName(name: $instruction->name));

		return $this->describe(root: $root, node: $this->renamed(rename: $rename));
	}//end rename()

	/**
	 * The node under its new name: unchanged when the name is its own, else renamed in place.
	 *
	 * @param NodeRename $rename The object, the node and the validated new name.
	 *
	 * @return Node The node as it is now.
	 *
	 * @throws ObjectFolderConflictException When the name is taken or a file below a folder is locked by someone else.
	 * @throws Exception                     When the rename fails.
	 */
	private function renamed(NodeRename $rename): Node {
		$node = $rename->node;
		if ($rename->name === $node->getName()) {
			return $node;
		}

		$this->assertFree(folder: $node->getParent(), name: $rename->name);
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
	 * Delete a file or folder inside the object folder.
	 *
	 * @param ObjectEntity $object The object, already known to be changeable.
	 * @param int          $nodeId The node.
	 *
	 * @return void
	 *
	 * @throws NotFoundException             When the node is not inside the object folder.
	 * @throws ObjectFolderConflictException When a file below a folder is locked by someone else.
	 * @throws Exception                     When the delete fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function delete(ObjectEntity $object, int $nodeId): void {
		$root = $this->objectFolder(object: $object);
		$node = $this->nodeIn(root: $root, nodeId: $nodeId);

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
	 * The object's folder.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Folder The folder.
	 *
	 * @throws NotFoundException When the object has no folder.
	 */
	private function objectFolder(ObjectEntity $object): Folder {
		try {
			$folder = $this->fileService->getObjectFolder(objectEntity: $object);
		} catch (Exception $e) {
			throw new NotFoundException('The object has no folder');
		}

		if ($folder instanceof Folder === false) {
			throw new NotFoundException('The object has no folder');
		}

		return $folder;
	}//end objectFolder()

	/**
	 * The folder at a path relative to the object folder.
	 *
	 * @param Folder $root The object folder.
	 * @param string $path The relative path; empty for the root.
	 *
	 * @return Folder The folder.
	 *
	 * @throws InvalidArgumentException When a segment could leave the object folder.
	 * @throws NotFoundException        When the path is not a folder.
	 */
	private function folderAt(Folder $root, string $path): Folder {
		$segments = $this->segments(path: $path);
		if ($segments === []) {
			return $root;
		}

		$node = $root->get(implode('/', $segments));
		if ($node instanceof Folder === false) {
			throw new NotFoundException('Not a folder');
		}

		return $node;
	}//end folderAt()

	/**
	 * Split a relative path into safe segments.
	 *
	 * Leading and trailing slashes are dropped; anything else that is not a
	 * plain name is refused, before any lookup.
	 *
	 * @param string $path The relative path.
	 *
	 * @return list<string> The segments, outermost first.
	 *
	 * @throws InvalidArgumentException When a segment is empty, `.`, `..`, or holds a backslash or NUL.
	 */
	private function segments(string $path): array {
		$trimmed = trim($path, '/');
		if ($trimmed === '') {
			return [];
		}

		$segments = explode('/', $trimmed);
		foreach ($segments as $segment) {
			if (self::isPlainSegment(segment: $segment) === false) {
				throw new InvalidArgumentException(message: 'The path is not a folder of this object', code: self::BAD_PATH);
			}
		}

		return $segments;
	}//end segments()

	/**
	 * Whether a path segment is a plain name: not empty, `.` or `..`, and without a backslash or NUL.
	 *
	 * @param string $segment The segment.
	 *
	 * @return bool
	 */
	private static function isPlainSegment(string $segment): bool {
		if (in_array($segment, ['', '.', '..'], true) === true) {
			return false;
		}

		return str_contains($segment, '\\') === false && str_contains($segment, "\0") === false;
	}//end isPlainSegment()

	/**
	 * A single name, trimmed, or a refusal.
	 *
	 * @param string $name The name.
	 *
	 * @return string The trimmed name.
	 *
	 * @throws InvalidArgumentException When it is empty, `.`, `..`, or holds a character of FORBIDDEN_IN_NAME.
	 */
	private function validName(string $name): string {
		$name = trim($name);
		if ($name === '' || $name === '.' || $name === '..') {
			throw new InvalidArgumentException(message: 'A name is required', code: self::BAD_NAME);
		}

		if (self::holdsForbiddenCharacter(name: $name) === true) {
			throw new InvalidArgumentException(message: 'A name cannot contain / \\ : * ? " < > |', code: self::BAD_NAME);
		}

		return $name;
	}//end validName()

	/**
	 * Whether a name holds a character of FORBIDDEN_IN_NAME.
	 *
	 * @param string $name The name.
	 *
	 * @return bool
	 */
	private static function holdsForbiddenCharacter(string $name): bool {
		foreach (self::FORBIDDEN_IN_NAME as $character) {
			if (str_contains($name, $character) === true) {
				return true;
			}
		}

		return false;
	}//end holdsForbiddenCharacter()

	/**
	 * Refuse a name that is already taken in a folder.
	 *
	 * @param Folder $folder The folder.
	 * @param string $name   The name.
	 *
	 * @return void
	 *
	 * @throws ObjectFolderConflictException When it is taken.
	 */
	private function assertFree(Folder $folder, string $name): void {
		if ($folder->nodeExists($name) === true) {
			throw new ObjectFolderConflictException(
				message: 'A file or folder with that name is already here',
				code: self::TAKEN
			);
		}
	}//end assertFree()

	/**
	 * A node inside the object folder, never the folder itself.
	 *
	 * @param Folder $root   The object folder.
	 * @param int    $nodeId The node id.
	 *
	 * @return Node The node.
	 *
	 * @throws NotFoundException When the id is not inside the object folder, or is the folder.
	 */
	private function nodeIn(Folder $root, int $nodeId): Node {
		if ($nodeId <= 0 || $nodeId === (int)$root->getId()) {
			throw new NotFoundException('Not found in this object');
		}

		$node = $root->getFirstNodeById($nodeId);
		if ($node === null || self::isBelow(root: $root, node: $node) === false) {
			throw new NotFoundException('Not found in this object');
		}

		$this->assertMayRead(nodeId: $nodeId);

		return $node;
	}//end nodeIn()

	/**
	 * Refuse a node the caller's file restrictions do not let them read.
	 *
	 * @param int $nodeId The node id.
	 *
	 * @return void
	 *
	 * @throws NotFoundException When the restrictions refuse it.
	 */
	private function assertMayRead(int $nodeId): void {
		if ($this->restrictions?->mayRead(fileId: $nodeId) === false) {
			throw new NotFoundException('Not found in this object');
		}
	}//end assertMayRead()

	/**
	 * Whether a node lies below a folder's path.
	 *
	 * @param Folder $root The folder.
	 * @param Node   $node The node.
	 *
	 * @return bool
	 */
	private static function isBelow(Folder $root, Node $node): bool {
		return str_starts_with($node->getPath(), rtrim($root->getPath(), '/') . '/');
	}//end isBelow()

	/**
	 * Refuse a folder change when someone else holds a lock on a file below it.
	 *
	 * @param Node $node The folder (or, walking down, anything below it).
	 *
	 * @return void
	 *
	 * @throws ObjectFolderConflictException When a file below is locked by someone else.
	 */
	private function assertNothingLockedBelow(Node $node): void {
		if ($node instanceof Folder === true) {
			foreach ($node->getDirectoryListing() as $child) {
				$this->assertNothingLockedBelow(node: $child);
			}

			return;
		}

		try {
			$this->fileService->getLockHandler()->assertCanModify((int)$node->getId());
		} catch (Exception $e) {
			throw new ObjectFolderConflictException(
				message: 'A file in this folder is locked: ' . $node->getName(),
				code: self::LOCKED
			);
		}
	}//end assertNothingLockedBelow()

	/**
	 * A node's path relative to the object folder; empty for the folder itself.
	 *
	 * @param Folder $root The object folder.
	 * @param Node   $node The node.
	 *
	 * @return string The relative path.
	 */
	private function relativePath(Folder $root, Node $node): string {
		$rootPath = rtrim($root->getPath(), '/');
		$nodePath = $node->getPath();
		if ($nodePath === $rootPath) {
			return '';
		}

		return ltrim(substr($nodePath, strlen($rootPath)), '/');
	}//end relativePath()

	/**
	 * One listing entry.
	 *
	 * @param Folder $root The object folder.
	 * @param Node   $node The node.
	 *
	 * @return array{id: int, name: string, type: string, mimetype: string, size: int, mtime: int, path: string} The entry.
	 */
	private function describe(Folder $root, Node $node): array {
		$type = 'file';
		if ($node instanceof Folder === true) {
			$type = 'folder';
		}

		return [
			'id' => (int)$node->getId(),
			'name' => $node->getName(),
			'type' => $type,
			'mimetype' => (string)$node->getMimetype(),
			'size' => (int)$node->getSize(),
			'mtime' => (int)$node->getMTime(),
			'path' => $this->relativePath(root: $root, node: $node),
		];
	}//end describe()
}//end class
