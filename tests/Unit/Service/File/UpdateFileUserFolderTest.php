<?php

/**
 * UpdateFileUserFolder: finding a file to update in the OpenRegister user folder, by id or by path.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use Exception;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\File\ReadFileHandler;
use OCA\OpenRegister\Service\File\UpdateFileLocator;
use OCA\OpenRegister\Service\File\UpdateFileUserFolder;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Service\File\UpdateFileLocator::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\UpdateFileUserFolder::class)]
final class UpdateFileUserFolderTest extends TestCase {

	/** @var Folder&MockObject */
	private Folder $userFolder;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * The user folder the folder handler hands out.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->userFolder = $this->createMock(Folder::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The finder under test.
	 *
	 * @return UpdateFileUserFolder
	 */
	private function finder(): UpdateFileUserFolder {
		$folders = $this->createMock(FolderManagementHandler::class);
		$folders->method('getOpenRegisterUserFolder')->willReturn($this->userFolder);

		return new UpdateFileUserFolder(new UpdateFileLocator($folders, $this->createMock(ReadFileHandler::class)), $this->logger);
	}//end finder()

	/**
	 * A file node.
	 *
	 * @param int $id The file id.
	 *
	 * @return File&MockObject
	 */
	private function file(int $id): File {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getName')->willReturn('f' . $id . '.txt');
		$file->method('getPath')->willReturn('/admin/files/f' . $id . '.txt');

		return $file;
	}//end file()

	/**
	 * By id, the first node the folder knows is returned.
	 *
	 * @return void
	 */
	public function testFindByIdReturnsTheFirstNode(): void {
		$first = $this->file(7);
		$this->userFolder->expects($this->once())->method('getById')->with(7)->willReturn([$first, $this->file(8)]);

		$this->assertSame($first, $this->finder()->findInUserFolderById(7));
	}//end testFindByIdReturnsTheFirstNode()

	/**
	 * An unknown id is an error naming the id, logged with the handler prefix.
	 *
	 * @return void
	 */
	public function testFindByIdOfAnUnknownFileThrows(): void {
		$this->userFolder->method('getById')->willReturn([]);
		$this->logger->expects($this->exactly(2))->method('error')->with($this->stringStartsWith('[UpdateFileHandler] updateFile: '));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('File with ID 9 does not exist: File with ID 9 does not exist');
		$this->finder()->findInUserFolderById(9);
	}//end testFindByIdOfAnUnknownFileThrows()

	/**
	 * By path, the folder's own lookup is used first.
	 *
	 * @return void
	 */
	public function testFindByPathReturnsTheFile(): void {
		$file = $this->file(3);
		$this->userFolder->expects($this->once())->method('get')->with('Register/a.txt')->willReturn($file);
		$this->userFolder->expects($this->never())->method('getById');

		$this->assertSame($file, $this->finder()->findInUserFolder('Register/a.txt'));
	}//end testFindByPathReturnsTheFile()

	/**
	 * A path that is not found but starts with a folder id finds the file by that id.
	 *
	 * @return void
	 */
	public function testAMissingPathFallsBackToItsLeadingFolderId(): void {
		$file = $this->file(12);
		$this->userFolder->method('get')->willThrowException(new NotFoundException());
		$this->userFolder->expects($this->once())->method('getById')->with(12)->willReturn([$file, $this->file(13)]);

		$this->assertSame($file, $this->finder()->findInUserFolder('12/a.txt'));
	}//end testAMissingPathFallsBackToItsLeadingFolderId()

	/**
	 * A missing path that does not start with an id does not exist, whatever digits it holds further on.
	 *
	 * @return void
	 */
	public function testAMissingPathWithoutALeadingIdThrows(): void {
		$this->userFolder->method('get')->willThrowException(new NotFoundException());
		$this->userFolder->expects($this->never())->method('getById');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('File docs/12/a.txt does not exist');
		$this->finder()->findInUserFolder('docs/12/a.txt');
	}//end testAMissingPathWithoutALeadingIdThrows()

	/**
	 * A leading id the folder does not know, or a lookup that fails, also means the file does not exist.
	 *
	 * @return void
	 */
	public function testALeadingIdThatFindsNothingThrows(): void {
		$this->userFolder->method('get')->willThrowException(new NotFoundException());
		$calls = 0;
		$this->userFolder->method('getById')->willReturnCallback(
			static function () use (&$calls): array {
				$calls++;
				if ($calls > 1) {
					throw new RuntimeException('storage');
				}

				return [];
			}
		);
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('No file found with ID: 5'));

		foreach (['5/a.txt', '5/b.txt'] as $path) {
			try {
				$this->finder()->findInUserFolder($path);
				$this->fail('Expected an exception for ' . $path);
			} catch (Exception $e) {
				$this->assertSame("File $path does not exist", $e->getMessage());
			}
		}
	}//end testALeadingIdThatFindsNothingThrows()

	/**
	 * A path the user may not read is reported as inaccessible.
	 *
	 * @return void
	 */
	public function testANotPermittedPathIsInaccessible(): void {
		$this->userFolder->method('get')->willThrowException(new NotPermittedException('read-only share'));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage("Can't access file a.txt: read-only share");
		$this->finder()->findInUserFolder('a.txt');
	}//end testANotPermittedPathIsInaccessible()
}//end class
