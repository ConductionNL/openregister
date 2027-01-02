<?php

/**
 * The Core imported-history port answered over the audit trail mapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\AuditRecording;

use DateTime;
use OCA\OpenRegister\Db\AuditRecording\ImportedHistoryWriter;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ImportedHistoryWriterInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each port method hands its arguments to the mapper once, and passes its answer and failures on.
 */
final class ImportedHistoryWriterTest extends TestCase {

	public function testItIsTheImportedHistoryWriterPort(): void {
		$this->assertInstanceOf(ImportedHistoryWriterInterface::class, new ImportedHistoryWriter($this->createMock(AuditTrailMapperInterface::class)));
	}//end testItIsTheImportedHistoryWriterPort()

	public function testAnEntryIsWrittenForTheObjectItBelongsTo(): void {
		$object = new ObjectEntity();
		$entry = ['action' => 'update', 'user' => 'bob', 'userName' => 'Bob', 'changed' => ['a' => 1], 'occurredAt' => new DateTime('2024-01-01T00:00:00+00:00')];
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())
			->method('recordImportedHistory')
			->with($this->identicalTo($object), $this->identicalTo($entry))
			->willReturn(new AuditTrail());

		(new ImportedHistoryWriter($mapper))->recordImportedHistory($object, $entry);
	}//end testAnEntryIsWrittenForTheObjectItBelongsTo()

	public function testTheRollbackReportsHowManyRowsTheMapperTombstoned(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())->method('tombstoneImportedHistory')->with('job-3')->willReturn(5);

		$this->assertSame(5, (new ImportedHistoryWriter($mapper))->tombstoneImportedHistory('job-3'));
	}//end testTheRollbackReportsHowManyRowsTheMapperTombstoned()

	public function testAFailedRollbackIsNotSwallowed(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('tombstoneImportedHistory')->willThrowException(new RuntimeException('ledger unavailable'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('ledger unavailable');
		(new ImportedHistoryWriter($mapper))->tombstoneImportedHistory('job-3');
	}//end testAFailedRollbackIsNotSwallowed()
}//end class
