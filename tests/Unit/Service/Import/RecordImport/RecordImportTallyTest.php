<?php

/**
 * Unit tests for RecordImportTally: failures by line, the dry run's created list and the report's shape.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Import\RecordImport;

use OCA\OpenRegister\Service\Import\RecordImport\RecordImportTally;
use OCA\OpenRegister\Service\Object\BatchOperationStatus;
use OCA\OpenRegister\Service\Object\BatchOperationStatusInterface;
use OCA\OpenRegister\Service\Object\RowFailure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The bookkeeping of one import run.
 */
#[CoversClass(\OCA\OpenRegister\Service\Import\RecordImport\RecordImportTally::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BatchOperationStatus::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RowFailure::class)]
final class RecordImportTallyTest extends TestCase {

	/**
	 * A status with two created rows, one failure at save position 1 and one without a position.
	 *
	 * @return BatchOperationStatus The status.
	 */
	private function saveStatus(): BatchOperationStatus {
		$status = new BatchOperationStatus();
		$status->recordCreated('new-1');
		$status->recordFailed(new RowFailure(null, 'bad value', 'Exception', 1));
		$status->recordCreated('new-3');
		$status->recordFailed(new RowFailure(null, 'lost', 'Exception', null));
		$status->recordUpdated('old-1');

		return $status;
	}//end saveStatus()

	/**
	 * Refused and failed rows come back together, by file line, a failure without a line last.
	 *
	 * @return void
	 */
	public function testFailuresAreReportedByFileLineWithTheLinelessLast(): void {
		$tally = new RecordImportTally(statement: 'ref -> reference', dryRun: false);
		$tally->place(line: 2);
		$tally->place(line: 4);
		$tally->refuse(line: 3, reason: 'ambiguous');
		$tally->place(line: 5);

		$report = $tally->report(status: $this->saveStatus());

		$this->assertSame(
			[
				['line' => 3, 'reason' => 'ambiguous'],
				['line' => 4, 'reason' => 'bad value'],
				['line' => null, 'reason' => 'lost'],
			],
			$report['failures']
		);
		$this->assertSame(3, $report['failedCount']);
		$this->assertSame(['new-1', 'new-3'], $report['created']);
	}//end testFailuresAreReportedByFileLineWithTheLinelessLast()

	/**
	 * A dry run names no created objects but still counts them, and the keys keep their order.
	 *
	 * @return void
	 */
	public function testADryRunCountsButNamesNoCreatedObjects(): void {
		$report = (new RecordImportTally(statement: 'ref -> reference', dryRun: true))->report(status: $this->saveStatus());

		$this->assertSame(
			[
				'dryRun', 'statement', 'createdCount', 'updatedCount', 'unchangedCount', 'failedCount', 'created',
				'updated', 'unchanged', 'failures', 'referenceCacheHits', 'referenceCacheMisses', 'durationSeconds',
			],
			array_keys($report)
		);
		$this->assertTrue($report['dryRun']);
		$this->assertSame('ref -> reference', $report['statement']);
		$this->assertSame(2, $report['createdCount']);
		$this->assertSame(1, $report['updatedCount']);
		$this->assertSame([], $report['created']);
		$this->assertSame(['old-1'], $report['updated']);
	}//end testADryRunCountsButNamesNoCreatedObjects()
	/**
	 * The report reads only the status contract, so any status that keeps it is reported the same way.
	 *
	 * @return void
	 */
	public function testTheReportReadsAnyStatusThatKeepsTheContract(): void {
		$status = $this->createMock(BatchOperationStatusInterface::class);
		$status->method('getCreatedCount')->willReturn(1);
		$status->method('getUpdatedCount')->willReturn(0);
		$status->method('getUnchangedCount')->willReturn(2);
		$status->method('getCreated')->willReturn(['new-1']);
		$status->method('getUpdated')->willReturn([]);
		$status->method('getUnchanged')->willReturn(['same-1', 'same-2']);
		$status->method('getFailed')->willReturn([['uuid' => null, 'message' => 'bad value', 'exceptionClass' => 'Exception', 'index' => 0]]);
		$status->method('getReferenceCacheHits')->willReturn(4);
		$status->method('getReferenceCacheMisses')->willReturn(1);
		$status->method('getDurationSeconds')->willReturn(0.5);

		$tally = new RecordImportTally(statement: 'ref -> reference', dryRun: false);
		$tally->place(line: 7);
		$report = $tally->report(status: $status);

		$this->assertSame(['new-1'], $report['created']);
		$this->assertSame(['same-1', 'same-2'], $report['unchanged']);
		$this->assertSame(2, $report['unchangedCount']);
		$this->assertSame([['line' => 7, 'reason' => 'bad value']], $report['failures']);
		$this->assertSame(1, $report['failedCount']);
		$this->assertSame(4, $report['referenceCacheHits']);
		$this->assertSame(1, $report['referenceCacheMisses']);
		$this->assertSame(0.5, $report['durationSeconds']);
	}//end testTheReportReadsAnyStatusThatKeepsTheContract()
}//end class
