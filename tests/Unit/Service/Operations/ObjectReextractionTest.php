<?php

/**
 * ObjectReextraction: an object's text is re-extracted, then the text of every file attached to it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectTextReextractorInterface;
use OCA\OpenRegister\Kernel\Contracts\TextExtractionServiceInterface;
use OCA\OpenRegister\Service\Operations\ObjectReextraction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ObjectReextraction::class)]
#[UsesClass(ObjectEntity::class)]
final class ObjectReextractionTest extends TestCase {

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(42);
		$object->setUuid('u-1');
		return $object;
	}

	public function testTheObjectIsForcedThenEveryAttachedFile(): void {
		$extractor = $this->createMock(TextExtractionServiceInterface::class);
		$files = $this->createMock(ObjectFileRecordsInterface::class);
		$objects = $this->createMock(ObjectTextReextractorInterface::class);
		$calls = [];
		$extractor->expects($this->never())->method('extractObject');
		$objects->expects($this->once())->method('reextractObject')
			->willReturnCallback(function (int $objectId) use (&$calls): void {
				$calls[] = ['object', $objectId];
			});
		$files->expects($this->once())->method('getFileIdsForObjects')->with(['u-1'])->willReturn(['u-1' => ['7', 9]]);
		$extractor->expects($this->exactly(2))->method('reextractFile')
			->willReturnCallback(function (int $fileId) use (&$calls): void {
				$calls[] = ['file', $fileId];
			});

		(new ObjectReextraction($extractor, $files, $objects))->reextract(object: $this->object());

		$this->assertSame([['object', 42], ['file', 7], ['file', 9]], $calls);
	}

	public function testAnObjectWithoutFilesReextractsOnlyItself(): void {
		$extractor = $this->createMock(TextExtractionServiceInterface::class);
		$files = $this->createMock(ObjectFileRecordsInterface::class);
		$objects = $this->createMock(ObjectTextReextractorInterface::class);
		$objects->expects($this->once())->method('reextractObject');
		$files->method('getFileIdsForObjects')->willReturn([]);
		$extractor->expects($this->never())->method('reextractFile');

		(new ObjectReextraction($extractor, $files, $objects))->reextract(object: $this->object());
	}

	public function testAFailedExtractionIsPassedOn(): void {
		$extractor = $this->createMock(TextExtractionServiceInterface::class);
		$files = $this->createMock(ObjectFileRecordsInterface::class);
		$objects = $this->createMock(ObjectTextReextractorInterface::class);
		$objects->method('reextractObject')->willThrowException(new RuntimeException('no text'));
		$files->expects($this->never())->method('getFileIdsForObjects');

		$this->expectExceptionMessage('no text');
		(new ObjectReextraction($extractor, $files, $objects))->reextract(object: $this->object());
	}
}
