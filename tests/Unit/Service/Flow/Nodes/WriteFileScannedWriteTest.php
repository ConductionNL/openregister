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
use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileDisk;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileGuard;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileOnObject;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileScannedWrite;
use OCP\Files\File;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Scan first, then write, then record the verdict on the written file.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
 */
class WriteFileScannedWriteTest extends TestCase {

	private array $write = ['uuid' => 'obj-1', 'name' => 'a.txt', 'content' => 'body', 'share' => false];

	private function scannedWrite(UploadMalwareCheckInterface $scanner, bool $writes): WriteFileScannedWrite {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => vsprintf($text, $params));
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findSilent')->willReturn(new ObjectEntity());
		$files = $this->createMock(ObjectFileWriterInterface::class);
		$file  = $this->createMock(File::class);
		$file->method('getId')->willReturn(42);
		$file->method('getName')->willReturn('a.txt');
		if ($writes === true) {
			$files->expects($this->once())->method('writeObjectFile')->willReturn($file);
		} else {
			$files->expects($this->never())->method('writeObjectFile');
		}

		return new WriteFileScannedWrite(new WriteFileGuard($l10n, $scanner), new WriteFileDisk(new WriteFileOnObject($objects, $files), $l10n));
	}

	public function testScansWritesAndRecordsTheVerdictOnTheFile(): void {
		$scanner = $this->createMock(UploadMalwareCheckInterface::class);
		$scanner->expects($this->once())->method('scanBytes')->willReturn(['verdict' => 'clean']);
		$scanner->expects($this->once())->method('record')->with(42, ['verdict' => 'clean']);

		$this->assertSame(['id' => 42, 'name' => 'a.txt'], $this->scannedWrite($scanner, true)->write($this->write));
	}

	public function testARefusedScanWritesNothing(): void {
		$scanner = $this->createMock(UploadMalwareCheckInterface::class);
		$scanner->method('scanBytes')->willThrowException(new RuntimeException('infected'));
		$scanner->expects($this->never())->method('record');

		$this->expectExceptionMessage('was not written on object obj-1: infected');
		$this->scannedWrite($scanner, false)->write($this->write);
	}
}
