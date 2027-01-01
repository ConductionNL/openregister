<?php

/**
 * Direct tests for SeedRelatedItems::useFileService.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Configuration\SeedRelatedItems;
use OCA\OpenRegister\Service\Configuration\SeedRelatedTarget;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\FileWriterInterface;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Configuration\SeedRelatedItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SeedRelatedTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileUpload::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class SeedRelatedItemsFileServiceDirectTest extends TestCase {

	/**
	 * With a file service set, a seed object's file is written through it and counted.
	 *
	 * @return void
	 */
	public function testTheFileServiceSetWritesTheSeedFile(): void {
		$uploads = [];
		$file    = $this->createMock(File::class);
		$writer  = $this->createMock(FileWriterInterface::class);
		$writer->expects($this->once())->method('addFile')->willReturnCallback(
			static function (FileTarget $target, FileUpload $upload) use (&$uploads, $file): File {
				$uploads[] = [$target->object->getUuid(), $upload->fileName, $upload->content];
				return $file;
			}
		);

		$items = new SeedRelatedItems(logger: new NullLogger());
		$items->useFileService(fileService: $writer);
		$result = ['relatedFiles' => 1];
		$items->create(target: $this->target(), result: $result);

		$this->assertSame([['obj-1', 'besluit.txt', 'Besloten.']], $uploads);
		$this->assertSame(2, $result['relatedFiles'], 'the count adds to what was there');
	}//end testTheFileServiceSetWritesTheSeedFile()

	/**
	 * Unset again, no file is written and none is counted.
	 *
	 * @return void
	 */
	public function testWithoutAFileServiceNoFileIsWritten(): void {
		$writer = $this->createMock(FileWriterInterface::class);
		$writer->expects($this->never())->method('addFile');

		$items = new SeedRelatedItems(logger: new NullLogger());
		$items->useFileService(fileService: $writer);
		$items->useFileService(fileService: null);
		$result = [];
		$items->create(target: $this->target(), result: $result);

		$this->assertSame(0, $result['relatedFiles']);
	}//end testWithoutAFileServiceNoFileIsWritten()

	/**
	 * A seed object carrying one file.
	 *
	 * @return SeedRelatedTarget
	 */
	private function target(): SeedRelatedTarget {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$target        = new SeedRelatedTarget(object: $object);
		$target->items = ['files' => [['name' => 'besluit.txt', 'content' => 'Besloten.']]];

		return $target;
	}//end target()
}//end class
