<?php

/**
 * Find the object's folder, a path or a node inside it, and describe what is there.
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
use OCA\OpenRegister\Exception\ObjectFolderConflictException;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;

/**
 * The object folder as a tree that nothing can leave.
 *
 * A path is relative to the object folder and is refused when a segment is
 * empty, `.` or `..`; a node id is looked up inside that folder only, and a
 * restricted file the caller is not admitted to is reported as not found.
 * ObjectFolderBrowser changes the tree through this class and never touches
 * a path or node id itself.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFolderTree {

	/**
	 * Characters a single name may not hold: the set FileService::renameFile()
	 * refuses, so a name accepted here is never refused one call later.
	 *
	 * @var list<string>
	 */
	private const FORBIDDEN_IN_NAME = ['/', '\\', ':', '*', '?', '"', '<', '>', '|', "\0"];

	/**
	 * Constructor.
	 *
	 * @param FileServiceInterface      $fileService  Resolves the object folder.
	 * @param FileRestrictionGuard|null $restrictions Leaves out a restricted file the caller is not admitted to. Null only in legacy fixtures.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly FileServiceInterface $fileService,
		private readonly ?FileRestrictionGuard $restrictions = null,
	) {
	}//end __construct()

	/**
	 * The nodes of a folder the caller may see.
	 *
	 * @param Folder $folder The folder, inside the object folder.
	 *
	 * @return array<int, Node> Its nodes, restricted files the caller is not admitted to left out.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function readableListing(Folder $folder): array {
		$nodes = $folder->getDirectoryListing();

		return ($this->restrictions?->readableNodes(nodes: $nodes) ?? $nodes);
	}//end readableListing()

	/**
	 * The object's folder.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Folder The folder.
	 *
	 * @throws NotFoundException When the object has no folder.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function objectFolder(ObjectEntity $object): Folder {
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
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function folderAt(Folder $root, string $path): Folder {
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
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function segments(string $path): array {
		$trimmed = trim($path, '/');
		if ($trimmed === '') {
			return [];
		}

		$segments = explode('/', $trimmed);
		foreach ($segments as $segment) {
			if (self::isPlainSegment(segment: $segment) === false) {
				throw new InvalidArgumentException(message: 'The path is not a folder of this object', code: ObjectFolderBrowser::BAD_PATH);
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
	 *
	 * @spec openspec/specs/file-actions/spec.md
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
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function validName(string $name): string {
		$name = trim($name);
		if ($name === '' || $name === '.' || $name === '..') {
			throw new InvalidArgumentException(message: 'A name is required', code: ObjectFolderBrowser::BAD_NAME);
		}

		if (self::holdsForbiddenCharacter(name: $name) === true) {
			throw new InvalidArgumentException(message: 'A name cannot contain / \\ : * ? " < > |', code: ObjectFolderBrowser::BAD_NAME);
		}

		return $name;
	}//end validName()

	/**
	 * Whether a name holds a character of FORBIDDEN_IN_NAME.
	 *
	 * @param string $name The name.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/file-actions/spec.md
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
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function assertFree(Folder $folder, string $name): void {
		if ($folder->nodeExists($name) === true) {
			throw new ObjectFolderConflictException(
				message: 'A file or folder with that name is already here',
				code: ObjectFolderBrowser::TAKEN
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
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function nodeIn(Folder $root, int $nodeId): Node {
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
	 *
	 * @spec openspec/specs/file-actions/spec.md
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
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private static function isBelow(Folder $root, Node $node): bool {
		return str_starts_with($node->getPath(), rtrim($root->getPath(), '/') . '/');
	}//end isBelow()

	/**
	 * A node's path relative to the object folder; empty for the folder itself.
	 *
	 * @param Folder $root The object folder.
	 * @param Node   $node The node.
	 *
	 * @return string The relative path.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function relativePath(Folder $root, Node $node): string {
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
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function describe(Folder $root, Node $node): array {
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
