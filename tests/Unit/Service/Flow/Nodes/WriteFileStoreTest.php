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
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileDisk;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileGuard;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileOnObject;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileRights;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileScannedWrite;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileStore;
use OCP\Files\File;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The update right is checked before anything is scanned or written.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
 */
class WriteFileStoreTest extends TestCase {

	private array $write = ['uuid' => 'obj-1', 'name' => 'a.txt', 'content' => 'body', 'share' => false];

	private function store(bool $mayUpdate, int $scans): WriteFileStore {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => vsprintf($text, $params));
		$rights = $this->createMock(ObjectUpdateRightsInterface::class);
		$rights->method('mayUpdateObject')->willReturn($mayUpdate);
		$scanner = $this->createMock(UploadMalwareCheckInterface::class);
		$scanner->expects($this->exactly($scans))->method('scanBytes')->willReturn(['verdict' => 'clean']);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findSilent')->willReturn(new ObjectEntity());
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(7);
		$file->method('getName')->willReturn('a.txt');
		$files = $this->createMock(ObjectFileWriterInterface::class);
		$files->method('writeObjectFile')->willReturn($file);

		return new WriteFileStore(
			new WriteFileRights($rights, $l10n),
			new WriteFileScannedWrite(new WriteFileGuard($l10n, $scanner), new WriteFileDisk(new WriteFileOnObject($objects, $files), $l10n))
		);
	}

	private function actor(): IUser {
		$actor = $this->createMock(IUser::class);
		$actor->method('getUID')->willReturn('betalingen');
		return $actor;
	}

	public function testWritesTheFileWhenTheUserMayUpdate(): void {
		$this->assertSame(['id' => 7, 'name' => 'a.txt'], $this->store(true, 1)->write($this->write, $this->actor()));
	}

	public function testRefusesWithoutScanningWhenTheUserMayNotUpdate(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('may not change object obj-1');
		$this->store(false, 0)->write($this->write, $this->actor());
	}
}
