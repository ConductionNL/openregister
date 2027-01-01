<?php

/**
 * PlatformShareObjects: finds the object whose folder a share points at, and that object's schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/platform-share-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Sharing\PlatformShareObjects;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Share\IShare;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for PlatformShareObjects.
 */
class PlatformShareObjectsTest extends TestCase {

	private const UUID = '0a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d';

	private MagicMapperInterface&MockObject $objects;

	private SchemaMapperInterface&MockObject $schemas;

	private PlatformShareObjects $subject;

	/**
	 * Build the subject over mocked mappers.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$this->schemas = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$this->subject = new PlatformShareObjects(objects: $this->objects, schemas: $this->schemas);
	}//end setUp()

	/**
	 * A share on a node that is not a folder belongs to no object, and no lookup is made.
	 *
	 * @return void
	 */
	public function testAShareOnAFileBelongsToNoObject(): void {
		$file = $this->createMock(originalClassName: File::class);
		$share = $this->createMock(originalClassName: IShare::class);
		$share->method('getNode')->willReturn($file);
		$this->objects->expects($this->never())->method('findStoredAcrossAllMagicTables');

		$this->assertSame(expected: null, actual: $this->subject->objectOf(share: $share));
	}//end testAShareOnAFileBelongsToNoObject()

	/**
	 * A folder whose name is not a UUID belongs to no object, and no lookup is made.
	 *
	 * @return void
	 */
	public function testAFolderNotNamedByAUuidBelongsToNoObject(): void {
		$share = $this->shareOnFolder(name: 'Documents', id: 7);
		$this->objects->expects($this->never())->method('findStoredAcrossAllMagicTables');

		$this->assertSame(expected: null, actual: $this->subject->objectOf(share: $share));
	}//end testAFolderNotNamedByAUuidBelongsToNoObject()

	/**
	 * Of the objects stored under the folder's UUID, the one whose folder is this folder is returned.
	 *
	 * @return void
	 */
	public function testTheObjectWhoseFolderIsThisFolderIsReturned(): void {
		$other = new ObjectEntity();
		$other->setFolder('99');
		$owner = new ObjectEntity();
		$owner->setFolder('7');
		$this->objects->expects($this->once())
			->method('findStoredAcrossAllMagicTables')
			->with([self::UUID])
			->willReturn([$other, $owner]);

		$found = $this->subject->objectOf(share: $this->shareOnFolder(name: self::UUID, id: 7));

		$this->assertSame(expected: $owner, actual: $found);
	}//end testTheObjectWhoseFolderIsThisFolderIsReturned()

	/**
	 * When no stored object owns the folder, there is no object.
	 *
	 * @return void
	 */
	public function testAFolderNoStoredObjectOwnsBelongsToNoObject(): void {
		$other = new ObjectEntity();
		$other->setFolder('99');
		$this->objects->method('findStoredAcrossAllMagicTables')->willReturn([$other]);

		$this->assertSame(
			expected: null,
			actual: $this->subject->objectOf(share: $this->shareOnFolder(name: self::UUID, id: 7))
		);
	}//end testAFolderNoStoredObjectOwnsBelongsToNoObject()

	/**
	 * The schema is looked up by the object's schema id.
	 *
	 * @return void
	 */
	public function testTheSchemaIsLookedUpByTheObjectsSchemaId(): void {
		$object = new ObjectEntity();
		$object->setSchema('12');
		$schema = new Schema();
		$this->schemas->expects($this->once())->method('find')->with(id: '12')->willReturn($schema);

		$this->assertSame(expected: $schema, actual: $this->subject->schemaOf(object: $object));
	}//end testTheSchemaIsLookedUpByTheObjectsSchemaId()

	/**
	 * A schema that cannot be loaded is no schema, not an error.
	 *
	 * @return void
	 */
	public function testASchemaThatCannotBeLoadedIsNoSchema(): void {
		$object = new ObjectEntity();
		$object->setSchema('12');
		$this->schemas->method('find')->willThrowException(new RuntimeException('gone'));

		$this->assertSame(expected: null, actual: $this->subject->schemaOf(object: $object));
	}//end testASchemaThatCannotBeLoadedIsNoSchema()

	/**
	 * Build a share whose node is a folder with the given name and id.
	 *
	 * @param string $name The folder name.
	 * @param int    $id   The folder id.
	 *
	 * @return IShare
	 */
	private function shareOnFolder(string $name, int $id): IShare {
		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('getName')->willReturn($name);
		$folder->method('getId')->willReturn($id);
		$share = $this->createMock(originalClassName: IShare::class);
		$share->method('getNode')->willReturn($folder);

		return $share;
	}//end shareOnFolder()
}//end class
