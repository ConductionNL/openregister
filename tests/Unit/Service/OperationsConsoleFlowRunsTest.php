<?php

/**
 * Unit tests for the failed flow runs the operations console counts in its Jobs pane.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/operations-console/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMapper;
use OCA\OpenRegister\Db\RuleRunMapper;
use OCA\OpenRegister\Db\RuleRunSummaryMapper;
use OCA\OpenRegister\Kernel\Contracts\NotificationTemplatesInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationStatisticsInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\FailedFlowRunCountInterface;
use OCA\OpenRegister\Service\OperationsConsoleFlowRuns;
use OCA\OpenRegister\Service\OperationsConsoleJobs;
use OCA\OpenRegister\Service\OperationsConsoleNotifications;
use OCA\OpenRegister\Service\OperationsConsoleRules;
use OCA\OpenRegister\Service\OperationsConsoleService;
use OCA\OpenRegister\Service\OperationsRuns;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use OCP\BackgroundJob\IJobList;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

final class OperationsConsoleFlowRunsTest extends TestCase {

	/**
	 * A database whose count query answers with $total, recording the status filtered on.
	 *
	 * @param int           $total  The count the query returns.
	 * @param array<string> $filter Receives every named parameter value bound.
	 *
	 * @return IDBConnection The database.
	 */
	private function db(int $total, array &$filter): IDBConnection {
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn(['total' => (string)$total]);

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturn('eq');
		$expr->method('gte')->willReturn('gte');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createFunction')->willReturn('COUNT');
		$qb->method('expr')->willReturn($expr);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('createNamedParameter')->willReturnCallback(
			static function (mixed $value) use (&$filter): string {
				if ($value instanceof \DateTimeInterface) {
					$filter[] = 'since';
					return ':p';
				}

				$filter[] = (string)$value;

				return ':p';
			}
		);
		$qb->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return $db;
	}

	public function testItCountsTheFailedRunsOfTheWindowOnly(): void {
		$filter = [];
		$count = (new OperationsConsoleFlowRuns($this->db(4, $filter)))->failedSince(new DateTime('-24 hours'));

		$this->assertSame(4, $count);
		$this->assertSame([FlowRun::STATUS_FAILED, 'since'], $filter, 'Only failed runs, only from the window start.');
	}

	public function testTheJobsPaneCountsFailedFlowRunsAsNeedingAction(): void {
		$bulkJobs = $this->createMock(BulkJobMapper::class);
		$bulkJobs->method('countByState')->willReturn([BulkJob::STATE_FAILED => 1]);
		$bulkJobs->method('findJobs')->willReturn([]);
		$jobList = $this->createMock(IJobList::class);
		$jobList->method('getJobsIterator')->willReturn([]);
		$statistics = $this->createMock(NotificationStatisticsInterface::class);
		$statistics->method('countByStatus')->willReturn([]);
		$statistics->method('queuedCount')->willReturn(0);
		$templates = $this->createMock(NotificationTemplatesInterface::class);
		$templates->method('gaps')->willReturn([]);
		$ruleRuns = $this->createMock(RuleRunMapper::class);
		$ruleRuns->method('findRecent')->willReturn([]);
		$summaries = $this->createMock(RuleRunSummaryMapper::class);
		$summaries->method('findHoldingAnError')->willReturn([]);

		$filter = [];
		$service = new OperationsConsoleService(
			new OperationsRuns(new OperationsConsoleJobs($bulkJobs, $jobList), new OperationsConsoleRules($ruleRuns, $summaries)),
			new OperationsConsoleNotifications($statistics, $templates),
			$jobList,
			new OperationsConsoleFlowRuns($this->db(5, $filter))
		);

		$jobs = array_values(array_filter($service->panes()['panes'], static fn (array $pane): bool => $pane['id'] === 'jobs'))[0];

		$this->assertSame(5, $jobs['failedFlowRuns']);
		$this->assertSame(6, $jobs['attention'], 'One failed bulk job plus five failed flow runs.');
	}

	public function testTheConsoleReachesTheFlowRunsThroughTheProcessesPort(): void {
		$this->assertSame(
			OperationsConsoleFlowRuns::class,
			ProcessesServiceBindings::BINDINGS[FailedFlowRunCountInterface::class] ?? null,
			'The failed flow run count is bound to the flow run history.'
		);
		$this->assertInstanceOf(FailedFlowRunCountInterface::class, new OperationsConsoleFlowRuns($this->createStub(IDBConnection::class)));

		$parameter = (new \ReflectionMethod(OperationsConsoleService::class, '__construct'))->getParameters()[3];
		$this->assertSame(FailedFlowRunCountInterface::class, (string)$parameter->getType()?->getName(), 'The console names the port, not the Processes class.');
	}
}
