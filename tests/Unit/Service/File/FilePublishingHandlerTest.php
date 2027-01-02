<?php

declare(strict_types=1);

/**
 * FilePublishingHandler Unit Tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 * @author   OpenRegister Team
 * @license  EUPL-1.2
 * @link     https://github.com/OpenRegister/OpenRegister
 */

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use Exception;
use OCA\OpenRegister\Files\Db\FileMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\FilePublishingBasics;
use OCA\OpenRegister\Service\File\FilePublishingHandler;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Kernel\Contracts\Core\PublicationRefusalInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;
use OCP\IServerContainer;
use OCP\IUser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for FilePublishingHandler
 *
 * Tests file publishing (creating public shares), unpublishing (removing shares),
 * and ZIP archive creation for object files.
 */
class FilePublishingHandlerTest extends TestCase {
	use PassThroughDigestsTrait;
	/** @var FilePublishingHandler */
	private FilePublishingHandler $handler;

	/** @var MagicMapper&MockObject */
	private MagicMapper $objectEntityMapper;

	/** @var FileMapper&MockObject */
	private FileMapper $fileMapper;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var FileService&MockObject */
	private FileService $fileService;

	/** @var IServerContainer&MockObject */
	private IServerContainer $container;

	private FileReadRestrictionInterface&MockObject $restrictions;

	/**
	 * The party indicator guard the handler resolves before it publishes.
	 * Permissive by default; one test makes it refuse.
	 *
	 * @var PublicationRefusalInterface&MockObject
	 */
	private PublicationRefusalInterface $partyIndicators;

	protected function setUp(): void {
		parent::setUp();

		$this->objectEntityMapper = $this->createMock(MagicMapper::class);
		$this->fileMapper = $this->createMock(FileMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->fileService = $this->createMock(FileService::class);

		// The handler resolves the guard at the act rather than taking it in
		// its constructor: a constructor dependency on the party model would
		// close the cycle FileService is already set through a setter to avoid.
		$this->partyIndicators = $this->createMock(PublicationRefusalInterface::class);
		$this->container = $this->createMock(IServerContainer::class);
		$this->restrictions = $this->createMock(FileReadRestrictionInterface::class);
		$this->restrictions->method('readableNodes')->willReturnArgument(0);
		$services = [
			FileReadRestrictionInterface::class => $this->restrictions,
			PublicationRefusalInterface::class   => $this->partyIndicators,
		];
		$this->container->method('get')->willReturnCallback(
			static fn (string $id): object => ($services[$id] ?? throw new \RuntimeException('Unexpected service ' . $id))
		);

		$this->handler = new FilePublishingHandler(
			new FilePublishingBasics($this->objectEntityMapper, $this->fileMapper, $this->logger, $this->container),
			$this->passThroughDigests()
		);

		// Most tests need the file service
		$this->handler->setFileService($this->fileService);
	}

	/**
	 * Helper to create an ObjectEntity with an ID.
	 */
	private function createObjectEntity(int $id, string $uuid = 'test-uuid'): ObjectEntity {
		$object = new ObjectEntity();
		$reflection = new \ReflectionProperty($object, 'id');
		$reflection->setAccessible(true);
		$reflection->setValue($object, $id);
		$object->setUuid($uuid);
		return $object;
	}

	// =========================================================================
	// setFileService tests
	// =========================================================================

	#[Test]
	public function testSetFileServiceStoresReference(): void {
		$handler = new FilePublishingHandler(
			new FilePublishingBasics($this->objectEntityMapper, $this->fileMapper, $this->logger, $this->container),
			$this->passThroughDigests()
		);

		// Should not throw
		$handler->setFileService($this->fileService);

		$this->assertSame($this->fileService, (new \ReflectionProperty($handler, 'fileService'))->getValue($handler));
	}

	// =========================================================================
	// publishFile tests — file ID path
	// =========================================================================

	#[Test]
	public function testPublishFileByIdSuccess(): void {
		$object = $this->createObjectEntity(1);

		$mockFile = $this->createMock(File::class);
		$mockFile->method('getId')->willReturn(42);
		$mockFile->method('getName')->willReturn('document.pdf');
		$mockFile->method('getPath')->willReturn('/openregister/files/document.pdf');

		$this->fileService->method('getFile')
			->with($object, 42)
			->willReturn($mockFile);

		$this->fileService->method('checkOwnership');

		$mockUser = $this->createMock(IUser::class);
		$mockUser->method('getUID')->willReturn('openregister');
		$this->fileService->method('getUser')
			->willReturn($mockUser);

		$this->fileMapper->expects($this->once())
			->method('publishFile')
			->with(new \OCA\OpenRegister\Files\Db\PublicShareRequest(fileId: 42, sharedBy: 'openregister', shareOwner: 'openregister'))
			->willReturn([
				'id' => 1,
				'token' => 'abc123',
				'accessUrl' => 'https://example.com/s/abc123',
			]);

		$result = $this->handler->publishFile($object, 42);

		$this->assertInstanceOf(File::class, $result);
		$this->assertEquals('document.pdf', $result->getName());
	}

	/**
	 * REQ-FPW-102: a file whose publication window has an end is shared with
	 * that end as the public link's expiration.
	 *
	 * @spec openspec/specs/file-publication-window/spec.md#scenario-the-share-carries-the-end-of-the-window
	 */
	#[Test]
	public function testTheShareCarriesTheEndOfTheWindow(): void {
		$object = $this->createObjectEntity(1);

		$mockFile = $this->createMock(File::class);
		$mockFile->method('getId')->willReturn(42);
		$mockFile->method('getName')->willReturn('besluit.pdf');
		$mockFile->method('getPath')->willReturn('/openregister/files/besluit.pdf');
		$this->fileService->method('getFile')->willReturn($mockFile);

		$mockUser = $this->createMock(IUser::class);
		$mockUser->method('getUID')->willReturn('openregister');
		$this->fileService->method('getUser')->willReturn($mockUser);

		$end    = new \DateTimeImmutable('2027-03-01T00:00:00+00:00');
		$window = new \OCA\OpenRegister\Files\Db\File();
		$window->setDepublished(\DateTime::createFromImmutable($end));
		$this->fileMapper->method('findByFileId')->with(42)->willReturn($window);

		$this->fileMapper->expects($this->once())
			->method('publishFile')
			->with($this->callback(
				static fn (\OCA\OpenRegister\Files\Db\PublicShareRequest $request): bool => $request->fileId === 42
					&& $request->depublished?->format(DATE_ATOM) === $end->format(DATE_ATOM)
			))
			->willReturn(['id' => 1, 'token' => 'abc123', 'accessUrl' => 'https://example.com/s/abc123']);

		$this->handler->publishFile($object, 42);
	}

	/**
	 * A mapper double that keeps the window it is given, so a later read sees it.
	 *
	 * @return \OCA\OpenRegister\Files\Db\File The row the double writes to.
	 */
	private function windowKeepingMapper(?\OCA\OpenRegister\Files\Db\File $row = null): \OCA\OpenRegister\Files\Db\File {
		$row = ($row ?? new \OCA\OpenRegister\Files\Db\File());
		$this->fileMapper->method('findByFileId')->willReturnCallback(static fn (): \OCA\OpenRegister\Files\Db\File => $row);
		$this->fileMapper->method('setPublicationWindowForFile')->willReturnCallback(
			static function (int $fileId, \OCA\OpenRegister\Files\Db\PublicationWindow $window) use ($row): \OCA\OpenRegister\Files\Db\File {
				$row->setPublished($window->published);
				$row->setDepublished($window->depublished);
				return $row;
			}
		);
		return $row;
	}

	/**
	 * A file node with id 42 the file service finds, and the OpenRegister user.
	 */
	private function givenFile42(): void {
		$mockFile = $this->createMock(File::class);
		$mockFile->method('getId')->willReturn(42);
		$mockFile->method('getName')->willReturn('besluit.pdf');
		$mockFile->method('getPath')->willReturn('/openregister/files/besluit.pdf');
		$this->fileService->method('getFile')->willReturn($mockFile);

		$mockUser = $this->createMock(IUser::class);
		$mockUser->method('getUID')->willReturn('openregister');
		$this->fileService->method('getUser')->willReturn($mockUser);
	}

	/**
	 * REQ-FPW-104: publishing records when the file became public and the end
	 * it was given, and the share expires at that end.
	 *
	 * @spec openspec/specs/file-publication-window/spec.md#requirement-publishing-records-the-window-req-fpw-104
	 */
	#[Test]
	public function testPublishingRecordsTheWindowAndTheShareExpiresAtItsEnd(): void {
		$this->givenFile42();
		$row = $this->windowKeepingMapper();
		$end = new \DateTime('+30 days');

		$this->fileMapper->expects($this->once())
			->method('publishFile')
			->with($this->callback(
				static fn (\OCA\OpenRegister\Files\Db\PublicShareRequest $request): bool => $request->depublished?->format(DATE_ATOM) === $end->format(DATE_ATOM)
			))
			->willReturn(['id' => 1, 'token' => 'abc123', 'accessUrl' => 'https://example.com/s/abc123']);

		$before = new \DateTime();
		$this->handler->publishFile($this->createObjectEntity(1), 42, $end);

		$this->assertNotNull($row->getPublished());
		$this->assertGreaterThanOrEqual($before->getTimestamp(), $row->getPublished()->getTimestamp());
		$this->assertSame($end->format(DATE_ATOM), $row->getDepublished()?->format(DATE_ATOM));
		$this->assertTrue($row->isPublishedAt());
	}

	/**
	 * REQ-FPW-104: a depublication date with an offset is recorded as the same instant in UTC.
	 */
	#[Test]
	public function testADepublicationDateWithAnOffsetIsRecordedAsTheSameInstant(): void {
		$this->givenFile42();
		$row = $this->windowKeepingMapper();
		$this->fileMapper->method('publishFile')->willReturn(['id' => 1, 'token' => 'abc123', 'accessUrl' => 'https://example.com/s/abc123']);
		$end = new \DateTime('2099-03-01T00:00:00+01:00');

		$this->handler->publishFile($this->createObjectEntity(1), 42, $end);

		$this->assertSame('2099-02-28 23:00:00', $row->getDepublished()?->format('Y-m-d H:i:s'));
		$this->assertSame('+00:00', $row->getDepublished()?->format('P'));
		$this->assertSame('+01:00', $end->format('P'), 'the caller\'s date is not changed');
	}

	/**
	 * REQ-FPW-104: publishing without an end records a window with no end and an open share.
	 */
	#[Test]
	public function testPublishingWithoutAnEndLeavesTheShareOpen(): void {
		$this->givenFile42();
		$row = $this->windowKeepingMapper();

		$this->fileMapper->expects($this->once())
			->method('publishFile')
			->with($this->callback(static fn (\OCA\OpenRegister\Files\Db\PublicShareRequest $request): bool => $request->depublished === null))
			->willReturn(['id' => 1, 'token' => 'abc123', 'accessUrl' => 'https://example.com/s/abc123']);

		$this->handler->publishFile($this->createObjectEntity(1), 42);

		$this->assertNotNull($row->getPublished());
		$this->assertNull($row->getDepublished());
	}

	/**
	 * REQ-FPW-104: a depublication date that is not in the future is refused, and nothing is shared.
	 */
	#[Test]
	public function testAPastDepublicationDateIsRefusedAndNothingIsShared(): void {
		$this->givenFile42();
		$this->fileMapper->expects($this->never())->method('setPublicationWindowForFile');
		$this->fileMapper->expects($this->never())->method('publishFile');

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('A depublication date must lie in the future');

		$this->handler->publishFile($this->createObjectEntity(1), 42, new \DateTime('-1 day'));
	}

	/**
	 * REQ-FPW-104: unpublishing ends a recorded window now and keeps when it started.
	 */
	#[Test]
	public function testUnpublishingEndsTheRecordedWindow(): void {
		$this->givenFile42();
		$started = new \DateTime('-10 days');
		$existing = new \OCA\OpenRegister\Files\Db\File();
		$existing->setPublished($started);
		$row = $this->windowKeepingMapper($existing);
		$this->fileMapper->method('depublishFile')->willReturn(['deleted_shares' => 1, 'file_id' => 42]);

		$this->handler->unpublishFile($this->createObjectEntity(1), 42);

		$this->assertSame($started->format(DATE_ATOM), $row->getPublished()?->format(DATE_ATOM));
		$this->assertNotNull($row->getDepublished());
		$this->assertFalse($row->isPublishedAt());
	}

	/**
	 * REQ-FPW-104: unpublishing a file that never recorded a publication writes no window.
	 */
	#[Test]
	public function testUnpublishingANeverPublishedFileWritesNoWindow(): void {
		$this->givenFile42();
		$this->fileMapper->method('findByFileId')->willReturn(null);
		$this->fileMapper->method('depublishFile')->willReturn(['deleted_shares' => 0, 'file_id' => 42]);
		$this->fileMapper->expects($this->never())->method('setPublicationWindowForFile');

		$this->handler->unpublishFile($this->createObjectEntity(1), 42);
	}

	/**
	 * An indicator on a party of the object refuses the publication, and the
	 * share is never created. THE POINT: the guard runs before anything is
	 * written, so a refusal cannot leave a half-published file behind.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
	 */
	#[Test]
	public function testPublishFileIsRefusedByAPartyIndicator(): void {
		$object = $this->createObjectEntity(1, 'case-1');

		$this->partyIndicators->expects($this->once())
			->method('assertPublicationAllowed')
			->with('case-1')
			->willThrowException(
				new Exception('Publication is refused by the indicator "Geheimhouding" on party "party-a"', 403)
			);

		$this->fileService->expects($this->never())->method('getFile');
		$this->fileMapper->expects($this->never())->method('publishFile');

		$this->expectException(Exception::class);
		$this->expectExceptionCode(403);
		$this->expectExceptionMessage('Geheimhouding');

		$this->handler->publishFile($object, 42);
	}

	#[Test]
	public function testARestrictedFileIsNeverPublished(): void {
		$object = $this->createObjectEntity(1);
		$mockFile = $this->createMock(File::class);
		$mockFile->method('getId')->willReturn(42);
		$this->fileService->method('getFile')->willReturn($mockFile);
		$this->restrictions->method('isRestricted')->with(42)->willReturn(true);
		$this->fileMapper->expects($this->never())->method('publishFile');

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('A restricted file cannot be published');
		$this->handler->publishFile($object, 42);
	}

	#[Test]
	public function testPublishFileByIdThrowsWhenFileNotFound(): void {
		$object = $this->createObjectEntity(1);

		$this->fileService->method('getFile')
			->with($object, 99)
			->willReturn(null);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('File with ID 99 does not exist');

		$this->handler->publishFile($object, 99);
	}

	// =========================================================================
	// publishFile tests — string path
	// =========================================================================

	#[Test]
	public function testPublishFileByPathSuccess(): void {
		$object = $this->createObjectEntity(1);

		$mockFile = $this->createMock(File::class);
		$mockFile->method('getId')->willReturn(50);
		$mockFile->method('getName')->willReturn('report.pdf');
		$mockFile->method('getPath')->willReturn('/openregister/files/report.pdf');

		$this->fileService->method('extractFileNameFromPath')
			->with('report.pdf')
			->willReturn(['cleanPath' => 'report.pdf', 'fileName' => 'report.pdf']);

		$mockFolder = $this->createMock(Folder::class);
		$mockFolder->method('getPath')->willReturn('/openregister/files');
		$mockFolder->method('getDirectoryListing')->willReturn([$mockFile]);
		$mockFolder->method('get')
			->with('report.pdf')
			->willReturn($mockFile);

		$this->fileService->method('getObjectFolder')
			->with($object)
			->willReturn($mockFolder);

		$this->fileService->method('checkOwnership');

		$mockUser = $this->createMock(IUser::class);
		$mockUser->method('getUID')->willReturn('openregister');
		$this->fileService->method('getUser')->willReturn($mockUser);

		$this->fileMapper->expects($this->once())
			->method('publishFile')
			->willReturn([
				'id' => 2,
				'token' => 'def456',
				'accessUrl' => 'https://example.com/s/def456',
			]);

		$result = $this->handler->publishFile($object, 'report.pdf');

		$this->assertInstanceOf(File::class, $result);
	}

	#[Test]
	public function testPublishFileByPathThrowsWhenObjectFolderNull(): void {
		$object = $this->createObjectEntity(1);

		$this->fileService->method('extractFileNameFromPath')
			->willReturn(['cleanPath' => 'file.pdf', 'fileName' => 'file.pdf']);

		$this->fileService->method('getObjectFolder')
			->willReturn(null);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Object folder not found');

		$this->handler->publishFile($object, 'file.pdf');
	}

	#[Test]
	public function testPublishFileByPathThrowsWhenFileNotInFolder(): void {
		$object = $this->createObjectEntity(1);

		$this->fileService->method('extractFileNameFromPath')
			->willReturn(['cleanPath' => 'missing.pdf', 'fileName' => 'missing.pdf']);

		$mockFolder = $this->createMock(Folder::class);
		$mockFolder->method('getPath')->willReturn('/openregister/files');
		$mockFolder->method('getDirectoryListing')->willReturn([]);
		$mockFolder->method('get')
			->willThrowException(new NotFoundException('Not found'));

		$this->fileService->method('getObjectFolder')
			->willReturn($mockFolder);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('File not found');

		$this->handler->publishFile($object, 'missing.pdf');
	}

	#[Test]
	public function testPublishFileThrowsWhenNodeIsNotFile(): void {
		$object = $this->createObjectEntity(1);

		// A folder node instead of file
		$folderNode = $this->createMock(Folder::class);
		$folderNode->method('getName')->willReturn('subfolder');

		$this->fileService->method('extractFileNameFromPath')
			->willReturn(['cleanPath' => 'subfolder', 'fileName' => 'subfolder']);

		$mockFolder = $this->createMock(Folder::class);
		$mockFolder->method('getPath')->willReturn('/openregister/files');
		$mockFolder->method('getDirectoryListing')->willReturn([]);
		$mockFolder->method('get')
			->with('subfolder')
			->willReturn($folderNode);

		$this->fileService->method('getObjectFolder')
			->willReturn($mockFolder);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('File not found');

		$this->handler->publishFile($object, 'subfolder');
	}

	// =========================================================================
	// publishFile tests — string object ID resolution
	// =========================================================================

	#[Test]
	public function testPublishFileResolvesStringObjectId(): void {
		$object = $this->createObjectEntity(1);

		$this->objectEntityMapper->expects($this->once())
			->method('find')
			->with('object-uuid-123')
			->willReturn($object);

		$mockFile = $this->createMock(File::class);
		$mockFile->method('getId')->willReturn(42);
		$mockFile->method('getName')->willReturn('doc.pdf');
		$mockFile->method('getPath')->willReturn('/files/doc.pdf');

		$this->fileService->method('getFile')
			->willReturn($mockFile);
		$this->fileService->method('checkOwnership');

		$mockUser = $this->createMock(IUser::class);
		$mockUser->method('getUID')->willReturn('openregister');
		$this->fileService->method('getUser')->willReturn($mockUser);

		$this->fileMapper->method('publishFile')
			->willReturn([
				'id' => 3,
				'token' => 'ghi789',
				'accessUrl' => 'https://example.com/s/ghi789',
			]);

		$result = $this->handler->publishFile('object-uuid-123', 42);

		$this->assertInstanceOf(File::class, $result);
	}

	// =========================================================================
	// publishFile tests — share creation failure
	// =========================================================================

	#[Test]
	public function testPublishFileThrowsWhenShareCreationFails(): void {
		$object = $this->createObjectEntity(1);

		$mockFile = $this->createMock(File::class);
		$mockFile->method('getId')->willReturn(42);
		$mockFile->method('getName')->willReturn('doc.pdf');
		$mockFile->method('getPath')->willReturn('/files/doc.pdf');

		$this->fileService->method('getFile')
			->willReturn($mockFile);
		$this->fileService->method('checkOwnership');

		$mockUser = $this->createMock(IUser::class);
		$mockUser->method('getUID')->willReturn('openregister');
		$this->fileService->method('getUser')->willReturn($mockUser);

		$this->fileMapper->method('publishFile')
			->willThrowException(new Exception('Database error'));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Failed to create share link');

		$this->handler->publishFile($object, 42);
	}

	// =========================================================================
	// unpublishFile tests
	// =========================================================================

	#[Test]
	public function testUnpublishFileByIdSuccess(): void {
		$object = $this->createObjectEntity(1);

		$this->objectEntityMapper->expects($this->once())
			->method('find')
			->with('some-uuid')
			->willReturn($object);

		$mockFile = $this->createMock(File::class);
		$mockFile->method('getId')->willReturn(42);
		$mockFile->method('getName')->willReturn('doc.pdf');
		$mockFile->method('getPath')->willReturn('/files/doc.pdf');

		$this->fileService->method('getFile')
			->willReturn($mockFile);
		$this->fileService->method('checkOwnership');

		$this->fileMapper->expects($this->once())
			->method('depublishFile')
			->with(42)
			->willReturn(['deleted_shares' => 1, 'file_id' => 42]);

		$result = $this->handler->unpublishFile('some-uuid', 42);

		$this->assertInstanceOf(File::class, $result);
	}

	// =========================================================================
	// createObjectFilesZip tests
	// =========================================================================

	#[Test]
	public function testCreateObjectFilesZipResolvesStringObjectId(): void {
		$object = $this->createObjectEntity(1, 'zip-uuid');

		$this->objectEntityMapper->expects($this->once())
			->method('find')
			->with('zip-uuid')
			->willReturn($object);

		// Mock getObjectFolder returning null (no folder)
		$this->fileService->method('getObjectFolder')
			->willReturn(null);

		$this->expectException(Exception::class);

		$this->handler->createObjectFilesZip('zip-uuid');
	}
}
