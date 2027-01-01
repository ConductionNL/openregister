<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadScanUnavailable;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\MalwareScanRefusal;
use OCA\OpenRegister\Service\File\ObjectFileCarrier;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;

/**
 * A file an imported instance set carries is scanned before it is attached (REQ-UMS-001, REQ-IPC-005).
 */
final class ObjectFileCarrierTest extends TestCase {

	public function testAttachScansTheBytesThenWritesAndRecordsTheVerdict(): void {
		$order = [];
		$file  = $this->createMock(File::class);
		$file->method('getId')->willReturn(42);

		$files = $this->createMock(ObjectFilesInterface::class);
		$files->expects($this->once())->method('addFile')->willReturnCallback(
			function (FileTarget $target, FileUpload $upload) use (&$order, $file): File {
				$order[] = 'write';
				$this->assertSame('uuid-1', $target->object);
				$this->assertSame(7, $target->registerId);
				$this->assertSame('a.txt', $upload->fileName);
				$this->assertSame('bytes', $upload->content);
				$this->assertFalse($upload->share);
				return $file;
			}
		);

		$check = $this->createMock(UploadMalwareCheckInterface::class);
		$check->expects($this->once())->method('scanBytes')->with('a.txt', 'bytes')->willReturnCallback(
			function () use (&$order): array {
				$order[] = 'scan';
				return ['status' => 'clean'];
			}
		);
		$check->expects($this->once())->method('record')->with(42, ['status' => 'clean'])->willReturn(true);

		(new ObjectFileCarrier(files: $files, malwareCheck: $check))->attach('uuid-1', 7, 'a.txt', 'bytes');

		$this->assertSame(['scan', 'write'], $order);
	}

	public function testAnInfectedFileIsRefusedAndNothingIsWritten(): void {
		$files = $this->createMock(ObjectFilesInterface::class);
		$files->expects($this->never())->method('addFile');

		$check = $this->createMock(UploadMalwareCheckInterface::class);
		$check->method('scanBytes')->willThrowException(new MalwareScanRefusal(status: 422, body: ['message' => 'infected']));
		$check->expects($this->never())->method('record');

		$this->expectException(MalwareScanRefusal::class);
		(new ObjectFileCarrier(files: $files, malwareCheck: $check))->attach('uuid-1', null, 'eicar.com', 'X5O!');
	}

	/**
	 * @e2e file-actions::no-scanner-no-upload
	 */
	public function testWithoutAScannerNothingIsWritten(): void {
		$files = $this->createMock(ObjectFilesInterface::class);
		$files->expects($this->never())->method('addFile');

		$this->expectException(UploadScanUnavailable::class);
		(new ObjectFileCarrier(files: $files))->attach('uuid-1', null, 'a.txt', 'bytes');
	}
}
