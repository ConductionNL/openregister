<?php

/**
 * Unit tests for a bulk job whose worker died mid-run.
 *
 * Such a job stays `running` with nobody walking it. Once it has not saved a
 * batch for longer than BulkJobStall::STALLED_AFTER_SECONDS it counts as
 * stalled: it can be retried from where it stopped and cancelled outright
 * (#3975 finding 5). A job that is still moving keeps the old refusals.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\BulkJob
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BulkJob;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMapper;
use OCA\OpenRegister\Db\BulkJobMember;
use OCA\OpenRegister\Db\BulkJobMemberMapper;
use OCA\OpenRegister\Exception\BulkJobRefusedException;
use OCA\OpenRegister\Service\BulkActionRegistry;
use OCA\OpenRegister\Service\BulkJob\BulkJobActions;
use OCA\OpenRegister\Service\BulkJob\BulkJobEnvironment;
use OCA\OpenRegister\Service\BulkJob\BulkJobExecutor;
use OCA\OpenRegister\Service\BulkJob\BulkJobService;
use OCA\OpenRegister\Service\BulkJob\BulkJobStall;
use OCA\OpenRegister\Service\BulkJob\BulkJobStore;
use OCA\OpenRegister\Service\BulkJob\BulkSelectionResolver;
use OCA\OpenRegister\Service\ObjectService;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class BulkJobStalledRunTest extends TestCase {

	/**
	 * Every enqueue made during the test.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $queued = [];

	private function service(): BulkJobService {
		$this->queued = [];

		$jobMapper = $this->createMock(BulkJobMapper::class);
		$jobMapper->method('save')->willReturnArgument(0);

		$memberMapper = $this->createMock(BulkJobMemberMapper::class);
		$memberMapper->method('findPendingBatch')->willReturn([new BulkJobMember()]);

		$jobList = $this->createMock(IJobList::class);
		$jobList->method('add')->willReturnCallback(
			function (string $class, $argument): void {
				$this->queued[] = ['class' => $class, 'argument' => $argument];
			}
		);

		return new BulkJobService(
			new BulkJobStore($jobMapper, $memberMapper, $jobList, new NullLogger()),
			new BulkJobActions(
				$this->createMock(BulkActionRegistry::class),
				$this->createMock(BulkSelectionResolver::class),
				$this->createMock(BulkJobExecutor::class)
			),
			new BulkJobEnvironment(
				$this->createMock(ObjectService::class),
				$this->createMock(IUserManager::class),
				$this->createMock(IAppConfig::class)
			)
		);
	}

	private function runningJob(int $secondsSinceLastBatch): BulkJob {
		$job = new BulkJob();
		$job->setId(11);
		$job->setUuid('job-uuid');
		$job->setAction('openregister:assign');
		$job->setState(BulkJob::STATE_RUNNING);
		$job->setStartedBy('coordinator');
		$job->setTotal(400);
		$job->setCursor(120);
		$job->setUpdated(new DateTime('-'.$secondsSinceLastBatch.' seconds'));

		return $job;
	}

	public function testARunningJobThatStoppedMovingIsStalled(): void {
		$stall = new BulkJobStall(new DateTime());

		$this->assertTrue($stall->isStalled($this->runningJob(BulkJobStall::STALLED_AFTER_SECONDS + 60)));
		$this->assertFalse($stall->isStalled($this->runningJob(30)));
	}

	public function testOnlyARunningJobCanBeStalled(): void {
		$job = $this->runningJob(BulkJobStall::STALLED_AFTER_SECONDS + 60);
		$job->setState(BulkJob::STATE_PAUSED);

		$this->assertFalse((new BulkJobStall())->isStalled($job));
	}

	public function testAStalledJobCanBeRetriedAndSaysItWasRecovered(): void {
		$retried = $this->service()->retry($this->runningJob(BulkJobStall::STALLED_AFTER_SECONDS + 60));

		$this->assertSame(BulkJob::STATE_RUNNING, $retried->getState());
		$this->assertSame(0, $retried->getCursor());
		$this->assertSame(1, $retried->getReport()['stalledRunsRecovered']);
		$this->assertCount(1, $this->queued);
	}

	public function testAJobThatIsStillMovingIsNotRetried(): void {
		try {
			$this->service()->retry($this->runningJob(30));
			$this->fail('A job that saved a batch half a minute ago has a live runner.');
		} catch (BulkJobRefusedException $refusal) {
			$this->assertSame('not-retryable', $refusal->getReason());
			$this->assertSame([], $this->queued);
		}
	}

	public function testAStalledJobIsCancelledStraightThrough(): void {
		$cancelled = $this->service()->cancel($this->runningJob(BulkJobStall::STALLED_AFTER_SECONDS + 60));

		$this->assertSame(BulkJob::STATE_CANCELLED, $cancelled->getState());
	}

	public function testAMovingJobStillCancelsThroughTheHandshake(): void {
		$cancelled = $this->service()->cancel($this->runningJob(30));

		$this->assertSame(BulkJob::STATE_CANCELLING, $cancelled->getState());
	}
}
