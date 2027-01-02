<?php

/**
 * BulkJobService edges no other test reaches: a query selection at creation, a
 * cancel of a job that has already ended, a member listing without a filter, and
 * a query selection that gained nothing by commit time.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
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

use OCA\OpenRegister\BulkAction\BulkActionInterface;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMapper;
use OCA\OpenRegister\Db\BulkJobMember;
use OCA\OpenRegister\Db\BulkJobMemberMapper;
use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\QueryPage;
use OCA\OpenRegister\Service\BulkActionRegistry;
use OCA\OpenRegister\Service\BulkJob\BulkJobActionCall;
use OCA\OpenRegister\Service\BulkJob\BulkJobActions;
use OCA\OpenRegister\Service\BulkJob\BulkJobEnvironment;
use OCA\OpenRegister\Service\BulkJob\BulkJobExecutor;
use OCA\OpenRegister\Service\BulkJob\BulkJobRequest;
use OCA\OpenRegister\Service\BulkJob\BulkJobSelection;
use OCA\OpenRegister\Service\BulkJob\BulkJobLimits;
use OCA\OpenRegister\Service\BulkJob\BulkJobService;
use OCA\OpenRegister\Service\BulkJob\BulkJobStore;
use OCA\OpenRegister\Service\BulkJob\BulkSelectionResolver;
use OCA\OpenRegister\Service\ObjectService;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\BulkJob\BulkJobService::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobActionCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobActions::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobEnvironment::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\ResolvedSelection::class)]
#[UsesClass(\OCA\OpenRegister\Db\BulkJob::class)]
#[UsesClass(\OCA\OpenRegister\Db\OutcomeFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\BulkJobMember::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobGuards::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\RehearsedJob::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobStall::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobRules::class)]
final class BulkJobServiceQuietEdgesTest extends TestCase {

	/**
	 * Job persistence.
	 *
	 * @var BulkJobMapper&MockObject
	 */
	private BulkJobMapper&MockObject $jobMapper;

	/**
	 * Member persistence.
	 *
	 * @var BulkJobMemberMapper&MockObject
	 */
	private BulkJobMemberMapper&MockObject $memberMapper;

	/**
	 * The action catalogue.
	 *
	 * @var BulkActionRegistry&MockObject
	 */
	private BulkActionRegistry&MockObject $registry;

	/**
	 * Selection resolution.
	 *
	 * @var BulkSelectionResolver&MockObject
	 */
	private BulkSelectionResolver&MockObject $resolver;

	/**
	 * The one executor.
	 *
	 * @var BulkJobExecutor&MockObject
	 */
	private BulkJobExecutor&MockObject $executor;

	/**
	 * The background queue.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList&MockObject $jobList;

	protected function setUp(): void {
		parent::setUp();

		$this->jobMapper = $this->createMock(BulkJobMapper::class);
		$this->memberMapper = $this->createMock(BulkJobMemberMapper::class);
		$this->registry = $this->createMock(BulkActionRegistry::class);
		$this->resolver = $this->createMock(BulkSelectionResolver::class);
		$this->executor = $this->createMock(BulkJobExecutor::class);
		$this->jobList = $this->createMock(IJobList::class);

		$this->jobMapper->method('save')->willReturnArgument(0);
	}

	public function testAQuerySelectionIsResolvedThroughTheQueryUpToTheCeiling(): void {
		$action = $this->createMock(BulkActionInterface::class);
		$action->method('getId')->willReturn('openregister:assign');
		$action->method('getGuards')->willReturn([]);
		$this->registry->method('get')->willReturn($action);

		$selection = new BulkJobSelection(['query' => ['status' => 'open']], 1, 2);
		$this->resolver->expects($this->never())->method('idsOf');
		$this->resolver->expects($this->once())->method('queryUuids')
			->with($selection, 250)
			->willReturn(['o1', 'o2', 'o3']);
		$this->resolver->method('hydrate')->willReturn([]);

		$row = null;
		$this->jobMapper->method('createFromArray')->willReturnCallback(
			static function (array $data) use (&$row): BulkJob {
				$row = $data;
				$job = new BulkJob();
				$job->hydrate($data);
				$job->setId(12);

				return $job;
			}
		);

		$request = new BulkJobRequest(new BulkJobActionCall('openregister:assign', []), $selection, 'coordinator', null);
		$job = $this->service(250)->createFromRequest($request);

		$this->assertSame(BulkJob::SELECTION_QUERY, $row['selectionType']);
		$this->assertSame(3, $job->getTotal());
	}

	/**
	 * A job that already ended is handed back as it is and not written again.
	 *
	 * @return void
	 */
	public function testCancellingAJobThatEndedChangesNothing(): void {
		$this->jobMapper->expects($this->never())->method('save');

		foreach ([BulkJob::STATE_COMPLETED, BulkJob::STATE_FAILED, BulkJob::STATE_CANCELLED, BulkJob::STATE_CANCELLING] as $state) {
			$job = $this->job($state, BulkJob::SELECTION_IDS);

			$this->assertSame($job, $this->service()->cancel($job));
			$this->assertSame($state, $job->getState());
		}
	}

	/**
	 * Without a filter, the first hundred members of every outcome are listed.
	 *
	 * @return void
	 */
	public function testMembersWithoutAFilterListTheFirstHundredOfEveryOutcome(): void {
		$member = new BulkJobMember();
		$this->memberMapper->expects($this->once())->method('findByJob')->with(
			11,
			$this->equalTo(new OutcomeFilter(outcome: null, page: new QueryPage(limit: 100, offset: 0)))
		)->willReturn([$member]);

		$this->assertSame([$member], $this->service()->members($this->job(BulkJob::STATE_COMPLETED, BulkJob::SELECTION_IDS)));
	}

	/**
	 * A query selection that only lost objects by commit time reports the delta and writes no new members.
	 *
	 * @return void
	 */
	public function testAQuerySelectionThatGainedNothingWritesNoMembers(): void {
		$action = $this->createMock(BulkActionInterface::class);
		$action->method('getId')->willReturn('openregister:assign');
		$action->method('getGuards')->willReturn([]);
		$this->registry->method('get')->willReturn($action);

		$this->memberMapper->method('findUuidsByJob')->willReturn(['o1', 'o2', 'o3']);
		$this->resolver->method('queryUuids')->willReturn(['o1', 'o3']);
		$this->resolver->expects($this->never())->method('hydrate');
		$this->executor->expects($this->never())->method('writeAddedMembers');

		$job = $this->job(BulkJob::STATE_PREVIEWED, BulkJob::SELECTION_QUERY);
		$job->setTotal(3);

		$committed = $this->service()->commit($job);

		$this->assertSame(
			['countAtCreation' => 3, 'countAtCommit' => 2, 'added' => 0, 'removed' => 1],
			$committed->getReport()['delta']
		);
		$this->assertSame(BulkJob::STATE_RUNNING, $committed->getState());
	}

	private function service(int $ceiling = 1000): BulkJobService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnCallback(
			static function (string $app, string $key, int $default = 0) use ($ceiling): int {
				if ($key === BulkJobLimits::CEILING_KEY) {
					return $ceiling;
				}

				return $default;
			}
		);

		return new BulkJobService(
			new BulkJobStore($this->jobMapper, $this->memberMapper, $this->jobList, new NullLogger()),
			new BulkJobActions($this->registry, $this->resolver, $this->executor),
			new BulkJobEnvironment($this->createMock(ObjectService::class), $this->createMock(IUserManager::class), $appConfig)
		);
	}

	private function job(string $state, string $selectionType): BulkJob {
		$job = new BulkJob();
		$job->setId(11);
		$job->setUuid('job-uuid');
		$job->setAction('openregister:assign');
		$job->setSelectionType($selectionType);
		$job->setSelection(['query' => ['status' => 'open']]);
		$job->setState($state);
		$job->setStartedBy('coordinator');
		$job->setTotal(400);

		return $job;
	}
}
