<?php

/**
 * The readable files in an object's Nextcloud folder, for listing and creating shares.
 *
 * Split out of ShareLinkService: walks the object's folder through the file
 * read restriction, bounded to ObjectShareLookup::MAX_NODES nodes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-shares/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\Share\IShare;
use Throwable;

/**
 * Readable nodes of an object's folder.
 *
 * @spec openspec/specs/integration-shares/spec.md
 */
final class ObjectFolderFiles {

	/**
	 * Constructor.
	 *
	 * @param ObjectShareLookup $shares Container-backed lookups (object folder, read restriction).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectShareLookup $shares,
	) {
	}//end __construct()

	/**
	 * List the files inside an object's folder that can be shared.
	 *
	 * @param string $objectUuid Owning object uuid.
	 *
	 * @return array<int,array<string,mixed>> File descriptors `{fileId, fileName, mimetype, size}`.
	 *
	 * @spec openspec/specs/integration-shares/spec.md#requirement-query-time-aggregation-via-ocp-share-imanager
	 */
	public function shareableFiles(string $objectUuid): array {
		$folder = $this->shares->objectFolder(objectUuid: $objectUuid);
		if ($folder === null) {
			return [];
		}

		$files = [];
		foreach ($this->boundedChildren(folder: $folder) as $node) {
			if ($node->getType() === \OCP\Files\FileInfo::TYPE_FILE) {
				$files[] = $this->fileDescriptor(node: $node);
			}
		}

		return $files;
	}//end shareableFiles()

	/**
	 * The first MAX_NODES readable children of a folder.
	 *
	 * @param Folder $folder The object's folder.
	 *
	 * @return array<int, Node> The nodes.
	 *
	 * @spec openspec/specs/integration-shares/spec.md#requirement-query-time-aggregation-via-ocp-share-imanager
	 */
	public function boundedChildren(Folder $folder): array {
		return array_slice($this->readableChildren(folder: $folder), 0, ObjectShareLookup::MAX_NODES);
	}//end boundedChildren()

	/**
	 * Resolve a file node inside the object's folder by file id.
	 *
	 * @param string $objectUuid Owning object uuid.
	 * @param int $fileId Target file node id.
	 *
	 * @return Node|null Node when present in the folder, else null.
	 *
	 * @spec openspec/specs/integration-shares/spec.md#requirement-query-time-aggregation-via-ocp-share-imanager
	 */
	public function resolveNodeInFolder(string $objectUuid, int $fileId): ?Node {
		$folder = $this->shares->objectFolder(objectUuid: $objectUuid);
		if ($folder === null) {
			return null;
		}

		return $this->firstNodeWithId(nodes: $this->readableChildren(folder: $folder), nodeId: $fileId);
	}//end resolveNodeInFolder()

	/**
	 * Whether a share's backing node lives inside the given folder.
	 *
	 * @param IShare $share Share to check.
	 * @param Folder $folder Object folder.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/integration-shares/spec.md#requirement-query-time-aggregation-via-ocp-share-imanager
	 */
	public function shareIsInFolder(IShare $share, Folder $folder): bool {
		try {
			$node = $share->getNode();
		} catch (Throwable $e) {
			return false;
		}

		$nodeId = (int)$node->getId();
		return $this->firstNodeWithId(nodes: $folder->getDirectoryListing(), nodeId: $nodeId) !== null;
	}//end shareIsInFolder()

	/**
	 * The folder's children the caller may read, by the file restrictions.
	 *
	 * Fails closed: without the guard nothing is listed.
	 *
	 * @param Folder $folder The folder.
	 *
	 * @return array<int, Node> The readable children.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-every-openregister-file-path-honours-the-restriction-req-pfrr-003
	 */
	private function readableChildren(Folder $folder): array {
		$guard = $this->shares->lookup(serviceName: FileReadRestrictionInterface::class);
		if ($guard === null) {
			return [];
		}

		return $guard->readableNodes(nodes: $folder->getDirectoryListing());
	}//end readableChildren()

	/**
	 * The node with the given id among the first MAX_NODES nodes.
	 *
	 * @param array<int, Node> $nodes  The nodes, in listing order.
	 * @param int              $nodeId The id to find.
	 *
	 * @return Node|null The node, or null when not among the first MAX_NODES.
	 */
	private function firstNodeWithId(array $nodes, int $nodeId): ?Node {
		$count = 0;
		foreach ($nodes as $node) {
			if ($count >= ObjectShareLookup::MAX_NODES) {
				break;
			}

			$count++;

			if ((int)$node->getId() === $nodeId) {
				return $node;
			}
		}

		return null;
	}//end firstNodeWithId()

	/**
	 * The descriptor of a shareable file.
	 *
	 * @param Node $node The file.
	 *
	 * @return array{fileId: int, fileName: string, mimetype: string, size: int} The descriptor.
	 */
	private function fileDescriptor(Node $node): array {
		return [
			'fileId' => (int)$node->getId(),
			'fileName' => (string)$node->getName(),
			'mimetype' => (string)$node->getMimetype(),
			'size' => (int)$node->getSize(),
		];
	}//end fileDescriptor()

}//end class
