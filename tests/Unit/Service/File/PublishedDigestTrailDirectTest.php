<?php

/**
 * Direct tests for PublishedDigestTrail's publication row and its file metadata stamp and removal.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\FileDigest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\PublishedDigestService;
use OCA\OpenRegister\Service\File\PublishedDigestTrail;
use OCP\FilesMetadata\Exceptions\FilesMetadataNotFoundException;
use OCP\FilesMetadata\IFilesMetadataManager;
use OCP\FilesMetadata\Model\IFilesMetadata;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\File\PublishedDigestTrail
 */
final class PublishedDigestTrailDirectTest extends TestCase {

	/**
	 * The audit trail mapper.
	 *
	 * @var AuditTrailMapperInterface&MockObject
	 */
	private AuditTrailMapperInterface&MockObject $auditTrails;

	/**
	 * The file metadata manager.
	 *
	 * @var IFilesMetadataManager&MockObject
	 */
	private IFilesMetadataManager&MockObject $metadataManager;

	/**
	 * Fresh doubles per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->auditTrails     = $this->createMock(AuditTrailMapperInterface::class);
		$this->metadataManager = $this->createMock(IFilesMetadataManager::class);
	}

	/**
	 * The publication row is the mapper's entry for a publish of the object onto itself, with the file's
	 * id, object, digest and size added to what the entry already changed.
	 *
	 * @return void
	 */
	public function testPublicationRowAddsTheDigestFields(): void {
		$object = new ObjectEntity();
		$built  = new AuditTrail();
		$built->setChanged(['title' => ['old' => 'a', 'new' => 'a'], 'size' => 'overwritten']);
		$this->auditTrails->expects($this->once())->method('buildEntry')->with(
			$this->callback(
				static fn (AuditedChange $change): bool => $change->old === $object
					&& $change->new === $object
					&& $change->action === PublishedDigestService::ACTION
			)
		)->willReturn($built);

		$record = new FileDigest();
		$record->setFileId(12);
		$record->setObjectUuid('obj-1');
		$record->setSha256('abc');
		$record->setSize(2048);

		$row = $this->trail()->publicationRow($object, $record);

		$this->assertSame($built, $row);
		$this->assertSame(
			['title' => ['old' => 'a', 'new' => 'a'], 'size' => 2048, 'fileId' => 12, 'objectUuid' => 'obj-1', 'sha256' => 'abc'],
			$row->getChanged()
		);
	}

	/**
	 * An entry that changed nothing yet gets the digest fields alone.
	 *
	 * @return void
	 */
	public function testPublicationRowOnAnEmptyEntry(): void {
		$this->auditTrails->method('buildEntry')->willReturn(new AuditTrail());
		$record = new FileDigest();
		$record->setFileId(3);

		$this->assertSame(
			['fileId' => 3, 'objectUuid' => null, 'sha256' => null, 'size' => null],
			$this->trail()->publicationRow(new ObjectEntity(), $record)->getChanged()
		);
	}

	/**
	 * Stamping creates the file's metadata if needed, sets the digest under the published key, and saves.
	 *
	 * @return void
	 */
	public function testStampMetadata(): void {
		$metadata = $this->createMock(IFilesMetadata::class);
		$metadata->expects($this->once())->method('setString')->with(PublishedDigestService::METADATA_KEY, 'abc');
		$this->metadataManager->expects($this->once())->method('getMetadata')->with(12, true)->willReturn($metadata);
		$this->metadataManager->expects($this->once())->method('saveMetadata')->with($metadata);

		$this->trail()->stampMetadata(12, 'abc');
	}

	/**
	 * Removing unsets the published key and saves when the file carries it.
	 *
	 * @return void
	 */
	public function testRemoveMetadataUnsetsTheKey(): void {
		$metadata = $this->createMock(IFilesMetadata::class);
		$metadata->method('hasKey')->with(PublishedDigestService::METADATA_KEY)->willReturn(true);
		$metadata->expects($this->once())->method('unset')->with(PublishedDigestService::METADATA_KEY);
		$this->metadataManager->expects($this->once())->method('getMetadata')->with(12)->willReturn($metadata);
		$this->metadataManager->expects($this->once())->method('saveMetadata')->with($metadata);

		$this->trail()->removeMetadata(12);
	}

	/**
	 * A file without metadata, or without the published key, is left alone.
	 *
	 * @return void
	 */
	public function testRemoveMetadataLeavesOtherFilesAlone(): void {
		$metadata = $this->createMock(IFilesMetadata::class);
		$metadata->method('hasKey')->willReturn(false);
		$metadata->expects($this->never())->method('unset');
		$this->metadataManager->method('getMetadata')->willReturnOnConsecutiveCalls(
			$this->throwException(new FilesMetadataNotFoundException()),
			$metadata
		);
		$this->metadataManager->expects($this->never())->method('saveMetadata');

		$this->trail()->removeMetadata(12);
		$this->trail()->removeMetadata(13);
	}

	/**
	 * The trail under test.
	 *
	 * @return PublishedDigestTrail
	 */
	private function trail(): PublishedDigestTrail {
		return new PublishedDigestTrail($this->auditTrails, $this->metadataManager);
	}
}
