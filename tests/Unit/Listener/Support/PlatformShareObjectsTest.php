<?php

/**
 * PlatformShareObjects: finds the object a shared folder belongs to, and its schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener\Support;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Listener\Support\PlatformShareObjects;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Share\IShare;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Listener\Support\PlatformShareObjects
 */
class PlatformShareObjectsTest extends TestCase {

	private const UUID = '0b7f2f4e-1c2d-4e5f-8a9b-0c1d2e3f4a5b';

	/**
	 * A share on the given node.
	 *
	 * @param mixed $node The node.
	 *
	 * @return IShare
	 */
	private function shareOn(mixed $node): IShare {
		$share = $this->createMock(IShare::class);
		$share->method('getNode')->willReturn($node);

		return $share;
	}//end shareOn()

	/**
	 * A folder with a name and an id.
	 *
	 * @param string $name The folder name.
	 * @param int    $id   The folder id.
	 *
	 * @return Folder
	 */
	private function folder(string $name, int $id): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn($name);
		$folder->method('getId')->willReturn($id);

		return $folder;
	}//end folder()

	/**
	 * A node that is not a folder names no object and asks no lookup.
	 *
	 * @return void
	 */
	public function testAFileIsNoObjectFolder(): void {
		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->expects($this->never())->method('findStoredAcrossAllMagicTables');
		$subject = new PlatformShareObjects($objects, $this->createMock(SchemaMapperInterface::class));

		$this->assertNull($subject->objectOf($this->shareOn($this->createMock(File::class))));
	}//end testAFileIsNoObjectFolder()

	/**
	 * A folder whose name is not a uuid is never taken for an object's folder.
	 *
	 * @return void
	 */
	public function testAFolderNotNamedByAUuidIsNoObjectFolder(): void {
		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->expects($this->never())->method('findStoredAcrossAllMagicTables');
		$subject = new PlatformShareObjects($objects, $this->createMock(SchemaMapperInterface::class));

		$this->assertNull($subject->objectOf($this->shareOn($this->folder('Documents', 5))));
	}//end testAFolderNotNamedByAUuidIsNoObjectFolder()

	/**
	 * The object is the one that records this very folder.
	 *
	 * @return void
	 */
	public function testTheObjectRecordingTheFolderIsFound(): void {
		$other = new ObjectEntity();
		$other->setFolder('99');
		$owner = new ObjectEntity();
		$owner->setFolder('5');

		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->method('findStoredAcrossAllMagicTables')->with(uuids: [self::UUID])->willReturn([$other, $owner]);
		$subject = new PlatformShareObjects($objects, $this->createMock(SchemaMapperInterface::class));

		$this->assertSame($owner, $subject->objectOf($this->shareOn($this->folder(self::UUID, 5))));
	}//end testTheObjectRecordingTheFolderIsFound()

	/**
	 * A uuid-named folder that no object records is a user's own folder.
	 *
	 * @return void
	 */
	public function testAUuidNamedFolderNoObjectRecordsIsNotAnObjectFolder(): void {
		$other = new ObjectEntity();
		$other->setFolder('99');

		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->method('findStoredAcrossAllMagicTables')->willReturn([$other]);
		$subject = new PlatformShareObjects($objects, $this->createMock(SchemaMapperInterface::class));

		$this->assertNull($subject->objectOf($this->shareOn($this->folder(self::UUID, 5))));
	}//end testAUuidNamedFolderNoObjectRecordsIsNotAnObjectFolder()

	/**
	 * The schema is loaded by the object's schema id.
	 *
	 * @return void
	 */
	public function testTheSchemaIsLoadedById(): void {
		$object = new ObjectEntity();
		$object->setSchema('12');
		$schema = new Schema();

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->with(id: '12')->willReturn($schema);
		$subject = new PlatformShareObjects($this->createMock(MagicMapperInterface::class), $schemas);

		$this->assertSame($schema, $subject->schemaOf($object));
	}//end testTheSchemaIsLoadedById()

	/**
	 * A schema that cannot be loaded is null, not an error.
	 *
	 * @return void
	 */
	public function testASchemaThatCannotBeLoadedIsNull(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new RuntimeException('gone'));
		$subject = new PlatformShareObjects($this->createMock(MagicMapperInterface::class), $schemas);

		$this->assertNull($subject->schemaOf(new ObjectEntity()));
	}//end testASchemaThatCannotBeLoadedIsNull()
}//end class
