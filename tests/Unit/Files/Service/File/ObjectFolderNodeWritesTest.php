<?php

/**
 * ObjectFolderNodeWrites: a file goes through FileService, a folder moves or goes only with nothing locked below.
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
use OCA\OpenRegister\Exception\ObjectFolderConflictException;
use OCA\OpenRegister\Files\Service\File\NodeRename;
use OCA\OpenRegister\Files\Service\File\ObjectFolderBrowser;
use OCA\OpenRegister\Files\Service\File\ObjectFolderNodeWrites;
use OCA\OpenRegister\Files\Service\File\ObjectFolderTree;
use OCA\OpenRegister\Service\File\FileRename;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCA\OpenRegister\Service\File\FileLockHandler;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\ObjectFolderNodeWrites::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ObjectFolderTree::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\NodeRename::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileRename::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ObjectFolderConflictException::class)]
class ObjectFolderNodeWritesTest extends TestCase {

	private FileServiceInterface&MockObject $fileService;
	private Folder&MockObject $parent;

	protected function setUp(): void {
		parent::setUp();
		$this->fileService = $this->createMock(FileServiceInterface::class);
		$this->parent = $this->createMock(Folder::class);
		$this->parent->method('getPath')->willReturn('/openregister/files/obj-1/docs');
	}//end setUp()

	private function writes(): ObjectFolderNodeWrites {
		return new ObjectFolderNodeWrites(
			fileService: $this->fileService,
			tree: new ObjectFolderTree(fileService: $this->fileService)
		);
	}//end writes()

	private function file(int $id, string $name): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getName')->willReturn($name);
		$file->method('getParent')->willReturn($this->parent);
		return $file;
	}//end file()

	private function folder(string $name, array $children): Folder&MockObject {
		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn($name);
		$folder->method('getParent')->willReturn($this->parent);
		$folder->method('getDirectoryListing')->willReturn($children);
		return $folder;
	}//end folder()

	private function lockHandler(?int $lockedId = null): void {
		$locks = $this->createMock(FileLockHandler::class);
		$locks->method('assertCanModify')->willReturnCallback(
			static function (int $fileId) use ($lockedId): void {
				if ($fileId === $lockedId) {
					throw new RuntimeException('locked');
				}
			}
		);
		$this->fileService->method('getLockHandler')->willReturn($locks);
	}//end lockHandler()

	public function testAFileIsRenamedThroughTheFileService(): void {
		$object = new ObjectEntity();
		$file = $this->file(id: 5, name: 'old.pdf');
		$renamed = $this->file(id: 5, name: 'new.pdf');
		$this->parent->method('nodeExists')->with('new.pdf')->willReturn(false);
		$this->fileService->expects($this->once())->method('renameAttachedFile')
			->with($this->callback(static fn (FileRename $r): bool => $r->fileId === 5 && $r->newName === 'new.pdf' && $r->object === $object))
			->willReturn($renamed);

		$result = $this->writes()->renamed(rename: new NodeRename(object: $object, node: $file, name: 'new.pdf'));

		$this->assertSame($renamed, $result);
	}//end testAFileIsRenamedThroughTheFileService()

	public function testTheOwnNameChangesNothing(): void {
		$file = $this->file(id: 5, name: 'same.pdf');
		$this->fileService->expects($this->never())->method('renameAttachedFile');
		$this->parent->expects($this->never())->method('nodeExists');

		$this->assertSame($file, $this->writes()->renamed(rename: new NodeRename(object: new ObjectEntity(), node: $file, name: 'same.pdf')));
	}//end testTheOwnNameChangesNothing()

	public function testATakenNameIsRefusedBeforeAnythingMoves(): void {
		$folder = $this->folder(name: 'old', children: []);
		$folder->expects($this->never())->method('move');
		$this->parent->method('nodeExists')->with('new')->willReturn(true);

		$this->expectException(ObjectFolderConflictException::class);
		$this->writes()->renamed(rename: new NodeRename(object: new ObjectEntity(), node: $folder, name: 'new'));
	}//end testATakenNameIsRefusedBeforeAnythingMoves()

	public function testAFolderWithNothingLockedMovesInPlace(): void {
		$moved = $this->createMock(Folder::class);
		$folder = $this->folder(name: 'old', children: [$this->file(id: 7, name: 'a.pdf')]);
		$folder->expects($this->once())->method('move')->with('/openregister/files/obj-1/docs/new')->willReturn($moved);
		$this->parent->method('nodeExists')->willReturn(false);
		$this->lockHandler();

		$this->assertSame($moved, $this->writes()->renamed(rename: new NodeRename(object: new ObjectEntity(), node: $folder, name: 'new')));
	}//end testAFolderWithNothingLockedMovesInPlace()

	public function testAFolderWithALockedFileDeepBelowIsNotMoved(): void {
		$inner = $this->folder(name: 'inner', children: [$this->file(id: 8, name: 'locked.pdf')]);
		$folder = $this->folder(name: 'old', children: [$this->file(id: 7, name: 'a.pdf'), $inner]);
		$folder->expects($this->never())->method('move');
		$this->parent->method('nodeExists')->willReturn(false);
		$this->lockHandler(lockedId: 8);

		try {
			$this->writes()->renamed(rename: new NodeRename(object: new ObjectEntity(), node: $folder, name: 'new'));
			$this->fail('The folder moved over a locked file');
		} catch (ObjectFolderConflictException $e) {
			$this->assertSame(ObjectFolderBrowser::LOCKED, $e->getCode());
			$this->assertStringContainsString('locked.pdf', $e->getMessage());
		}
	}//end testAFolderWithALockedFileDeepBelowIsNotMoved()

	public function testAFileIsDeletedThroughTheFileService(): void {
		$object = new ObjectEntity();
		$file = $this->file(id: 5, name: 'a.pdf');
		$file->expects($this->never())->method('delete');
		$this->fileService->expects($this->once())->method('deleteFile')->with($file, $object)->willReturn(true);

		$this->writes()->delete(object: $object, node: $file);
	}//end testAFileIsDeletedThroughTheFileService()

	public function testAFileTheFileServiceCannotDeleteIsAnError(): void {
		$this->fileService->method('deleteFile')->willReturn(false);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('The file could not be deleted');
		$this->writes()->delete(object: new ObjectEntity(), node: $this->file(id: 5, name: 'a.pdf'));
	}//end testAFileTheFileServiceCannotDeleteIsAnError()

	public function testAFolderIsDeletedOnlyWithNothingLockedBelow(): void {
		$free = $this->folder(name: 'free', children: [$this->file(id: 7, name: 'a.pdf')]);
		$free->expects($this->once())->method('delete');
		$locked = $this->folder(name: 'held', children: [$this->file(id: 8, name: 'b.pdf')]);
		$locked->expects($this->never())->method('delete');
		$this->lockHandler(lockedId: 8);

		$this->writes()->delete(object: new ObjectEntity(), node: $free);

		$this->expectException(ObjectFolderConflictException::class);
		$this->writes()->delete(object: new ObjectEntity(), node: $locked);
	}//end testAFolderIsDeletedOnlyWithNothingLockedBelow()
}//end class
