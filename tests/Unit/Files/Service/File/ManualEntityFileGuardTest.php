<?php

/**
 * Unit tests for ManualEntityFileGuard: the actor must be able to write the file.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- fixtures named by their type.

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\File\ChunkTextMatcher;
use OCA\OpenRegister\Files\Service\File\ManualEntityCatalogue;
use OCA\OpenRegister\Files\Service\File\ManualEntityContext;
use OCA\OpenRegister\Files\Service\File\ManualEntityRecording;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Files\Service\File\ManualEntityFileGuard;
use OCP\Files\File as NcFile;
use OCP\Files\Folder;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Files\Service\File\ManualEntityFileGuard
 */
final class ManualEntityFileGuardTest extends TestCase {
	private IRootFolder&MockObject $rootFolder;
	private LoggerInterface&MockObject $logger;
	private ManualEntityFileGuard $guard;

	protected function setUp(): void {
		parent::setUp();
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
		$this->guard      = new ManualEntityFileGuard(
			recording: new ManualEntityRecording(
				auditTrailMapper: $this->createMock(AuditTrailMapperInterface::class),
				rootFolder: $this->rootFolder,
				db: $this->createMock(IDBConnection::class)
			),
			context: new ManualEntityContext(logger: $this->logger)
		);
	}//end setUp()

	private function request(): ManualEntityRequest {
		$actor = $this->createMock(IUser::class);
		$actor->method('getUID')->willReturn('op1');

		return new ManualEntityRequest(fileId: 42, value: 'Jan Jansen', type: 'person', actor: $actor);
	}//end request()

	private function nodes(array $nodes): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->with(42)->willReturn($nodes);
		$this->rootFolder->method('getUserFolder')->with('op1')->willReturn($folder);
	}//end nodes()

	private function file(bool $updateable): NcFile {
		$file = $this->createMock(NcFile::class);
		$file->method('isUpdateable')->willReturn($updateable);

		return $file;
	}//end file()

	private function refusal(): ManualEntityException {
		try {
			$this->guard->assertWritable(request: $this->request());
		} catch (ManualEntityException $e) {
			return $e;
		}

		self::fail('no ManualEntityException');
	}//end refusal()

	public function testAnUpdateableFileInTheActorsTreePassesWithoutALogLine(): void {
		$this->nodes([$this->file(updateable: true)]);
		$this->logger->expects(self::never())->method(self::anything());

		$this->guard->assertWritable(request: $this->request());
		$this->addToAssertionCount(1);
	}//end testAnUpdateableFileInTheActorsTreePassesWithoutALogLine()

	public function testAFileTheActorCannotSeeAndNoObjectOwnsIsNotExtracted(): void {
		$this->nodes([]);
		$this->logger->expects(self::once())->method('info')->with('[ManualEntityService] File not visible to actor');

		$e = $this->refusal();

		self::assertSame(ManualEntityException::REASON_FILE_NOT_EXTRACTED, $e->getReason());
		self::assertSame('File 42 is not accessible to the acting user.', $e->getMessage());
	}//end testAFileTheActorCannotSeeAndNoObjectOwnsIsNotExtracted()

	public function testAReadOnlyFileIsForbidden(): void {
		$this->nodes([$this->file(updateable: false)]);
		$this->logger->expects(self::once())->method('info')->with(
			'[ManualEntityService] Write-access denied on target file',
			self::callback(static fn (array $context): bool => $context['isFile'] === true && $context['isUpdateable'] === false)
		);

		self::assertSame(ManualEntityException::REASON_FORBIDDEN, $this->refusal()->getReason());
	}//end testAReadOnlyFileIsForbidden()

	public function testAFolderIsForbidden(): void {
		$this->nodes([$this->createMock(Folder::class)]);

		self::assertSame(ManualEntityException::REASON_FORBIDDEN, $this->refusal()->getReason());
	}//end testAFolderIsForbidden()

	public function testAFailedLookupIsAnInternalErrorThatKeepsTheCause(): void {
		$cause = new RuntimeException('storage offline');
		$this->rootFolder->method('getUserFolder')->willThrowException($cause);
		$this->logger->expects(self::once())->method('warning')->with(
			'[ManualEntityService] File lookup raised exception',
			self::callback(static fn (array $context): bool => $context['error'] === 'storage offline' && $context['actor'] === 'op1')
		);

		$e = $this->refusal();

		self::assertSame(ManualEntityException::REASON_INTERNAL_ERROR, $e->getReason());
		self::assertSame($cause, $e->getPrevious());
	}//end testAFailedLookupIsAnInternalErrorThatKeepsTheCause()

	public function testActorFieldsNameTheFileAndTheActorOnly(): void {
		self::assertSame(['fileId' => 42, 'actor' => 'op1'], $this->guard->actorFields(request: $this->request()));
	}//end testActorFieldsNameTheFileAndTheActorOnly()
}//end class
