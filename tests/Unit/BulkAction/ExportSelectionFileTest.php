<?php

/**
 * ExportSelectionFile creates the export file once in the actor's export folder and appends to it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BulkAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BulkAction;

use OCA\OpenRegister\BulkAction\ExportSelectionAction;
use OCA\OpenRegister\BulkAction\ExportSelectionFile;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\Lock\LockedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ExportSelectionFile::class)]
class ExportSelectionFileTest extends TestCase {

	private function user(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');

		return $user;
	}

	/**
	 * A file of the actor's, backed by memory.
	 *
	 * @param resource $handle The stream the file opens.
	 */
	private function file($handle): File {
		$file = $this->createMock(File::class);
		$file->method('fopen')->with('a')->willReturn($handle);

		return $file;
	}

	private function files(Folder $exports, bool $exportsExist = true, ?Folder &$userFolder = null): ExportSelectionFile {
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->with(ExportSelectionAction::FOLDER)->willReturn($exportsExist);
		$userFolder->method('get')->with(ExportSelectionAction::FOLDER)->willReturn($exports);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('anna')->willReturn($userFolder);

		return new ExportSelectionFile($root, $this->user());
	}

	public function testItNamesTheActorAsOwner(): void {
		$this->assertSame('anna', $this->files($this->createMock(Folder::class))->owner());
	}

	public function testOpenCreatesTheFileOnlyWhenItIsNotThereYet(): void {
		$exports = $this->createMock(Folder::class);
		$exports->method('nodeExists')->willReturnOnConsecutiveCalls(false, true);
		$exports->expects($this->once())->method('newFile')->with('selection.csv', "id,name\n");
		$files = $this->files($exports);

		$files->open('selection.csv', "id,name\n");
		$files->open('selection.csv', "id,name\n");
	}

	public function testTheExportFolderIsCreatedWhenMissing(): void {
		$exports = $this->createMock(Folder::class);
		$exports->method('nodeExists')->willReturn(true);
		$files = $this->files($exports, exportsExist: false, userFolder: $userFolder);
		$userFolder->expects($this->once())->method('newFolder')->with(ExportSelectionAction::FOLDER);

		$files->open('selection.csv', 'x');
	}

	public function testALineIsAppendedToTheOpenedFile(): void {
		$path = tempnam(sys_get_temp_dir(), 'or-export-');
		file_put_contents($path, "id,name\n");
		$handle = fopen($path, 'a');
		$exports = $this->createMock(Folder::class);
		$exports->method('get')->with('selection.csv')->willReturn($this->file($handle));

		$this->files($exports)->appendWhenUnlocked('selection.csv', "1,Anna\n");

		$this->assertSame("id,name\n1,Anna\n", file_get_contents($path));
		$this->assertFalse(is_resource($handle), 'the stream is closed after the line is written');
		unlink($path);
	}

	public function testAFileThatCannotBeOpenedForWritingFailsLoudly(): void {
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturn(false);
		$exports = $this->createMock(Folder::class);
		$exports->method('get')->willReturn($file);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The file selection.csv could not be opened for writing.');

		$this->files($exports)->appendWhenUnlocked('selection.csv', 'x');
	}

	public function testALockedFileIsRetriedUntilItFrees(): void {
		$stream = fopen('php://temp', 'w+');
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturnOnConsecutiveCalls(
			$this->throwException(new LockedException('selection.csv')),
			$stream
		);
		$exports = $this->createMock(Folder::class);
		$exports->method('get')->willReturn($file);

		$this->files($exports)->appendWhenUnlocked('selection.csv', "2,Bram\n");

		$this->assertFalse(is_resource($stream));
	}

	public function testAnExportPathThatIsAFileIsRefused(): void {
		$notAFolder = $this->createMock(File::class);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->willReturn($notAFolder);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($userFolder);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('is not a folder.');

		(new ExportSelectionFile($root, $this->user()))->open('selection.csv', 'x');
	}
}
