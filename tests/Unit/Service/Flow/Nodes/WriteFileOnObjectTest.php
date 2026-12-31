<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileOnObject;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;

/**
 * The file is written on the object found by the planned uuid.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
class WriteFileOnObjectTest extends TestCase {

	public function testWritesTheFileOnTheFoundObject(): void {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$file = $this->createMock(File::class);

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('findSilent')->with('obj-1')->willReturn($object);
		$files = $this->createMock(ObjectFileWriterInterface::class);
		$files->expects($this->once())->method('writeSharedObjectFile')->with($object, ['name' => 'a.txt', 'content' => 'body'])->willReturn($file);
		$files->expects($this->never())->method('writeObjectFile');

		$this->assertSame($file, (new WriteFileOnObject($objects, $files))->put(['uuid' => 'obj-1', 'name' => 'a.txt', 'content' => 'body', 'share' => true]));
	}

	public function testAnUnsharedWriteDoesNotShare(): void {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$file = $this->createMock(File::class);

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findSilent')->willReturn($object);
		$files = $this->createMock(ObjectFileWriterInterface::class);
		$files->expects($this->once())->method('writeObjectFile')->with($object, 'a.txt', 'body')->willReturn($file);
		$files->expects($this->never())->method('writeSharedObjectFile');

		$this->assertSame($file, (new WriteFileOnObject($objects, $files))->put(['uuid' => 'obj-1', 'name' => 'a.txt', 'content' => 'body', 'share' => false]));
	}

	public function testALookupFailureReachesTheCaller(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findSilent')->willThrowException(new \RuntimeException('gone'));
		$files = $this->createMock(ObjectFileWriterInterface::class);
		$files->expects($this->never())->method('writeObjectFile');

		$this->expectExceptionMessage('gone');
		(new WriteFileOnObject($objects, $files))->put(['uuid' => 'x', 'name' => 'a', 'content' => '', 'share' => false]);
	}
}
