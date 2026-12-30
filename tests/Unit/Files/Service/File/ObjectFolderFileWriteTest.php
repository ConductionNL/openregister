<?php

/**
 * ObjectFolderFileWrite: an upload is scanned before it is written, and refused without a scanner.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\File\ObjectFolderFileWrite;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\MalwareScanRefusal;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCA\OpenRegister\Tests\Unit\Service\File\PassingUploadMalwareCheck;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\ObjectFolderFileWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileUpload::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\MalwareScanRefusal::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class ObjectFolderFileWriteTest extends TestCase {

	private FileServiceInterface&MockObject $fileService;

	protected function setUp(): void {
		parent::setUp();
		$this->fileService = $this->createMock(FileServiceInterface::class);
	}//end setUp()

	public function testTheFileIsScannedWrittenByItsPathAndItsVerdictRecorded(): void {
		$object = new ObjectEntity();
		$stored = $this->createMock(File::class);
		$stored->method('getId')->willReturn(42);
		$check = new PassingUploadMalwareCheck();
		$this->fileService->expects($this->once())->method('addFile')
			->with(
				$this->callback(static fn (FileTarget $t): bool => $t->object === $object),
				$this->callback(static fn (FileUpload $u): bool => $u->fileName === 'docs/a.pdf' && $u->content === 'bytes' && $u->share === false)
			)
			->willReturn($stored);

		$file = (new ObjectFolderFileWrite(fileService: $this->fileService, malwareCheck: $check))
			->store(object: $object, upload: new FileUpload(fileName: 'docs/a.pdf', content: 'bytes', share: false));

		$this->assertSame($stored, $file);
		$this->assertSame(['a.pdf'], $check->scanned);
		$this->assertSame([42], $check->recorded);
	}//end testTheFileIsScannedWrittenByItsPathAndItsVerdictRecorded()

	public function testWithoutAScannerNothingIsWritten(): void {
		$this->fileService->expects($this->never())->method('addFile');

		$this->expectException(MalwareScanRefusal::class);
		(new ObjectFolderFileWrite(fileService: $this->fileService))
			->store(object: new ObjectEntity(), upload: new FileUpload(fileName: 'a.pdf', content: 'bytes', share: false));
	}//end testWithoutAScannerNothingIsWritten()

	public function testAnInfectedFileIsNotWritten(): void {
		$this->fileService->expects($this->never())->method('addFile');

		$this->expectException(MalwareScanRefusal::class);
		(new ObjectFolderFileWrite(fileService: $this->fileService, malwareCheck: PassingUploadMalwareCheck::refusing('a.pdf')))
			->store(object: new ObjectEntity(), upload: new FileUpload(fileName: 'docs/a.pdf', content: 'bytes', share: false));
	}//end testAnInfectedFileIsNotWritten()
}//end class
