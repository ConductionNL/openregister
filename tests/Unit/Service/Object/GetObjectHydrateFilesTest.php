<?php

/**
 * File hydration writes a file's metadata onto the property its name prefixes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\GetObject;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Service\Object\GetObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class GetObjectHydrateFilesTest extends TestCase {

	/**
	 * A file whose prefix names an existing property replaces it with the file's metadata;
	 * a file whose prefix names no property is skipped.
	 *
	 * @return void
	 */
	public function testFileMetadataLandsOnThePrefixedPropertyOnly(): void {
		$matching = $this->createMock(File::class);
		$matching->method('getName')->willReturn('photo_1.png');
		$matching->method('getMimeType')->willReturn('image/png');
		$matching->method('getSize')->willReturn(42);
		$matching->method('getPath')->willReturn('/files/photo_1.png');

		$stray = $this->createMock(File::class);
		$stray->method('getName')->willReturn('missing_2.txt');
		$stray->expects($this->never())->method('getMimeType');

		$object = new ObjectEntity();
		$object->setObject(['photo' => 'old', 'title' => 'T']);

		$handler = (new ReflectionClass(GetObject::class))->newInstanceWithoutConstructor();
		$method  = (new ReflectionClass(GetObject::class))->getMethod('hydrateFiles');
		$result  = $method->invoke($handler, $object, [$stray, $matching]);

		$this->assertSame($object, $result);
		$data = $result->getObject();
		$this->assertSame(['name' => 'photo_1.png', 'type' => 'image/png', 'size' => 42, 'url' => '/files/photo_1.png'], $data['photo']);
		$this->assertSame('T', $data['title']);
		$this->assertArrayNotHasKey('missing', $data);
	}//end testFileMetadataLandsOnThePrefixedPropertyOnly()
}//end class
