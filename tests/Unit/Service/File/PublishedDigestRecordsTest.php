<?php

/**
 * Unit tests for PublishedDigestRecords: the open digest records and what each one names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\FileDigest;
use OCA\OpenRegister\Db\FileDigestMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\PublishedDigestRecords;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The records read their pages from the mapper, their file by id, and their object as the system.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
 */
#[CoversClass(PublishedDigestRecords::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\FileDigest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class PublishedDigestRecordsTest extends TestCase {

	/**
	 * A page is the mapper's page after the given id.
	 *
	 * @return void
	 */
	public function testAPageIsTheMappersPageAfterTheGivenId(): void {
		$record  = $this->record(fileId: 10, objectUuid: 'u-1');
		$digests = $this->createMock(FileDigestMapper::class);
		$digests->expects($this->once())->method('findOpenAfter')->with(7, 200)->willReturn([$record]);

		$records = new PublishedDigestRecords($digests, $this->createMock(IRootFolder::class), $this->createMock(MagicObjectFinderInterface::class));

		$this->assertSame([$record], $records->openAfter(afterId: 7, limit: 200));
	}//end testAPageIsTheMappersPageAfterTheGivenId()

	/**
	 * A record's file is the node with its file id, and null when there is none.
	 *
	 * @return void
	 */
	public function testARecordsFileIsFoundByItsFileId(): void {
		$file = $this->createMock(File::class);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getFirstNodeById')->willReturnCallback(static fn (int $id) => ($id === 10 ? $file : null));

		$records = new PublishedDigestRecords($this->createMock(FileDigestMapper::class), $root, $this->createMock(MagicObjectFinderInterface::class));

		$this->assertSame($file, $records->fileOf(record: $this->record(fileId: 10, objectUuid: 'u-1')));
		$this->assertNull($records->fileOf(record: $this->record(fileId: 11, objectUuid: 'u-1')));
	}//end testARecordsFileIsFoundByItsFileId()

	/**
	 * A record's owner is found by its object uuid, as the system and including deleted objects.
	 *
	 * @return void
	 */
	public function testARecordsOwnerIsFoundAsTheSystemIncludingDeletedObjects(): void {
		$object  = new ObjectEntity();
		$objects = $this->createMock(MagicObjectFinderInterface::class);
		$objects->expects($this->once())->method('findAcross')->willReturnCallback(
			function (MagicIdentifierFind $find, bool $_rbac, bool $_multitenancy) use ($object): array {
				$this->assertSame('u-1', $find->identifier);
				$this->assertTrue($find->includeDeleted);
				$this->assertFalse($_rbac);
				$this->assertFalse($_multitenancy);
				return ['object' => $object];
			}
		);

		$records = new PublishedDigestRecords($this->createMock(FileDigestMapper::class), $this->createMock(IRootFolder::class), $objects);

		$this->assertSame($object, $records->ownerOf(record: $this->record(fileId: 10, objectUuid: 'u-1')));
	}//end testARecordsOwnerIsFoundAsTheSystemIncludingDeletedObjects()

	/**
	 * A digest record.
	 *
	 * @param int    $fileId     The file id.
	 * @param string $objectUuid The owning object's uuid.
	 *
	 * @return FileDigest The record.
	 */
	private function record(int $fileId, string $objectUuid): FileDigest {
		$record = new FileDigest();
		$record->setFileId($fileId);
		$record->setObjectUuid($objectUuid);
		return $record;
	}//end record()
}//end class
