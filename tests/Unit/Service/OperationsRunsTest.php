<?php

/**
 * Unit tests for OperationsRuns, the operations port over the Processes job and rule bags.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMapperInterface;
use OCA\OpenRegister\Db\RuleRun;
use OCA\OpenRegister\Db\RuleRunMapperInterface;
use OCA\OpenRegister\Db\RuleRunSummary;
use OCA\OpenRegister\Db\RuleRunSummaryMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\OperationsConsoleJobs;
use OCA\OpenRegister\Service\OperationsConsoleRules;
use OCA\OpenRegister\Service\OperationsRuns;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\OperationsRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\OperationsConsoleJobs::class)]
#[UsesClass(\OCA\OpenRegister\Service\OperationsConsoleRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\BulkJob::class)]
#[UsesClass(\OCA\OpenRegister\Db\BulkJob\BulkJobJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\RuleRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\RuleRunSummary::class)]
final class OperationsRunsTest extends TestCase {

	/**
	 * The bulk job counts and rows come from the job table, filtered and limited as asked.
	 *
	 * @return void
	 */
	public function testBulkJobs(): void {
		$job = new BulkJob();
		$job->setUuid('job-1');
		$table = $this->createMock(BulkJobMapperInterface::class);
		$table->method('countByState')->willReturn(['failed' => 2, 'completed' => 5]);
		$table->expects($this->once())->method('findJobs')->with(
			$this->callback(static fn (ListQuery $query): bool => $query->limit === 10 && $query->offset === 0 && $query->filters === ['state' => 'failed'])
		)->willReturn([$job]);
		$runs = new OperationsRuns(
			jobs: new OperationsConsoleJobs(bulkJobs: $table, jobList: $this->createMock(IJobList::class)),
			rules: new OperationsConsoleRules(ruleRuns: $this->createMock(RuleRunMapperInterface::class), ruleSummaries: $this->createMock(RuleRunSummaryMapperInterface::class))
		);

		$this->assertSame(['failed' => 2, 'completed' => 5], $runs->bulkJobCounts());
		$this->assertSame([$job->jsonSerialize()], $runs->bulkJobs(state: 'failed', limit: 10));
	}//end testBulkJobs()

	/**
	 * The rule runs and the rules holding an error come from the rule log, as rows.
	 *
	 * @return void
	 */
	public function testRuleRuns(): void {
		$run     = new RuleRun();
		$summary = new RuleRunSummary();
		$log     = $this->createMock(RuleRunMapperInterface::class);
		$log->expects($this->once())->method('findRecent')->with(
			$this->callback(static fn (DateTime $since): bool => $since->format('Y-m-d') === '2026-03-04'),
			25
		)->willReturn([$run]);
		$summaries = $this->createMock(RuleRunSummaryMapperInterface::class);
		$summaries->expects($this->once())->method('findHoldingAnError')->with(5)->willReturn([$summary]);
		$runs = new OperationsRuns(
			jobs: new OperationsConsoleJobs(bulkJobs: $this->createMock(BulkJobMapperInterface::class), jobList: $this->createMock(IJobList::class)),
			rules: new OperationsConsoleRules(ruleRuns: $log, ruleSummaries: $summaries)
		);

		$this->assertSame([$run->jsonSerialize()], $runs->ruleRuns(since: new DateTimeImmutable('2026-03-04'), limit: 25));
		$this->assertSame([$summary->jsonSerialize()], $runs->failingRules(limit: 5));
	}//end testRuleRuns()
}//end class
