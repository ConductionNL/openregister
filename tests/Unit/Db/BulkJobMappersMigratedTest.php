<?php

/**
 * The bulk job and bulk job member mappers against their migrated tables.
 *
 * The services that drive bulk jobs mock both mappers, so their queries never
 * ran as SQL in a unit test. These tests run them on the migrated
 * `openregister_bulk_jobs` and `openregister_bulk_job_members` tables: jobs by
 * actor and state newest first, counts per state, a job's members in id order,
 * the pending batch after a cursor, counts per outcome and the written uuids.
 *
 * It needs a Nextcloud server's classes for the migrated tables, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMapper;
use OCA\OpenRegister\Db\BulkJobMember;
use OCA\OpenRegister\Db\BulkJobMemberMapper;
use OCA\OpenRegister\Db\IdCursor;
use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\QueryPage;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\BulkJobMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\BulkJobMemberMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\BulkJob::class)]
#[UsesClass(\OCA\OpenRegister\Db\BulkJobMember::class)]
#[UsesClass(\OCA\OpenRegister\Db\IdCursor::class)]
#[UsesClass(\OCA\OpenRegister\Db\OutcomeFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
class BulkJobMappersMigratedTest extends TestCase {

	private BulkJobMapper $jobs;

	private BulkJobMemberMapper $members;

	protected function setUp(): void {
		$database      = new MigratedSqliteDatabase($this, ['openregister_bulk_jobs', 'openregister_bulk_job_members']);
		$this->jobs    = new BulkJobMapper(db: $database->idbConnection());
		$this->members = new BulkJobMemberMapper(db: $database->idbConnection());
	}//end setUp()

	/**
	 * Store a job.
	 *
	 * @param string $startedBy Who started it.
	 * @param string $state     Its state.
	 * @param string $action    Its action, used as a label.
	 *
	 * @return BulkJob
	 */
	private function job(string $startedBy, string $state, string $action): BulkJob {
		return $this->jobs->createFromArray(
			[
				'action'        => $action,
				'selectionType' => 'ids',
				'state'         => $state,
				'startedBy'     => $startedBy,
			]
		);
	}//end job()

	/**
	 * The actions of the given jobs, in the order they came back.
	 *
	 * @param BulkJob[] $jobs The jobs.
	 *
	 * @return string[]
	 */
	private static function actions(array $jobs): array {
		return array_map(static fn (BulkJob $job): string => (string) $job->getAction(), $jobs);
	}//end actions()

	/**
	 * Store a member of a job.
	 *
	 * @param int           $jobId     The job.
	 * @param string        $uuid      The object uuid.
	 * @param string        $outcome   The outcome.
	 * @param DateTime|null $appliedAt When it was written, null while pending.
	 *
	 * @return BulkJobMember
	 */
	private function member(int $jobId, string $uuid, string $outcome, ?DateTime $appliedAt=null): BulkJobMember {
		return $this->members->createFromArray(
			[
				'jobId'      => $jobId,
				'objectUuid' => $uuid,
				'outcome'    => $outcome,
				'appliedAt'  => $appliedAt,
			]
		);
	}//end member()

	/**
	 * A new job gets a uuid, and reads back by id, uuid and its state.
	 *
	 * @return void
	 */
	public function testCreateFindAndReadState(): void {
		$job = $this->job(startedBy: 'ines', state: BulkJob::STATE_RUNNING, action: 'publish');

		$this->assertSame(36, strlen((string) $job->getUuid()));
		$this->assertSame('publish', $this->jobs->findByUuid(uuid: (string) $job->getUuid())->getAction());
		$this->assertSame((string) $job->getUuid(), $this->jobs->find(id: (int) $job->getId())->getUuid());
		$this->assertSame(BulkJob::STATE_RUNNING, $this->jobs->readState(id: (int) $job->getId()));
		$this->assertNull($this->jobs->readState(id: 999));

		$job->setState(BulkJob::STATE_COMPLETED);
		$this->jobs->save(job: $job);
		$this->assertSame(BulkJob::STATE_COMPLETED, $this->jobs->readState(id: (int) $job->getId()));

		$this->expectException(DoesNotExistException::class);
		$this->jobs->findByUuid(uuid: 'missing');
	}//end testCreateFindAndReadState()

	/**
	 * Jobs of one actor come back newest first, narrowed by state and paged.
	 *
	 * @return void
	 */
	public function testJobsByActorNewestFirst(): void {
		$this->job(startedBy: 'ines', state: BulkJob::STATE_COMPLETED, action: 'a');
		$this->job(startedBy: 'karel', state: BulkJob::STATE_RUNNING, action: 'b');
		$this->job(startedBy: 'ines', state: BulkJob::STATE_RUNNING, action: 'c');
		$this->job(startedBy: 'ines', state: BulkJob::STATE_COMPLETED, action: 'd');

		$this->assertSame(['d', 'c', 'a'], self::actions($this->jobs->findJobsOf(startedBy: 'ines', query: new ListQuery(limit: ListQuery::UNBOUNDED))));
		$this->assertSame(['d', 'a'], self::actions($this->jobs->findJobsOf(startedBy: 'ines', query: new ListQuery(limit: ListQuery::UNBOUNDED, filters: ['state' => BulkJob::STATE_COMPLETED]))));
		$this->assertSame(['c'], self::actions($this->jobs->findJobsOf(startedBy: 'ines', query: new ListQuery(limit: 1, offset: 1))));
		$this->assertSame(['d', 'c', 'b', 'a'], self::actions($this->jobs->findJobs(query: new ListQuery(limit: ListQuery::UNBOUNDED))));
		$this->assertSame(['c', 'b'], self::actions($this->jobs->findJobs(query: new ListQuery(limit: 10, filters: ['state' => BulkJob::STATE_RUNNING]))));

		$this->assertSame(
			[BulkJob::STATE_COMPLETED => 2, BulkJob::STATE_RUNNING => 2],
			$this->sorted($this->jobs->countByState())
		);
	}//end testJobsByActorNewestFirst()

	/**
	 * A job's members in id order, by outcome and paged; other jobs' members stay out.
	 *
	 * @return void
	 */
	public function testMembersOfAJob(): void {
		$job   = (int) $this->job(startedBy: 'ines', state: BulkJob::STATE_RUNNING, action: 'a')->getId();
		$other = (int) $this->job(startedBy: 'ines', state: BulkJob::STATE_RUNNING, action: 'b')->getId();

		$written = new DateTime('2026-12-01 09:00:00');
		$this->member(jobId: $job, uuid: 'o-1', outcome: BulkJobMember::OUTCOME_APPLIED, appliedAt: $written);
		$this->member(jobId: $job, uuid: 'o-2', outcome: BulkJobMember::OUTCOME_SKIPPED);
		$this->member(jobId: $other, uuid: 'x-1', outcome: BulkJobMember::OUTCOME_APPLIED, appliedAt: $written);
		$this->member(jobId: $job, uuid: 'o-3', outcome: BulkJobMember::OUTCOME_APPLIED, appliedAt: $written);
		$this->member(jobId: $job, uuid: 'o-4', outcome: BulkJobMember::OUTCOME_REFUSED);

		$uuids = static fn (array $members): array => array_map(
			static fn (BulkJobMember $member): string => (string) $member->getObjectUuid(),
			$members
		);

		$this->assertSame(['o-1', 'o-2', 'o-3', 'o-4'], $uuids($this->members->findByJob(jobId: $job)));
		$this->assertSame(
			['o-1', 'o-3'],
			$uuids($this->members->findByJob(jobId: $job, filter: new OutcomeFilter(outcome: BulkJobMember::OUTCOME_APPLIED)))
		);
		$this->assertSame(
			['o-2', 'o-3'],
			$uuids($this->members->findByJob(jobId: $job, filter: new OutcomeFilter(page: new QueryPage(limit: 2, offset: 1))))
		);

		$this->assertSame(['o-1', 'o-3'], $this->members->findWrittenUuidsByJob(jobId: $job));
		$this->assertSame(['o-1', 'o-2', 'o-3', 'o-4'], $this->sortedList($this->members->findUuidsByJob(jobId: $job)));
		$this->assertSame(
			[BulkJobMember::OUTCOME_APPLIED => 2, BulkJobMember::OUTCOME_REFUSED => 1, BulkJobMember::OUTCOME_SKIPPED => 1],
			$this->sorted($this->members->countByOutcome(jobId: $job))
		);

		$this->assertSame('x-1', $this->members->findByJobAndObject(jobId: $other, objectUuid: 'x-1')?->getObjectUuid());
		$this->assertNull($this->members->findByJobAndObject(jobId: $job, objectUuid: 'x-1'));
	}//end testMembersOfAJob()

	/**
	 * The pending batch is the unwritten members after the cursor, capped; the walked count stops at the cursor.
	 *
	 * @return void
	 */
	public function testPendingBatchAndWalkedCount(): void {
		$job = (int) $this->job(startedBy: 'ines', state: BulkJob::STATE_RUNNING, action: 'a')->getId();

		$ids = [];
		foreach (['p-1', 'p-2', 'p-3', 'p-4', 'p-5'] as $uuid) {
			$ids[$uuid] = (int) $this->member(jobId: $job, uuid: $uuid, outcome: BulkJobMember::OUTCOME_APPLIED)->getId();
		}

		$second = $this->members->findByJobAndObject(jobId: $job, objectUuid: 'p-3');
		$second->setAppliedAt(new DateTime('2026-12-01 09:00:00'));
		$this->members->save(member: $second);

		$batch = $this->members->findPendingBatch(jobId: $job, cursor: new IdCursor(afterId: $ids['p-1'], limit: 2));
		$this->assertSame(['p-2', 'p-4'], array_map(static fn (BulkJobMember $member): string => (string) $member->getObjectUuid(), $batch));

		$this->assertSame(3, $this->members->countWalked(jobId: $job, cursor: $ids['p-3']));
		$this->assertSame(0, $this->members->countWalked(jobId: $job + 100, cursor: $ids['p-5']));
	}//end testPendingBatchAndWalkedCount()

	/**
	 * A count map sorted by key, so the assertion does not depend on GROUP BY order.
	 *
	 * @param array<string, int> $counts The counts.
	 *
	 * @return array<string, int>
	 */
	private function sorted(array $counts): array {
		ksort($counts);
		return $counts;
	}//end sorted()

	/**
	 * A list sorted by value.
	 *
	 * @param string[] $values The values.
	 *
	 * @return string[]
	 */
	private function sortedList(array $values): array {
		sort($values);
		return $values;
	}//end sortedList()
}//end class
