<?php

/**
 * OriginalRetentionJobTest
 *
 * The daily job deletes an original past its date through the file delete
 * path with an audit row, and leaves one whose object is under a legal hold
 * or nominated to be kept (REQ-RRS-005). Every case runs through `run()`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use DateTime;
use OCA\OpenRegister\BackgroundJob\OriginalRetentionJob;
use OCA\OpenRegister\BackgroundJob\OriginalRetentionReads;
use OCA\OpenRegister\BackgroundJob\OriginalRetentionWrites;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OriginalCustody;
use OCA\OpenRegister\Db\OriginalCustodyMapper;
use OCA\OpenRegister\Files\Service\File\FileAuditHandlerInterface;
use OCA\OpenRegister\Service\File\DeleteFileHandler;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Originals past their retention, deleted or held.
 */
#[CoversClass(\OCA\OpenRegister\BackgroundJob\OriginalRetentionJob::class)]
#[UsesClass(\OCA\OpenRegister\Db\OriginalCustody::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[CoversClass(\OCA\OpenRegister\BackgroundJob\OriginalRetentionReads::class)]
#[CoversClass(\OCA\OpenRegister\BackgroundJob\OriginalRetentionWrites::class)]
class OriginalRetentionJobTest extends TestCase {

	/**
	 * The files deleted, by id.
	 *
	 * @var list<int>
	 */
	private array $deleted = [];

	/**
	 * The audit rows written: [fileId, action, data].
	 *
	 * @var list<array{int, string, array<string, mixed>}>
	 */
	private array $audits = [];

	/**
	 * The rows updated.
	 *
	 * @var list<OriginalCustody>
	 */
	private array $updated = [];

	/**
	 * The info context of the run.
	 *
	 * @var array<string, mixed>
	 */
	private array $report = [];

	private array $errors = [];

	/**
	 * The object uuids the store was asked for.
	 *
	 * @var list<string>
	 */
	private array $lookups = [];

	/**
	 * A due row: original 6, copy 7, object `obj-uuid`, deletion 2026-12-30.
	 *
	 * @return OriginalCustody
	 */
	private static function dueRow(): OriginalCustody {
		$row = new OriginalCustody();
		$row->setOriginalFileId(6);
		$row->setCopyFileId(7);
		$row->setObjectUuid('obj-uuid');
		$row->setRetention('P90D');
		$row->setPublishedAt(new DateTime('2026-10-01T10:00:00+00:00'));
		$row->setDeleteAfter(new DateTime('2026-12-30T10:00:00+00:00'));
		return $row;
	}//end dueRow()

	/**
	 * Run the job once on 2026-12-31 over $row, the object being $object
	 * (null: it cannot be read) and the original existing when $originalExists.
	 *
	 * @param OriginalCustody   $row            The due row.
	 * @param ObjectEntity|null $object         The object.
	 * @param bool              $originalExists Whether file 6 still exists.
	 *
	 * @return void
	 */
	private function runJob(OriginalCustody $row, ?ObjectEntity $object, bool $originalExists = true, ?\Throwable $deleteFails = null, bool $auditFails = false, bool $lookupFails = false): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-31T03:00:00+00:00'));

		$mapper = $this->createMock(OriginalCustodyMapper::class);
		$mapper->method('findDue')->willReturnCallback(
			static function (\DateTimeInterface $now) use ($row): array {
				return $now->format('Y-m-d') === '2026-12-31' ? [$row] : [];
			}
		);
		$mapper->method('update')->willReturnCallback(function (OriginalCustody $entity): OriginalCustody {
			$this->updated[] = $entity;
			return $entity;
		});

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findSilent')->willReturnCallback(function (string $id) use ($object): ObjectEntity {
			$this->lookups[] = $id;
			if ($object === null) {
				throw new DoesNotExistException('gone');
			}

			$this->assertSame('obj-uuid', $id);
			return $object;
		});

		$original = $this->createMock(File::class);
		$original->method('getId')->willReturn(6);
		$root = $this->createMock(IRootFolder::class);
		if ($lookupFails === true) {
			$root->method('getById')->willThrowException(new \OCP\Files\NotFoundException('storage unavailable'));
		} else {
			$root->method('getById')->with(6)->willReturn($originalExists === true ? [$original] : []);
		}

		/** @var DeleteFileHandler&MockObject $deleter */
		$deleter = $this->createMock(DeleteFileHandler::class);
		$deleter->method('deleteFile')->willReturnCallback(function (File $file, ?ObjectEntity $owner) use ($object, $deleteFails): bool {
			$this->assertSame($object, $owner);
			if ($deleteFails !== null) {
				throw $deleteFails;
			}

			$this->deleted[] = $file->getId();
			return true;
		});

		$audit = $this->createMock(FileAuditHandlerInterface::class);
		$audit->method('logFileAction')->willReturnCallback(function (ObjectEntity $owner, int $fileId, string $action, array $data = []) use ($auditFails) {
			if ($auditFails === true) {
				throw new \RuntimeException('audit table locked');
			}

			$this->audits[] = [$fileId, $action, $data];
			return null;
		});

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(function (string $message, array $context = []): void {
			$this->report = $context;
		});
		$logger->method('error')->willReturnCallback(function (string $message, array $context = []): void {
			$this->errors[] = [$message, $context];
		});

		$job = new OriginalRetentionJob(
			reads: new OriginalRetentionReads(time: $time, custody: $mapper, objects: $objects, rootFolder: $root),
			writes: new OriginalRetentionWrites(deleter: $deleter, audit: $audit, logger: $logger)
		);
		(new ReflectionMethod($job, 'run'))->invoke($job, null);
	}//end runJob()

	/**
	 * An object with the given retention block.
	 *
	 * @param array<string, mixed> $retention The retention.
	 * @param array<string, mixed> $tmlo      The TMLO metadata.
	 *
	 * @return ObjectEntity
	 */
	private static function object(array $retention = [], array $tmlo = []): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-uuid');
		$object->setRetention($retention);
		$object->setTmlo($tmlo);
		return $object;
	}//end object()

	/**
	 * Past its date and nothing holding it: deleted, with an audit row naming
	 * the original, the copy and the rule.
	 *
	 * @return void
	 */
	public function testAnOriginalPastItsDateIsDeletedWithAnAuditRow(): void {
		$row = self::dueRow();
		$this->runJob(row: $row, object: self::object());

		$this->assertSame([6], $this->deleted);
		$this->assertCount(1, $this->audits);
		[$fileId, $action, $data] = $this->audits[0];
		$this->assertSame(6, $fileId);
		$this->assertSame('file.original_retention_deleted', $action);
		$this->assertSame(6, $data['originalFileId']);
		$this->assertSame(7, $data['redactedCopyFileId']);
		$this->assertSame('anonymisation.originalRetention', $data['rule']);
		$this->assertSame('P90D', $data['retention']);
		$this->assertSame(OriginalCustody::STATUS_DELETED, $row->getStatus());
		$this->assertSame('2026-12-31', $row->getOutcomeAt()?->format('Y-m-d'));
		$this->assertSame(1, $this->report['deleted']);
	}//end testAnOriginalPastItsDateIsDeletedWithAnAuditRow()

	/**
	 * Under a legal hold: the original stays, the run reports it as held,
	 * and it stays scheduled for a later run.
	 *
	 * @return void
	 */
	public function testADeletionThatThrowsLeavesTheOriginalScheduled(): void {
		$row = self::dueRow();
		$this->runJob(row: $row, object: self::object(), deleteFails: new \RuntimeException('storage offline'));

		$this->assertSame([], $this->audits);
		$this->assertNotSame(OriginalCustody::STATUS_DELETED, $row->getStatus());
		$this->assertSame([], $this->updated);
		$this->assertSame(0, $this->report['deleted']);
		$this->assertSame([['originalFileId' => 6, 'error' => 'storage offline']], $this->report['failed']);
	}//end testADeletionThatThrowsLeavesTheOriginalScheduled()

	public function testAnAuditRowThatCannotBeWrittenIsLoggedAndTheDeletionStands(): void {
		$row = self::dueRow();
		$this->runJob(row: $row, object: self::object(), auditFails: true);

		$this->assertSame([6], $this->deleted);
		$this->assertSame(OriginalCustody::STATUS_DELETED, $row->getStatus());
		$this->assertSame(1, $this->report['deleted']);
		$this->assertSame(
			[['[OriginalRetentionJob] The original was deleted but its audit row could not be written', ['originalFileId' => 6, 'error' => 'audit table locked']]],
			$this->errors
		);
	}//end testAnAuditRowThatCannotBeWrittenIsLoggedAndTheDeletionStands()

	public function testALegalHoldStopsTheDeletion(): void {
		$row = self::dueRow();
		$this->runJob(row: $row, object: self::object(retention: ['legalHold' => ['active' => true, 'reason' => 'WOB-verzoek']]));

		$this->assertSame([], $this->deleted);
		$this->assertSame([], $this->audits);
		$this->assertSame([['originalFileId' => 6, 'reason' => 'legal-hold']], $this->report['held']);
		$this->assertSame(OriginalCustody::STATUS_SCHEDULED, $row->getStatus());
		$this->assertSame('legal-hold', $row->getOutcomeReason());
	}//end testALegalHoldStopsTheDeletion()

	/**
	 * A released hold does not stop the deletion.
	 *
	 * @return void
	 */
	public function testAReleasedHoldDoesNotStopTheDeletion(): void {
		$this->runJob(row: self::dueRow(), object: self::object(retention: ['legalHold' => ['active' => false]]));

		$this->assertSame([6], $this->deleted);
	}//end testAReleasedHoldDoesNotStopTheDeletion()

	/**
	 * Nominated to be kept (`bewaren`, in the retention block or the TMLO
	 * metadata): the original stays and is reported.
	 *
	 * @return void
	 */
	public function testABewarenNominationStopsTheDeletion(): void {
		$this->runJob(row: self::dueRow(), object: self::object(retention: ['archiefnominatie' => 'bewaren']));
		$this->runJob(row: self::dueRow(), object: self::object(tmlo: ['archiefnominatie' => 'blijvend_bewaren']));

		$this->assertSame([], $this->deleted);
		$this->assertSame([['originalFileId' => 6, 'reason' => 'nomination-keep']], $this->report['held']);
	}//end testABewarenNominationStopsTheDeletion()

	/**
	 * A destroy nomination does not stop it.
	 *
	 * @return void
	 */
	public function testADestroyNominationDoesNotStopTheDeletion(): void {
		$this->runJob(row: self::dueRow(), object: self::object(retention: ['archiefnominatie' => 'vernietigen']));

		$this->assertSame([6], $this->deleted);
	}//end testADestroyNominationDoesNotStopTheDeletion()

	/**
	 * An object that cannot be read holds the original: a hold that cannot be
	 * checked is not assumed absent.
	 *
	 * @return void
	 */
	public function testAnUnreadableObjectStopsTheDeletion(): void {
		$this->runJob(row: self::dueRow(), object: null);

		$this->assertSame([], $this->deleted);
		$this->assertSame([['originalFileId' => 6, 'reason' => 'object-unreadable']], $this->report['held']);
	}//end testAnUnreadableObjectStopsTheDeletion()

	/**
	 * An original already gone closes its row without a deletion or an audit row.
	 *
	 * @return void
	 */
	public function testAnOriginalAlreadyGoneIsClosed(): void {
		$row = self::dueRow();
		$this->runJob(row: $row, object: self::object(), originalExists: false);

		$this->assertSame([], $this->deleted);
		$this->assertSame([], $this->audits);
		$this->assertSame(OriginalCustody::STATUS_GONE, $row->getStatus());
		$this->assertSame(1, $this->report['gone']);
	}//end testAnOriginalAlreadyGoneIsClosed()

	/**
	 * A row that names no object holds the original as unreadable, without asking the store for an empty uuid.
	 *
	 * @return void
	 */
	public function testARowWithoutAnObjectHoldsTheOriginalWithoutALookup(): void {
		$row = self::dueRow();
		$row->setObjectUuid('');
		$this->runJob(row: $row, object: self::object());

		$this->assertSame([], $this->lookups);
		$this->assertSame([], $this->deleted);
		$this->assertSame([['originalFileId' => 6, 'reason' => 'object-unreadable']], $this->report['held']);
		$this->assertSame(OriginalCustody::STATUS_SCHEDULED, $row->getStatus());
	}//end testARowWithoutAnObjectHoldsTheOriginalWithoutALookup()

	/**
	 * A file lookup that throws closes the row as gone; the run goes on and reports it.
	 *
	 * @return void
	 */
	public function testAFileLookupThatThrowsClosesTheRowAsGone(): void {
		$row = self::dueRow();
		$this->runJob(row: $row, object: self::object(), lookupFails: true);

		$this->assertSame([], $this->deleted);
		$this->assertSame([], $this->audits);
		$this->assertSame(OriginalCustody::STATUS_GONE, $row->getStatus());
		$this->assertSame(1, $this->report['gone']);
	}//end testAFileLookupThatThrowsClosesTheRowAsGone()

	/**
	 * The job is registered in appinfo/info.xml, so Nextcloud's cron schedules it.
	 *
	 * @return void
	 */
	public function testTheJobIsRegisteredInInfoXml(): void {
		$this->assertStringContainsString(
			'<job>OCA\OpenRegister\BackgroundJob\OriginalRetentionJob</job>',
			(string) file_get_contents(__DIR__.'/../../../appinfo/info.xml')
		);
	}//end testTheJobIsRegisteredInInfoXml()
}//end class
