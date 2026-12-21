<?php

/**
 * The read-only side of the object file move: storage kind and tree contents.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\ObjectFileTreeSurvey;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\Files\Storage\IStorage;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Local, object store, other, unreadable; folders and files counted recursively.
 *
 * @covers \OCA\OpenRegister\Files\Service\File\ObjectFileTreeSurvey
 */
class ObjectFileTreeSurveyTest extends TestCase {

	/**
	 * A storage that answers the two questions the survey asks.
	 *
	 * @param bool $objectStore Whether it is an object store.
	 * @param bool $local       Whether it is local.
	 *
	 * @return IStorage
	 */
	private function storage(bool $objectStore, bool $local): IStorage {
		$storage = $this->createMock(IStorage::class);
		$storage->method('instanceOfStorage')->willReturn($objectStore);
		$storage->method('isLocal')->willReturn($local);
		return $storage;
	}//end storage()

	/**
	 * A folder on a storage with the given children.
	 *
	 * @param IStorage|null $storage  The storage; null makes it unreadable.
	 * @param array<Node>   $children The children.
	 *
	 * @return Folder
	 */
	private function folder(?IStorage $storage, array $children=[]): Folder {
		$folder = $this->createMock(Folder::class);
		if ($storage === null) {
			$folder->method('getStorage')->willThrowException(new RuntimeException('unreadable'));
		} else {
			$folder->method('getStorage')->willReturn($storage);
		}

		$folder->method('getDirectoryListing')->willReturn($children);
		return $folder;
	}//end folder()

	/**
	 * Each storage gets its kind, and an unreadable one gets null.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 *
	 * @return void
	 */
	public function testStorageKindNamesEachStorage(): void {
		$survey = new ObjectFileTreeSurvey();

		$this->assertSame('object store', $survey->storageKind(node: $this->folder(storage: $this->storage(objectStore: true, local: false))));
		$this->assertSame('local', $survey->storageKind(node: $this->folder(storage: $this->storage(objectStore: false, local: true))));
		$this->assertSame('other', $survey->storageKind(node: $this->folder(storage: $this->storage(objectStore: false, local: false))));
		$this->assertNull($survey->storageKind(node: $this->folder(storage: null)));
	}//end testStorageKindNamesEachStorage()

	/**
	 * A tree is measured as its kind, its folders and its files, recursively.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 *
	 * @return void
	 */
	public function testMeasureCountsFoldersAndFilesRecursively(): void {
		$local = $this->storage(objectStore: false, local: true);
		$inner = $this->folder(storage: $local, children: [$this->createMock(File::class), $this->createMock(File::class)]);
		$tree = $this->folder(storage: $local, children: [$inner, $this->folder(storage: $local), $this->createMock(File::class)]);

		$this->assertSame(['local', 2, 3], (new ObjectFileTreeSurvey())->measure(source: $tree));
	}//end testMeasureCountsFoldersAndFilesRecursively()

	/**
	 * An unreadable storage, or a listing that throws, measures as null.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 *
	 * @return void
	 */
	public function testMeasureIsNullWhenTheTreeCannotBeRead(): void {
		$survey = new ObjectFileTreeSurvey();
		$this->assertNull($survey->measure(source: $this->folder(storage: null)));

		$broken = $this->createMock(Folder::class);
		$broken->method('getStorage')->willReturn($this->storage(objectStore: false, local: true));
		$broken->method('getDirectoryListing')->willThrowException(new RuntimeException('listing failed'));
		$this->assertNull($survey->measure(source: $broken));
	}//end testMeasureIsNullWhenTheTreeCannotBeRead()
}//end class
