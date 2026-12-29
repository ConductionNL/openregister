<?php

/**
 * The PublicShareWriter's own contract: shares, publication windows and the sealed publish, through the file mapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use Exception;
use OCA\OpenRegister\Db\FileDigest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Db\File as FileRecord;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Files\Db\PublicationWindow;
use OCA\OpenRegister\Files\Db\PublicShareRequest;
use OCA\OpenRegister\Service\File\PublicShareWriter;
use OCA\OpenRegister\Service\File\PublishedDigestService;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCP\Files\File;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Closure;

#[CoversClass(PublicShareWriter::class)]
#[UsesClass(PublicShareRequest::class)]
#[UsesClass(PublicationWindow::class)]
#[UsesClass(FileRecord::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class PublicShareWriterTest extends TestCase {
	private FileMapperInterface&MockObject $mapper;
	private LoggerInterface&MockObject $logger;
	private FileHandlerSupportInterface&MockObject $fileService;
	private PublicShareWriter $writer;

	/**
	 * Log lines as [level, message].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $logged = [];

	protected function setUp(): void {
		parent::setUp();
		$this->mapper      = $this->createMock(FileMapperInterface::class);
		$this->logger      = $this->createMock(LoggerInterface::class);
		$this->fileService = $this->createMock(FileHandlerSupportInterface::class);
		foreach (['debug', 'error'] as $level) {
			$this->logger->method($level)->willReturnCallback(function (string $message) use ($level): void {
				$this->logged[] = [$level, $message];
			});
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('ruben');
		$this->fileService->method('getUser')->willReturn($user);
		$this->writer = new PublicShareWriter(fileMapper: $this->mapper, logger: $this->logger);
	}//end setUp()

	private function file(int $id=9, string $name='a.pdf'): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getName')->willReturn($name);

		return $file;
	}//end file()

	private function digestRecord(?DateTime $published, ?DateTime $depublished): FileRecord {
		$record = new FileRecord();
		$record->setPublished($published);
		$record->setDepublished($depublished);

		return $record;
	}//end digestRecord()

	public function testTheShareIsRequestedForTheCurrentUserWithTheFilesDepublicationDate(): void {
		$depublished = new DateTime('2027-01-01T00:00:00+00:00');
		$this->mapper->method('findByFileId')->with(9)->willReturn($this->digestRecord(null, $depublished));
		$this->mapper->expects($this->once())->method('publishFile')->willReturnCallback(
			function (PublicShareRequest $request) use ($depublished): array {
				$this->assertSame(9, $request->fileId);
				$this->assertSame('ruben', $request->sharedBy);
				$this->assertSame('ruben', $request->shareOwner);
				$this->assertEquals($depublished, $request->depublished);

				return ['id' => 1, 'token' => 't', 'accessUrl' => 'u'];
			}
		);

		$this->writer->createPublicShare(fileNode: $this->file(), fileService: $this->fileService);

		$this->assertSame('debug', $this->logged[0][0]);
		$this->assertStringContainsString('Token: t', $this->logged[0][1]);
	}//end testTheShareIsRequestedForTheCurrentUserWithTheFilesDepublicationDate()

	public function testAFailedShareIsLoggedAndRethrownWithItsReason(): void {
		$this->mapper->method('findByFileId')->willReturn(null);
		$this->mapper->method('publishFile')->willThrowException(new Exception('db down'));

		try {
			$this->writer->createPublicShare(fileNode: $this->file(), fileService: $this->fileService);
			$this->fail('A failed share must be rethrown.');
		} catch (Exception $e) {
			$this->assertSame('Failed to create share link: db down', $e->getMessage());
		}

		$this->assertSame('error', $this->logged[0][0]);
		$this->assertStringContainsString('Failed to create share via FileMapper: db down', $this->logged[0][1]);
	}//end testAFailedShareIsLoggedAndRethrownWithItsReason()

	public function testRemovingSharesLogsTheCountAndSaysWhenThereWasNothingToRemove(): void {
		$this->mapper->method('depublishFile')->with(9)->willReturn(['deleted_shares' => 0, 'file_id' => 9]);

		$this->writer->removePublicShares(file: $this->file());

		$this->assertCount(2, $this->logged);
		$this->assertStringContainsString('Deleted shares: 0', $this->logged[0][1]);
		$this->assertStringContainsString('No public shares were found to delete for file: a.pdf', $this->logged[1][1]);
	}//end testRemovingSharesLogsTheCountAndSaysWhenThereWasNothingToRemove()

	public function testAFailedRemovalIsLoggedAndRethrown(): void {
		$this->mapper->method('depublishFile')->willThrowException(new Exception('locked'));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Failed to remove share links: locked');
		$this->writer->removePublicShares(file: $this->file());
	}//end testAFailedRemovalIsLoggedAndRethrown()

	public function testClosingTheWindowKeepsThePublishedMomentAndEndsItNow(): void {
		$published = new DateTime('2026-11-01T10:00:00+00:00');
		$this->mapper->method('findByFileId')->willReturn($this->digestRecord($published, null));
		$this->mapper->expects($this->once())->method('setPublicationWindowForFile')->willReturnCallback(
			function (int $fileId, PublicationWindow $window) use ($published) {
				$this->assertSame(9, $fileId);
				$this->assertEquals($published, $window->published);
				$this->assertNotNull($window->depublished);
				$this->assertGreaterThan($published->getTimestamp(), $window->depublished->getTimestamp());

				return new FileRecord();
			}
		);

		$this->writer->closeWindow(fileId: 9);
	}//end testClosingTheWindowKeepsThePublishedMomentAndEndsItNow()

	public function testAFileThatWasNeverPublishedHasNoWindowToClose(): void {
		$this->mapper->method('findByFileId')->willReturn($this->digestRecord(null, null));
		$this->mapper->expects($this->never())->method('setPublicationWindowForFile');

		$this->writer->closeWindow(fileId: 9);
	}//end testAFileThatWasNeverPublishedHasNoWindowToClose()

	public function testADepublicationDateMustLieInTheFutureAndIsKeptInUtc(): void {
		$now = new DateTime('2026-11-24T12:00:00+00:00');

		$this->assertNull($this->writer->futureDepublicationInUtc(depublished: null, now: $now));

		$utc = $this->writer->futureDepublicationInUtc(depublished: new DateTime('2026-12-01T12:00:00+02:00'), now: $now);
		$this->assertSame('UTC', $utc->getTimezone()->getName());
		$this->assertSame('2026-12-01T10:00:00+00:00', $utc->format('c'));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('A depublication date must lie in the future');
		$this->writer->futureDepublicationInUtc(depublished: new DateTime('2026-11-24T12:00:00+00:00'), now: $now);
	}//end testADepublicationDateMustLieInTheFutureAndIsKeptInUtc()

	public function testTheWindowIsWrittenBeforeTheShareAndBothRunInsideTheSealedPublish(): void {
		$order = [];
		$window = ['published' => new DateTime('2026-11-24T12:00:00+00:00'), 'depublished' => null];
		$this->mapper->method('findByFileId')->willReturn(null);
		$this->mapper->method('setPublicationWindowForFile')->willReturnCallback(function (int $fileId, PublicationWindow $w) use (&$order) {
			$order[] = 'window';

			return new FileRecord();
		});
		$this->mapper->method('publishFile')->willReturnCallback(function () use (&$order): array {
			$order[] = 'share';

			return ['id' => 1, 'token' => 't', 'accessUrl' => 'u'];
		});
		$digests = $this->createMock(PublishedDigestService::class);
		$digests->expects($this->once())->method('publishSealed')->willReturnCallback(
			function (ObjectEntity $object, File $file, Closure $makePublic) use (&$order): FileDigest {
				$order[] = 'sealed-start';
				$makePublic();
				$order[] = 'sealed-end';

				return new FileDigest();
			}
		);

		$this->writer->publishSealedWithWindow(
			digests: $digests,
			request: ['object' => new ObjectEntity(), 'fileNode' => $this->file(), 'fileService' => $this->fileService, 'window' => $window]
		);

		$this->assertSame(['sealed-start', 'window', 'share', 'sealed-end'], $order);
	}//end testTheWindowIsWrittenBeforeTheShareAndBothRunInsideTheSealedPublish()
}//end class
