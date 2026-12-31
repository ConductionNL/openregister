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
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileDisk;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileOnObject;
use OCP\Files\File;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The object is found by uuid, the file is written on it, and a failure names the file.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
 */
class WriteFileDiskTest extends TestCase {

	private const WRITE = ['uuid' => 'o-1', 'name' => 'a.txt', 'content' => 'abc', 'share' => true];

	private function disk(ObjectFileWriterInterface $files): WriteFileDisk {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => vsprintf($text, $params));
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findSilent')->willReturnCallback(
			static function (string $id): ObjectEntity {
				$object = new ObjectEntity();
				$object->setUuid($id);
				return $object;
			}
		);
		return new WriteFileDisk(new WriteFileOnObject($objects, $files), $l10n);
	}

	public function testWritesTheFileOnTheFoundObject(): void {
		$file  = $this->createMock(File::class);
		$files = $this->createMock(ObjectFileWriterInterface::class);
		$files->expects($this->once())->method('writeSharedObjectFile')
			->with($this->callback(static fn (ObjectEntity $o): bool => $o->getUuid() === 'o-1'), ['name' => 'a.txt', 'content' => 'abc'])
			->willReturn($file);
		$this->assertSame($file, $this->disk($files)->stored(self::WRITE));
	}

	public function testAFailureNamesTheFileAndObjectAndKeepsTheCause(): void {
		$files = $this->createMock(ObjectFileWriterInterface::class);
		$files->method('writeSharedObjectFile')->willThrowException(new \Exception('disk full'));
		try {
			$this->disk($files)->stored(self::WRITE);
			$this->fail('Expected a failure');
		} catch (RuntimeException $e) {
			$this->assertSame('The file "a.txt" could not be written on object o-1: disk full', $e->getMessage());
			$this->assertSame('disk full', $e->getPrevious()?->getMessage());
		}
	}
}
