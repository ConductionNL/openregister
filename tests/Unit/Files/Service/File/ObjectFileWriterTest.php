<?php

/**
 * ObjectFileWriter: the Kernel contract takes the entity interface, the writer a stored object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\File\ObjectFileWriter;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\ObjectFileWriter::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileUpload::class)]
class ObjectFileWriterTest extends TestCase {

	public function testAStoredObjectGetsTheFileInItsFolder(): void {
		$object = new ObjectEntity();
		$file   = $this->createMock(File::class);
		$files  = $this->createMock(FileServiceInterface::class);
		$files->expects($this->once())
			->method('saveFile')
			->with(
				$this->identicalTo($object),
				$this->callback(static fn (FileUpload $upload): bool => $upload->fileName === 'report.txt' && $upload->content === 'hello' && $upload->share === true)
			)
			->willReturn($file);

		$saved = (new ObjectFileWriter(files: $files))->writeSharedObjectFile(object: $object, file: ['name' => 'report.txt', 'content' => 'hello']);

		$this->assertSame($file, $saved);
	}//end testAStoredObjectGetsTheFileInItsFolder()

	public function testASharedWriteSharesTheNewFileAndAPlainWriteDoesNot(): void {
		$object = new ObjectEntity();
		$shared = [];
		$files  = $this->createMock(FileServiceInterface::class);
		$files->method('saveFile')->willReturnCallback(
			function (ObjectEntity $o, FileUpload $upload) use (&$shared): File {
				$shared[] = $upload->share;
				return $this->createMock(File::class);
			}
		);

		$writer = new ObjectFileWriter(files: $files);
		$writer->writeObjectFile(object: $object, fileName: 'a.txt', content: 'a');
		$writer->writeSharedObjectFile(object: $object, file: ['name' => 'b.txt', 'content' => 'b']);

		$this->assertSame([false, true], $shared);
	}//end testASharedWriteSharesTheNewFileAndAPlainWriteDoesNot()

	public function testAnObjectThatIsNotStoredIsRefusedAndNothingIsSaved(): void {
		$files = $this->createMock(FileServiceInterface::class);
		$files->expects($this->never())->method('saveFile');

		$this->expectException(InvalidArgumentException::class);
		(new ObjectFileWriter(files: $files))->writeObjectFile(object: $this->createMock(ObjectEntityInterface::class), fileName: 'x.txt', content: 'x');
	}//end testAnObjectThatIsNotStoredIsRefusedAndNothingIsSaved()
}//end class
