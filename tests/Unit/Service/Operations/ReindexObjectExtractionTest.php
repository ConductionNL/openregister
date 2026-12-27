<?php

/**
 * ReindexObjectExtraction: an object's own text is re-extracted first, then each of its files' text.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\TextExtractionServiceInterface;
use OCA\OpenRegister\Service\Operations\ReindexObjectExtraction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ReindexObjectExtraction::class)]
final class ReindexObjectExtractionTest extends TestCase {

	/**
	 * The object is re-extracted with force, then every file the object holds, in order.
	 *
	 * @return void
	 */
	public function testTheObjectThenEachOfItsFilesIsReExtracted(): void {
		$calls = [];
		$extractor = $this->createMock(TextExtractionServiceInterface::class);
		$extractor->expects($this->once())->method('extractObject')
			->willReturnCallback(static function (int $objectId, bool $forceReExtract) use (&$calls): void {
				$calls[] = 'object:'.$objectId.':'.var_export($forceReExtract, true);
			});
		$extractor->expects($this->exactly(2))->method('reextractFile')
			->willReturnCallback(static function (int $fileId) use (&$calls): void {
				$calls[] = 'file:'.$fileId;
			});
		$files = $this->createMock(ObjectFileRecordsInterface::class);
		$files->expects($this->once())->method('getFileIdsForObjects')->with(['u-1'])->willReturn(['u-1' => ['7', 9]]);

		(new ReindexObjectExtraction($extractor, $files))->reindex(object: self::object());

		$this->assertSame(['object:42:true', 'file:7', 'file:9'], $calls);
	}//end testTheObjectThenEachOfItsFilesIsReExtracted()

	/**
	 * An object without files re-extracts only its own text.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutFilesReExtractsOnlyItself(): void {
		$extractor = $this->createMock(TextExtractionServiceInterface::class);
		$extractor->expects($this->once())->method('extractObject');
		$extractor->expects($this->never())->method('reextractFile');
		$files = $this->createMock(ObjectFileRecordsInterface::class);
		$files->method('getFileIdsForObjects')->willReturn([]);

		(new ReindexObjectExtraction($extractor, $files))->reindex(object: self::object());
	}//end testAnObjectWithoutFilesReExtractsOnlyItself()

	/**
	 * A failing object extraction reaches the caller, and no file is re-extracted.
	 *
	 * @return void
	 */
	public function testAFailingExtractionReachesTheCaller(): void {
		$extractor = $this->createMock(TextExtractionServiceInterface::class);
		$extractor->method('extractObject')->willThrowException(new RuntimeException('extractor down'));
		$extractor->expects($this->never())->method('reextractFile');

		$this->expectExceptionMessage('extractor down');
		(new ReindexObjectExtraction($extractor, $this->createMock(ObjectFileRecordsInterface::class)))->reindex(object: self::object());
	}//end testAFailingExtractionReachesTheCaller()

	/**
	 * An object with id 42 and uuid u-1.
	 *
	 * @return ObjectEntity
	 */
	private static function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(42);
		$object->setUuid('u-1');
		return $object;
	}//end object()
}//end class
