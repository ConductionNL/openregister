<?php

/**
 * ObjectFolderFiles: the readable, bounded nodes of an object's folder.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Service\Sharing\ObjectFolderFiles;
use OCA\OpenRegister\Service\Sharing\ObjectShareLookup;
use OCP\Files\FileInfo;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use RuntimeException;

#[CoversClass(ObjectFolderFiles::class)]
#[UsesClass(ObjectShareLookup::class)]
class ObjectFolderFilesTest extends TestCase {

	/**
	 * A node with an id and type.
	 *
	 * @param int    $id   The id
	 * @param string $type FileInfo::TYPE_FILE or TYPE_FOLDER
	 *
	 * @return Node
	 */
	private function node(int $id, string $type=FileInfo::TYPE_FILE): Node {
		$node = $this->createMock(Node::class);
		$node->method('getId')->willReturn($id);
		$node->method('getType')->willReturn($type);
		$node->method('getName')->willReturn('file-' . $id);
		$node->method('getMimetype')->willReturn('text/plain');
		$node->method('getSize')->willReturn($id * 10);
		return $node;
	}//end node()

	/**
	 * The service under test over a folder with the given children; the guard keeps the readable ones.
	 *
	 * @param Node[]     $children The folder's listing
	 * @param int[]|null $readable Ids the guard lets through; null for no guard
	 *
	 * @return ObjectFolderFiles
	 */
	private function files(array $children, ?array $readable): ObjectFolderFiles {
		$folder = $this->createMock(Folder::class);
		$folder->method('getDirectoryListing')->willReturn($children);
		$services = [
			'OCA\\OpenRegister\\Service\\FileService' => new class($folder) {
				public function __construct(private Folder $folder) {
				}

				public function getObjectFolder(mixed $object): Folder {
					return $this->folder;
				}
			},
		];
		if ($readable !== null) {
			$guard = $this->createMock(FileReadRestrictionInterface::class);
			$guard->method('readableNodes')->willReturnCallback(
				static fn (array $nodes): array => array_values(array_filter($nodes, static fn (Node $n): bool => in_array($n->getId(), $readable, true)))
			);
			$services[FileReadRestrictionInterface::class] = $guard;
		}

		$container = new class($services) implements ContainerInterface {
			public function __construct(private array $services) {
			}

			public function get(string $id): mixed {
				if (isset($this->services[$id]) === true) {
					return $this->services[$id];
				}

				throw new class extends RuntimeException implements NotFoundExceptionInterface {
				};
			}

			public function has(string $id): bool {
				return isset($this->services[$id]);
			}
		};

		return new ObjectFolderFiles(shares: new ObjectShareLookup(container: $container));
	}//end files()

	/**
	 * Only readable files are listed, folders are left out, each with its descriptor.
	 *
	 * @return void
	 */
	public function testShareableFilesListsReadableFilesOnly(): void {
		$files = $this->files([$this->node(1), $this->node(2, FileInfo::TYPE_FOLDER), $this->node(3)], [1, 2]);

		$this->assertSame(
			[['fileId' => 1, 'fileName' => 'file-1', 'mimetype' => 'text/plain', 'size' => 10]],
			$files->shareableFiles(objectUuid: 'u-1')
		);
	}//end testShareableFilesListsReadableFilesOnly()

	/**
	 * Without a read restriction nothing is readable.
	 *
	 * @return void
	 */
	public function testNoGuardMeansNoFiles(): void {
		$files = $this->files([$this->node(1)], null);

		$this->assertSame([], $files->shareableFiles(objectUuid: 'u-1'));
		$this->assertNull($files->resolveNodeInFolder(objectUuid: 'u-1', fileId: 1));
	}//end testNoGuardMeansNoFiles()

	/**
	 * A file id resolves to its readable node, an unreadable one to null.
	 *
	 * @return void
	 */
	public function testResolveNodeInFolder(): void {
		$files = $this->files([$this->node(1), $this->node(2)], [2]);

		$this->assertSame(2, $files->resolveNodeInFolder(objectUuid: 'u-1', fileId: 2)?->getId());
		$this->assertNull($files->resolveNodeInFolder(objectUuid: 'u-1', fileId: 1));
	}//end testResolveNodeInFolder()

	/**
	 * Listing stops at ObjectShareLookup::MAX_NODES children.
	 *
	 * @return void
	 */
	public function testBoundedChildrenStopsAtTheLimit(): void {
		$children = [];
		for ($i = 1; $i <= ObjectShareLookup::MAX_NODES + 5; $i++) {
			$children[] = $this->node($i);
		}

		$files = $this->files($children, range(1, ObjectShareLookup::MAX_NODES + 5));

		$this->assertCount(ObjectShareLookup::MAX_NODES, $files->shareableFiles(objectUuid: 'u-1'));
		$this->assertNull($files->resolveNodeInFolder(objectUuid: 'u-1', fileId: ObjectShareLookup::MAX_NODES + 1));
	}//end testBoundedChildrenStopsAtTheLimit()

	/**
	 * A share is in the folder when its node is listed there; a share without a node is not.
	 *
	 * @return void
	 */
	public function testShareIsInFolder(): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getDirectoryListing')->willReturn([$this->node(4)]);
		$files = $this->files([], []);

		$inside = $this->createMock(IShare::class);
		$inside->method('getNode')->willReturn($this->node(4));
		$outside = $this->createMock(IShare::class);
		$outside->method('getNode')->willReturn($this->node(5));
		$gone = $this->createMock(IShare::class);
		$gone->method('getNode')->willThrowException(new NotFoundException('gone'));

		$this->assertTrue($files->shareIsInFolder(share: $inside, folder: $folder));
		$this->assertFalse($files->shareIsInFolder(share: $outside, folder: $folder));
		$this->assertFalse($files->shareIsInFolder(share: $gone, folder: $folder));
	}//end testShareIsInFolder()
}//end class
