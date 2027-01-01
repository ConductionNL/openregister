<?php

/**
 * ObjectFolderBrowser: a rename to the node's own name, a file delete the pipeline refuses,
 * and an object without a folder.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\File\ObjectFolderBrowser;
use OCA\OpenRegister\Files\Service\File\RenameInstruction;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\ObjectFolderBrowser::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\RenameInstruction::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\NodeRename::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class ObjectFolderBrowserCoverageTest extends TestCase {

	private FileServiceInterface&MockObject $fileService;
	private Folder&MockObject $root;

	protected function setUp(): void {
		parent::setUp();
		$this->root = $this->createMock(Folder::class);
		$this->root->method('getId')->willReturn(1);
		$this->root->method('getPath')->willReturn('/openregister/files/obj-1');
		$this->fileService = $this->createMock(FileServiceInterface::class);
	}//end setUp()

	private function fileAt(int $id, string $name): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getName')->willReturn($name);
		$file->method('getPath')->willReturn('/openregister/files/obj-1/docs/' . $name);
		$file->method('getMimetype')->willReturn('application/pdf');
		$file->method('getSize')->willReturn(12);
		$file->method('getMTime')->willReturn(1700000000);
		return $file;
	}//end fileAt()

	public function testRenamingToTheOwnNameChangesNothing(): void {
		$file = $this->fileAt(id: 5, name: 'besluit.pdf');
		$file->expects($this->never())->method('move');
		$this->root->method('getFirstNodeById')->with(5)->willReturn($file);
		$this->fileService->method('getObjectFolder')->willReturn($this->root);
		$this->fileService->expects($this->never())->method('renameAttachedFile');

		$entry = (new ObjectFolderBrowser(fileService: $this->fileService))->rename(
			object: new ObjectEntity(),
			instruction: new RenameInstruction(nodeId: 5, name: 'besluit.pdf')
		);

		$this->assertSame(
			['id' => 5, 'name' => 'besluit.pdf', 'type' => 'file', 'mimetype' => 'application/pdf', 'size' => 12, 'mtime' => 1700000000, 'path' => 'docs/besluit.pdf'],
			$entry
		);
	}//end testRenamingToTheOwnNameChangesNothing()

	public function testAFileThePipelineDoesNotDeleteIsAnError(): void {
		$file = $this->fileAt(id: 5, name: 'besluit.pdf');
		$this->root->method('getFirstNodeById')->willReturn($file);
		$this->fileService->method('getObjectFolder')->willReturn($this->root);
		$this->fileService->expects($this->once())->method('deleteFile')->with($file)->willReturn(false);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('The file could not be deleted');

		(new ObjectFolderBrowser(fileService: $this->fileService))->delete(object: new ObjectEntity(), nodeId: 5);
	}//end testAFileThePipelineDoesNotDeleteIsAnError()

	public function testAnObjectFolderLookupFailureIsNotFound(): void {
		$this->fileService->method('getObjectFolder')->willThrowException(new Exception('storage down'));

		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('The object has no folder');

		(new ObjectFolderBrowser(fileService: $this->fileService))->delete(object: new ObjectEntity(), nodeId: 5);
	}//end testAnObjectFolderLookupFailureIsNotFound()

	public function testAnObjectWithoutAFolderIsNotFound(): void {
		$this->fileService->method('getObjectFolder')->willReturn(null);
		$this->fileService->expects($this->never())->method('deleteFile');

		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('The object has no folder');

		(new ObjectFolderBrowser(fileService: $this->fileService))->delete(object: new ObjectEntity(), nodeId: 5);
	}//end testAnObjectWithoutAFolderIsNotFound()
	/**
	 * A path with an empty, `.`, `..`, backslash or NUL segment is refused as a bad path before any lookup.
	 *
	 * @return void
	 */
	public function testAPathThatIsNotPlainNamesIsRefused(): void {
		$this->fileService->method('getObjectFolder')->willReturn($this->root);
		$this->root->expects($this->never())->method('get');
		$browser = new ObjectFolderBrowser(fileService: $this->fileService);

		foreach (['a//b', 'a/./b', 'a/../b', 'a\\b', "a\0b"] as $path) {
			try {
				$browser->listFolder(object: new ObjectEntity(), path: $path);
				self::fail('Accepted ' . json_encode($path));
			} catch (\InvalidArgumentException $e) {
				self::assertSame(ObjectFolderBrowser::BAD_PATH, $e->getCode(), json_encode($path));
			}
		}
	}//end testAPathThatIsNotPlainNamesIsRefused()

	/**
	 * A node whose path is not below the object folder is not found, even when the id resolves.
	 *
	 * @return void
	 */
	public function testANodeOutsideTheObjectFolderIsNotFound(): void {
		$outside = $this->createMock(File::class);
		$outside->method('getPath')->willReturn('/openregister/files/obj-10/besluit.pdf');
		$this->root->method('getFirstNodeById')->with(5)->willReturn($outside);
		$this->fileService->method('getObjectFolder')->willReturn($this->root);
		$this->fileService->expects($this->never())->method('deleteFile');

		$this->expectException(NotFoundException::class);
		(new ObjectFolderBrowser(fileService: $this->fileService))->delete(object: new ObjectEntity(), nodeId: 5);
	}//end testANodeOutsideTheObjectFolderIsNotFound()
}//end class
