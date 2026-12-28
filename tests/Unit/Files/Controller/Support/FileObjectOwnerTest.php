<?php

/**
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Files\Controller\Support
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Controller\Support\FileObjectOwner;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Which object a file belongs to.
 */
class FileObjectOwnerTest extends TestCase {
	/**
	 * A file in a folder with the given name and id.
	 *
	 * @param string $folderName The folder's name.
	 * @param int    $folderId   The folder's id.
	 *
	 * @return File
	 */
	private function fileIn(string $folderName, int $folderId): File {
		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('getName')->willReturn($folderName);
		$folder->method('getId')->willReturn($folderId);
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getParent')->willReturn($folder);
		return $file;
	}//end fileIn()

	/**
	 * File 42 sits in obj-1's folder; any other file in a stray folder.
	 *
	 * @param int $id The file id.
	 *
	 * @return File
	 */
	private function fileFor(int $id): File {
		if ($id === 42) {
			return $this->fileIn(folderName: 'obj-1', folderId: 7);
		}

		return $this->fileIn(folderName: 'stray', folderId: 8);
	}//end fileFor()

	/**
	 * A finder that knows one object, obj-1 in folder 7.
	 *
	 * @return MagicObjectFinderInterface
	 */
	private function finder(): MagicObjectFinderInterface {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setFolder('7');
		$finder = $this->createMock(originalClassName: MagicObjectFinderInterface::class);
		$finder->method('findAcross')->willReturnCallback(
			static function (MagicIdentifierFind $find) use ($object): array {
				if ($find->identifier === 'obj-1') {
					return ['object' => $object];
				}

				throw new DoesNotExistException('none');
			}
		);
		return $finder;
	}//end finder()

	/**
	 * A file in an object's folder names that object; a stray file names none.
	 *
	 * @return void
	 */
	public function testOnlyAFileAnObjectCarriesNamesItsObject(): void {
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->method('getFirstNodeById')->willReturnCallback(
			fn (int $id): File => $this->fileFor(id: $id)
		);
		$owner = new FileObjectOwner(rootFolder: $root, finder: $this->finder());

		$this->assertSame(expected: 'obj-1', actual: $owner->uuidOf(fileId: 42));
		$this->assertNull(actual: $owner->uuidOf(fileId: 43));
	}//end testOnlyAFileAnObjectCarriesNamesItsObject()

	/**
	 * Without a finder no file names an object, and no file is read.
	 *
	 * @return void
	 */
	public function testWithoutAFinderNoFileIsRead(): void {
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->expects($this->never())->method('getFirstNodeById');

		$this->assertNull(actual: (new FileObjectOwner(rootFolder: $root, finder: null))->uuidOf(fileId: 42));
	}//end testWithoutAFinderNoFileIsRead()

	/**
	 * A missing file, or one that cannot be read, names no object.
	 *
	 * @return void
	 */
	public function testMissingOrUnreadableFileNamesNoObject(): void {
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->method('getFirstNodeById')->willReturnCallback(
			static function (int $id): ?File {
				if ($id === 1) {
					return null;
				}

				throw new RuntimeException('storage down');
			}
		);
		$owner = new FileObjectOwner(rootFolder: $root, finder: $this->finder());

		$this->assertNull(actual: $owner->uuidOf(fileId: 1));
		$this->assertNull(actual: $owner->uuidOf(fileId: 2));
	}//end testMissingOrUnreadableFileNamesNoObject()
}//end class
