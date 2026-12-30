<?php

/**
 * BulkJobService's batch size and undo ceiling, and BulkJobExecutor's count
 * refresh, each called by name: an administered value is used when it is at
 * least one and the default otherwise, and the refreshed counts are the
 * member mapper's per-outcome counts and its walked count at the job's
 * cursor.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\BulkJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BulkJob;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMapper;
use OCA\OpenRegister\Db\BulkJobMember;
use OCA\OpenRegister\Db\BulkJobMemberMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\BulkActionRegistry;
use OCA\OpenRegister\Service\BulkJob\BulkJobActions;
use OCA\OpenRegister\Service\BulkJob\BulkJobEnvironment;
use OCA\OpenRegister\Service\BulkJob\BulkJobExecutor;
use OCA\OpenRegister\Service\BulkJob\BulkJobExecutorServices;
use OCA\OpenRegister\Service\BulkJob\BulkJobExecutorStores;
use OCA\OpenRegister\Service\BulkJob\BulkJobService;
use OCA\OpenRegister\Service\BulkJob\BulkJobStore;
use OCA\OpenRegister\Service\BulkJob\BulkSelectionResolver;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\BulkJob\BulkJobService::class)]
#[CoversClass(\OCA\OpenRegister\Service\BulkJob\BulkJobExecutor::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobActions::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobEnvironment::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobExecutorStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\BulkJob\BulkJobExecutorServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\BulkJob::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class BulkJobLimitsAndCountsDirectTest extends TestCase {

	/**
	 * The service, reading every setting from the given values.
	 *
	 * @param array<string, int> $values Administered values by key; a missing key answers the caller's default.
	 * @param array<int, string> $asked  Filled with the keys read.
	 *
	 * @return BulkJobService The service.
	 */
	private function service(array $values, array &$asked = []): BulkJobService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnCallback(
			static function (string $app, string $key, int $default = 0) use ($values, &$asked): int {
				$asked[] = $app.'/'.$key;
				return ($values[$key] ?? $default);
			}
		);

		return new BulkJobService(
			store: new BulkJobStore(
				$this->createMock(BulkJobMapper::class),
				$this->createMock(BulkJobMemberMapper::class),
				$this->createMock(IJobList::class),
				new NullLogger()
			),
			actions: new BulkJobActions(
				$this->createMock(BulkActionRegistry::class),
				$this->createMock(BulkSelectionResolver::class),
				$this->createMock(BulkJobExecutor::class)
			),
			environment: new BulkJobEnvironment(
				$this->createMock(ObjectService::class),
				$this->createMock(IUserManager::class),
				$appConfig
			)
		);
	}//end service()

	/**
	 * The batch size is the administered value when it is at least one, under its own key.
	 *
	 * @return void
	 */
	public function testBatchSizeReadsItsOwnSetting(): void {
		$asked = [];
		$this->assertSame(50, $this->service(values: [BulkJobService::BATCH_SIZE_KEY => 50], asked: $asked)->getBatchSize());
		$this->assertSame(['openregister/'.BulkJobService::BATCH_SIZE_KEY], $asked);
		$this->assertSame(1, $this->service(values: [BulkJobService::BATCH_SIZE_KEY => 1])->getBatchSize());
	}//end testBatchSizeReadsItsOwnSetting()

	/**
	 * An unset, zero or negative batch size gives the default.
	 *
	 * @return void
	 */
	public function testABatchSizeBelowOneGivesTheDefault(): void {
		$this->assertSame(BulkJobService::BATCH_SIZE_DEFAULT, $this->service(values: [])->getBatchSize());
		$this->assertSame(BulkJobService::BATCH_SIZE_DEFAULT, $this->service(values: [BulkJobService::BATCH_SIZE_KEY => 0])->getBatchSize());
		$this->assertSame(BulkJobService::BATCH_SIZE_DEFAULT, $this->service(values: [BulkJobService::BATCH_SIZE_KEY => -5])->getBatchSize());
	}//end testABatchSizeBelowOneGivesTheDefault()

	/**
	 * The undo ceiling is the administered value when it is at least one, under its own key.
	 *
	 * @return void
	 */
	public function testUndoCeilingReadsItsOwnSetting(): void {
		$asked = [];
		$this->assertSame(2048, $this->service(values: [BulkJobService::UNDO_CEILING_KEY => 2048], asked: $asked)->getUndoCeiling());
		$this->assertSame(['openregister/'.BulkJobService::UNDO_CEILING_KEY], $asked);
		$this->assertSame(1, $this->service(values: [BulkJobService::UNDO_CEILING_KEY => 1])->getUndoCeiling());
	}//end testUndoCeilingReadsItsOwnSetting()

	/**
	 * An unset, zero or negative undo ceiling gives the default.
	 *
	 * @return void
	 */
	public function testAnUndoCeilingBelowOneGivesTheDefault(): void {
		$this->assertSame(BulkJobService::UNDO_CEILING_DEFAULT, $this->service(values: [])->getUndoCeiling());
		$this->assertSame(BulkJobService::UNDO_CEILING_DEFAULT, $this->service(values: [BulkJobService::UNDO_CEILING_KEY => 0])->getUndoCeiling());
		$this->assertSame(BulkJobService::UNDO_CEILING_DEFAULT, $this->service(values: [BulkJobService::UNDO_CEILING_KEY => -1])->getUndoCeiling());
	}//end testAnUndoCeilingBelowOneGivesTheDefault()

	/**
	 * The executor, around the given member mapper.
	 *
	 * @param BulkJobMemberMapper $members The member mapper.
	 *
	 * @return BulkJobExecutor The executor.
	 */
	private function executor(BulkJobMemberMapper $members): BulkJobExecutor {
		return new BulkJobExecutor(
			stores: new BulkJobExecutorStores(
				$this->createMock(BulkJobMapper::class),
				$members,
				$this->createMock(SchemaMapper::class),
				$this->createMock(ObjectAuditRecorderInterface::class)
			),
			services: new BulkJobExecutorServices(
				$this->createMock(BulkSelectionResolver::class),
				$this->createMock(BulkActionRegistry::class),
				$this->createMock(PermissionHandler::class),
				$this->createMock(IUserManager::class)
			),
			logger: new NullLogger()
		);
	}//end executor()

	/**
	 * A job at cursor 12 with stale counts.
	 *
	 * @return BulkJob The job.
	 */
	private static function job(): BulkJob {
		$job = new BulkJob();
		$job->setId(7);
		$job->setCursor(12);
		$job->setApplied(99);
		$job->setSkipped(99);
		$job->setRefused(99);
		$job->setFailed(99);
		$job->setProcessed(99);
		return $job;
	}//end job()

	/**
	 * Each count is the mapper's count for that outcome, and processed is the walked count at the job's cursor.
	 *
	 * @return void
	 */
	public function testRefreshCountsTakesEveryOutcomeAndTheWalkedCount(): void {
		$members = $this->createMock(BulkJobMemberMapper::class);
		$members->expects($this->once())->method('countByOutcome')->with(7)->willReturn(
			[
				BulkJobMember::OUTCOME_APPLIED => 5,
				BulkJobMember::OUTCOME_SKIPPED => 2,
				BulkJobMember::OUTCOME_REFUSED => 3,
				BulkJobMember::OUTCOME_FAILED  => 1,
			]
		);
		$members->expects($this->once())->method('countWalked')->with(7, 12)->willReturn(11);
		$job = self::job();

		$this->executor(members: $members)->refreshCounts(job: $job);

		$this->assertSame([5, 2, 3, 1, 11], [$job->getApplied(), $job->getSkipped(), $job->getRefused(), $job->getFailed(), $job->getProcessed()]);
	}//end testRefreshCountsTakesEveryOutcomeAndTheWalkedCount()

	/**
	 * An outcome no member has reached counts zero, not the stale value.
	 *
	 * @return void
	 */
	public function testAnOutcomeWithNoMembersCountsZero(): void {
		$members = $this->createMock(BulkJobMemberMapper::class);
		$members->method('countByOutcome')->willReturn([BulkJobMember::OUTCOME_APPLIED => 4]);
		$members->method('countWalked')->willReturn(4);
		$job = self::job();

		$this->executor(members: $members)->refreshCounts(job: $job);

		$this->assertSame([4, 0, 0, 0, 4], [$job->getApplied(), $job->getSkipped(), $job->getRefused(), $job->getFailed(), $job->getProcessed()]);
	}//end testAnOutcomeWithNoMembersCountsZero()
}//end class
