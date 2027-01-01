<?php

/**
 * The job run mapper against the table the app's migrations create.
 *
 * The operations services mock this mapper, so its queries never ran as SQL in
 * a unit test. These tests run them on the migrated `openregister_job_runs`
 * table: recent runs newest first and narrowed by class, outcome and period,
 * the matching count, the running run of a class, failures since a moment,
 * pruning before a moment and renaming a job class.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\JobRun;
use OCA\OpenRegister\Db\JobRunFilter;
use OCA\OpenRegister\Db\JobRunMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\JobRunMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\JobRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\JobRunFilter::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class JobRunMapperMigratedTest extends TestCase {

	private JobRunMapper $mapper;

	protected function setUp(): void {
		$database     = new MigratedSqliteDatabase($this, ['openregister_job_runs']);
		$this->mapper = new JobRunMapper(db: $database->idbConnection());

		// Message is the label the assertions read; stored out of start order.
		$rows = [
			['r-2', 'Job\\Sync', JobRun::OUTCOME_FAILED, '2026-12-02 09:00:00'],
			['r-1', 'Job\\Sync', JobRun::OUTCOME_COMPLETED, '2026-12-01 09:00:00'],
			['r-4', 'Job\\Sync', JobRun::OUTCOME_RUNNING, '2026-12-04 09:00:00'],
			['r-3', 'Job\\Index', JobRun::OUTCOME_FAILED, '2026-12-03 09:00:00'],
			['r-5', 'Job\\Sync', JobRun::OUTCOME_FAILED, '2026-12-05 09:00:00'],
		];
		foreach ($rows as [$message, $class, $outcome, $started]) {
			$run = new JobRun();
			$run->setJobClass($class);
			$run->setOutcome($outcome);
			$run->setStarted(new DateTime($started));
			$run->setMessage($message);
			$run->setCause(JobRun::CAUSE_SCHEDULE);
			$this->mapper->insert($run);
		}
	}//end setUp()

	/**
	 * The labels of the given runs, in the order they came back.
	 *
	 * @param JobRun[] $runs The runs.
	 *
	 * @return string[]
	 */
	private static function labels(array $runs): array {
		return array_map(static fn (JobRun $run): string => (string) $run->getMessage(), $runs);
	}//end labels()

	/**
	 * Recent runs come back newest first, paged and narrowed.
	 *
	 * @return void
	 */
	public function testFindRecentNewestFirstAndNarrowed(): void {
		$this->assertSame(['r-5', 'r-4', 'r-3', 'r-2', 'r-1'], self::labels($this->mapper->findPage(new JobRunFilter(), new ListQuery(limit: JobRunMapper::DEFAULT_LIMIT, offset: 0))));
		$this->assertSame(['r-4', 'r-3'], self::labels($this->mapper->findPage(new JobRunFilter(), new ListQuery(limit: 2, offset: 1))));
		$this->assertSame(
			['r-5', 'r-2'],
			self::labels($this->mapper->findPage(new JobRunFilter(jobClass: 'Job\\Sync', outcome: JobRun::OUTCOME_FAILED), new ListQuery(limit: JobRunMapper::DEFAULT_LIMIT, offset: 0)))
		);
		$this->assertSame(
			['r-4', 'r-3', 'r-2'],
			self::labels(
				$this->mapper->findPage(
					filter: new JobRunFilter(since: new DateTime('2026-12-02 00:00:00'), until: new DateTime('2026-12-04 12:00:00')),
					query: new ListQuery(limit: 10)
				)
			)
		);
		$this->assertSame(['r-5', 'r-4', 'r-3', 'r-2', 'r-1'], self::labels($this->mapper->findPage(new JobRunFilter(jobClass: ''), new ListQuery(limit: JobRunMapper::DEFAULT_LIMIT, offset: 0))));
	}//end testFindRecentNewestFirstAndNarrowed()

	/**
	 * The count follows the same narrowing.
	 *
	 * @return void
	 */
	public function testCountRecent(): void {
		$this->assertSame(5, $this->mapper->countMatching(new JobRunFilter()));
		$this->assertSame(4, $this->mapper->countMatching(new JobRunFilter(jobClass: 'Job\\Sync')));
		$this->assertSame(3, $this->mapper->countMatching(new JobRunFilter(outcome: JobRun::OUTCOME_FAILED)));
		$this->assertSame(2, $this->mapper->countMatching(new JobRunFilter(since: new DateTime('2026-12-04 00:00:00'))));
		$this->assertSame(2, $this->mapper->countMatching(new JobRunFilter(until: new DateTime('2026-12-02 09:00:00'))));
	}//end testCountRecent()

	/**
	 * The running run of a class, failures since a moment (inclusive) oldest first.
	 *
	 * @return void
	 */
	public function testRunningAndFailuresSince(): void {
		$this->assertSame('r-4', $this->mapper->findRunning(jobClass: 'Job\\Sync')?->getMessage());
		$this->assertNull($this->mapper->findRunning(jobClass: 'Job\\Index'));

		$this->assertSame(['r-2', 'r-5'], self::labels($this->mapper->failuresSince(jobClass: 'Job\\Sync', since: new DateTime('2026-12-02 09:00:00'))));
		$this->assertSame(['r-5'], self::labels($this->mapper->failuresSince(jobClass: 'Job\\Sync', since: new DateTime('2026-12-02 09:00:01'))));
	}//end testRunningAndFailuresSince()

	/**
	 * Pruning removes the runs started before the moment, not one started at it; renaming moves a class's runs.
	 *
	 * @return void
	 */
	public function testPruneAndRename(): void {
		$this->assertSame(2, $this->mapper->pruneBefore(before: new DateTime('2026-12-03 09:00:00')));
		$this->assertSame(['r-5', 'r-4', 'r-3'], self::labels($this->mapper->findPage(new JobRunFilter(), new ListQuery(limit: JobRunMapper::DEFAULT_LIMIT, offset: 0))));

		$this->assertSame(2, $this->mapper->renameJobClass(from: 'Job\\Sync', to: 'Job\\Renamed'));
		$this->assertSame(2, $this->mapper->countMatching(new JobRunFilter(jobClass: 'Job\\Renamed')));
		$this->assertSame(0, $this->mapper->countMatching(new JobRunFilter(jobClass: 'Job\\Sync')));
	}//end testPruneAndRename()
}//end class
