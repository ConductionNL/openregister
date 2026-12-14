<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use Exception;
use OCA\OpenRegister\Service\File\FileBatchRequest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\FileBatchHandler;
use OCA\OpenRegister\Service\FileService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class FileBatchHandlerTest extends TestCase {
	private FileBatchHandler $handler;
	private LoggerInterface&MockObject $logger;
	private FileService&MockObject $fileService;

	protected function setUp(): void {
		parent::setUp();

		$this->logger = $this->createMock(LoggerInterface::class);
		$this->fileService = $this->createMock(FileService::class);

		$this->handler = new FileBatchHandler($this->logger);

		$this->handler->setFileService($this->fileService);
	}

	private function createObjectEntity(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('abc-123');
		return $object;
	}

	/**
	 * Test batch publish succeeds for all files.
	 */
	public function testBatchPublishSuccess(): void {
		$object = $this->createObjectEntity();

		$this->fileService
			->expects($this->exactly(3))
			->method('publishFile');

		$result = $this->handler->runBatch(request: new FileBatchRequest(object: $object, action: 'publish', params: []), fileIds: [42, 43, 44]);

		$this->assertEquals(3, $result['summary']['total']);
		$this->assertEquals(3, $result['summary']['succeeded']);
		$this->assertEquals(0, $result['summary']['failed']);
	}

	/**
	 * Test batch with partial failure returns mixed results.
	 */
	public function testBatchPartialFailure(): void {
		$object = $this->createObjectEntity();

		$this->fileService
			->method('deleteFile')
			->willReturnCallback(function ($file, $obj) {
				if ($file === 43) {
					throw new Exception('File is locked');
				}
				return true;
			});

		$result = $this->handler->runBatch(request: new FileBatchRequest(object: $object, action: 'delete', params: []), fileIds: [42, 43, 44]);

		$this->assertEquals(3, $result['summary']['total']);
		$this->assertEquals(2, $result['summary']['succeeded']);
		$this->assertEquals(1, $result['summary']['failed']);
		$this->assertFalse($result['results'][1]['success']);
	}

	/**
	 * Test batch size limit throws exception.
	 */
	public function testBatchSizeLimit(): void {
		$object = $this->createObjectEntity();
		$fileIds = range(1, 101);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Batch operations are limited to 100 files per request');

		$this->handler->runBatch(request: new FileBatchRequest(object: $object, action: 'publish', params: []), fileIds: $fileIds);
	}

	/**
	 * Test invalid batch action throws exception.
	 */
	public function testBatchInvalidAction(): void {
		$object = $this->createObjectEntity();

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Invalid batch action');

		$this->handler->runBatch(request: new FileBatchRequest(object: $object, action: 'archive', params: []), fileIds: [42]);
	}

	/**
	 * Test empty file IDs throws exception.
	 */
	public function testBatchEmptyFileIds(): void {
		$object = $this->createObjectEntity();

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No file IDs provided');

		$this->handler->runBatch(request: new FileBatchRequest(object: $object, action: 'publish', params: []), fileIds: []);
	}

	/**
	 * A delete the file service reports as not done is a failed item of the batch.
	 */
	public function testBatchDeleteOfAFileThatIsStillThereFails(): void {
		$object = $this->createObjectEntity();

		$this->fileService
			->method('deleteFile')
			->willReturnCallback(static fn ($file, $obj): bool => $file !== 43);

		$result = $this->handler->runBatch(request: new FileBatchRequest(object: $object, action: 'delete', params: []), fileIds: [42, 43]);

		$this->assertEquals(1, $result['summary']['succeeded']);
		$this->assertEquals(1, $result['summary']['failed']);
		$this->assertFalse($result['results'][1]['success']);
	}

	/**
	 * REQ-FPW-104: a publish batch hands its depublication date to every file.
	 *
	 * @spec openspec/specs/file-publication-window/spec.md#requirement-publishing-records-the-window-req-fpw-104
	 */
	public function testAPublishBatchPassesItsDepublicationDate(): void {
		$object = $this->createObjectEntity();
		$end = (new \DateTime('+30 days'))->setTime(0, 0);
		$seen = [];
		$this->fileService->method('publishFile')->willReturnCallback(
			function ($obj, $file, $depublished = null) use (&$seen) {
				$seen[$file] = $depublished?->format('Y-m-d');
				return $this->createMock(\OCP\Files\File::class);
			}
		);

		$result = $this->handler->runBatch(
			request: new FileBatchRequest(object: $object, action: 'publish', params: ['depublished' => $end->format('Y-m-d')]),
			fileIds: [42, 43]
		);

		$this->assertSame(2, $result['summary']['succeeded']);
		$this->assertSame([42 => $end->format('Y-m-d'), 43 => $end->format('Y-m-d')], $seen);
	}

	/**
	 * REQ-FPW-104: without a depublication date the files are published with no end.
	 */
	public function testAPublishBatchWithoutADateHasNoEnd(): void {
		$object = $this->createObjectEntity();
		$this->fileService->expects($this->once())->method('publishFile')->with($object, 42, null);

		$this->handler->runBatch(request: new FileBatchRequest(object: $object, action: 'publish', params: ['depublished' => '']), fileIds: [42]);
	}

	/**
	 * REQ-FPW-104: a date in the past refuses the whole batch before any file is published.
	 */
	public function testAPastDepublicationDateRefusesTheBatch(): void {
		$object = $this->createObjectEntity();
		$this->fileService->expects($this->never())->method('publishFile');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('A depublication date must lie in the future');

		$this->handler->runBatch(request: new FileBatchRequest(object: $object, action: 'publish', params: ['depublished' => '2020-01-01']), fileIds: [42]);
	}

	/**
	 * REQ-FPW-104: a date that cannot be read refuses the whole batch.
	 */
	public function testAnUnreadableDepublicationDateRefusesTheBatch(): void {
		$object = $this->createObjectEntity();
		$this->fileService->expects($this->never())->method('publishFile');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('depublished must be an ISO 8601 date or date-time');

		$this->handler->runBatch(request: new FileBatchRequest(object: $object, action: 'publish', params: ['depublished' => 'next week']), fileIds: [42]);
	}
}
