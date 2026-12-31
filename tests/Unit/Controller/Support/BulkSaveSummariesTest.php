<?php

/**
 * BulkSaveSummaries: what a bulk save wrote and lost, as a summary and an outcome.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the bulk save summaries (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\BulkSaveBatch;
use OCA\OpenRegister\Controller\Support\BulkSaveCounts;
use OCA\OpenRegister\Controller\Support\BulkSaveSummaries;
use OCA\OpenRegister\Controller\Support\BulkSaveSummary;
use OCA\OpenRegister\Service\Object\BatchOperationStatusInterface;
use PHPUnit\Framework\TestCase;

/**
 * Tests for BulkSaveSummaries.
 */
class BulkSaveSummariesTest extends TestCase {

	/**
	 * A streamed run counts created + updated as saved, plus unchanged as accounted.
	 *
	 * @return void
	 */
	public function testStreamedSummary(): void {
		$status = $this->createMock(BatchOperationStatusInterface::class);
		$status->method('getCreatedCount')->willReturn(3);
		$status->method('getUpdatedCount')->willReturn(2);
		$status->method('getUnchangedCount')->willReturn(4);
		$status->method('toArray')->willReturn(['created' => 3]);
		$summary = BulkSaveSummaries::streamedSummary($status, 10);
		$this->assertSame('Bulk save operation completed (streaming)', $summary->successMessage);
		$this->assertSame([10, 5, 9], [$summary->requestedCount, $summary->savedCount, $summary->accountedCount]);
		$this->assertSame(['saved_objects' => ['created' => 3]], $summary->extra);
	}

	/**
	 * A checked run reads its statistics the same way; missing statistics count zero.
	 *
	 * @return void
	 */
	public function testCheckedSummary(): void {
		$saved   = ['statistics' => ['saved' => 2, 'updated' => '1', 'unchanged' => 5]];
		$summary = BulkSaveSummaries::checkedSummary($saved, 9);
		$this->assertSame('Bulk save operation completed successfully', $summary->successMessage);
		$this->assertSame([9, 3, 8], [$summary->requestedCount, $summary->savedCount, $summary->accountedCount]);
		$this->assertSame(['saved_objects' => $saved], $summary->extra);
		$empty = BulkSaveSummaries::checkedSummary([], 1);
		$this->assertSame([0, 0], [$empty->savedCount, $empty->accountedCount]);
	}

	/**
	 * A streamed batch that accounts for fewer rows than were sent loses the rest, and says so.
	 *
	 * @return void
	 */
	public function testAStreamedOutcomeCountsTheRowsItCannotAccountFor(): void {
		$status = $this->createMock(BatchOperationStatusInterface::class);
		$status->method('getFailed')->willReturn([]);
		$status->method('getFailedCount')->willReturn(0);

		$lost = BulkSaveSummaries::saveOutcome($status, $this->summary(requested: 10, accounted: 7));
		$this->assertSame(3, $lost->failedCount());
		$this->assertFalse($lost->isComplete());
		$this->assertCount(1, $lost->failures());

		$whole = BulkSaveSummaries::saveOutcome($status, $this->summary(requested: 10, accounted: 10));
		$this->assertSame(0, $whole->failedCount());
		$this->assertTrue($whole->isComplete());
	}

	/**
	 * A checked batch is judged by the same counts: every row accounted for is complete.
	 *
	 * @return void
	 */
	public function testACheckedOutcomeCountsTheRowsItCannotAccountFor(): void {
		$whole = BulkSaveSummaries::saveOutcome([], $this->summary(requested: 4, accounted: 4));
		$this->assertSame(0, $whole->failedCount());
		$this->assertTrue($whole->isComplete());

		$lost = BulkSaveSummaries::saveOutcome([], $this->summary(requested: 4, accounted: 1));
		$this->assertSame(3, $lost->failedCount());
		$this->assertFalse($lost->isComplete());
	}

	/**
	 * A summary of the given counts.
	 *
	 * @param int $requested The rows sent.
	 * @param int $accounted The rows accounted for.
	 *
	 * @return BulkSaveSummary
	 */
	private function summary(int $requested, int $accounted): BulkSaveSummary {
		return new BulkSaveSummary(
			successMessage: 'done',
			counts: new BulkSaveCounts(requested: $requested, saved: $accounted, accounted: $accounted),
			extra: []
		);
	}
	/**
	 * A streamed batch's report carries its summary, its outcome and the caller's partial choice.
	 *
	 * @return void
	 */
	public function testAStreamedReportCarriesTheSummaryTheOutcomeAndThePartialChoice(): void {
		$status = $this->createMock(BatchOperationStatusInterface::class);
		$status->method('getCreatedCount')->willReturn(1);
		$status->method('getUpdatedCount')->willReturn(1);
		$status->method('getUnchangedCount')->willReturn(0);
		$status->method('getFailed')->willReturn([]);
		$status->method('getFailedCount')->willReturn(0);
		$status->method('toArray')->willReturn([]);
		$batch = new BulkSaveBatch(objects: [['a' => 1], ['a' => 2], ['a' => 3]], register: 1, schema: 2, partial: true);

		$report = BulkSaveSummaries::streamedReport(status: $status, batch: $batch);

		$this->assertSame([3, 2, 2], [$report->summary->requestedCount, $report->summary->savedCount, $report->summary->accountedCount]);
		$this->assertEquals(BulkSaveSummaries::saveOutcome($status, $report->summary), $report->outcome);
		$this->assertTrue($report->partial);
	}

	/**
	 * A checked batch's report reads the bulk statistics and keeps a non-partial choice.
	 *
	 * @return void
	 */
	public function testACheckedReportReadsTheStatisticsAndKeepsThePartialChoice(): void {
		$saved = ['statistics' => ['saved' => 2, 'updated' => 0, 'unchanged' => 0]];
		$batch = new BulkSaveBatch(objects: [['a' => 1], ['a' => 2]], register: 1, schema: null, partial: false);

		$report = BulkSaveSummaries::checkedReport(savedObjects: $saved, batch: $batch);

		$this->assertSame([2, 2, 2], [$report->summary->requestedCount, $report->summary->savedCount, $report->summary->accountedCount]);
		$this->assertEquals(BulkSaveSummaries::saveOutcome($saved, $report->summary), $report->outcome);
		$this->assertFalse($report->partial);
	}
}
