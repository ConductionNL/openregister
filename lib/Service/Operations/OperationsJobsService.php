<?php

/**
 * OperationsJobsService: the run history, run now, and the schedule.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Operations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/operations-console/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Operations;

use DateTime;
use OCA\OpenRegister\BackgroundJob\ConfigurationJobHandlesInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\SearchJobHandlesInterface;
use OCA\OpenRegister\Db\JobRun;
use OCA\OpenRegister\Db\JobRunFilter as RunQuery;
use OCA\OpenRegister\Db\JobRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Exception\JobRunRefusedException;
use Throwable;

/**
 * What the console does to jobs, as opposed to what it reads about them.
 *
 * Three acts live here: listing the run history with its filters, starting a
 * job by hand, and administering a recurring job's schedule. They are together
 * because they share one invariant, which is the interesting part of D-2: a
 * job already running is never started a second time, and the refusal names
 * the run that holds it, so the administrator learns "it is already going" and
 * not merely "no".
 *
 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
 */
class OperationsJobsService implements OperationsJobsServiceInterface {

	/**
	 * The maintenance actions the console may start, by their own names.
	 *
	 * Run now takes a job class from the browser, and a class name from the
	 * browser that is instantiated is a remote code path. So the maintenance
	 * actions are named here, and anything else must already be registered on
	 * the instance's job list before it can be started.
	 *
	 * @var array<string, string>
	 */
	public const MAINTENANCE_ACTIONS = [
		'search-index-rebuild' => SearchJobHandlesInterface::SEARCH_INDEX_REBUILD,
		'cache-clear-and-warm' => ConfigurationJobHandlesInterface::CACHE_CLEAR_AND_WARM,
		'consistency-check' => ConfigurationJobHandlesInterface::CONSISTENCY_CHECK,
	];

	/**
	 * Constructor.
	 *
	 * @param JobRunMapperInterface    $runs      The run log.
	 * @param JobScheduleService       $schedules The administered schedules.
	 * @param JobAlertService          $alerts    The failure threshold.
	 * @param OperationsRunNowServices $runNow    The job list, the container and the recorder.
	 */
	public function __construct(
		private readonly JobRunMapperInterface $runs,
		private readonly JobScheduleService $schedules,
		private readonly JobAlertService $alerts,
		private readonly OperationsRunNowServices $runNow,
	) {
	}//end __construct()

	/**
	 * The run history, filtered by job, outcome and period.
	 *
	 * @param JobRunFilter $filter The job, outcome and period to narrow to.
	 * @param ListQuery    $page   How many rows to return, and where to start.
	 *
	 * @return array<string, mixed> The rows, and how many there are.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	#[\Override]
	public function runs(
		JobRunFilter $filter = new JobRunFilter(),
		ListQuery $page = new ListQuery(limit: JobRunMapperInterface::DEFAULT_LIMIT, offset: 0),
	): array {
		return $this->runPage(filter: $filter, page: $page);

	}//end runs()

	/**
	 * One page of the run history (value-object form of runs()).
	 *
	 * @param JobRunFilter $filter The job, outcome and period to narrow to.
	 * @param ListQuery    $page   The limit and offset of the page.
	 *
	 * @return array<string, mixed> The rows, and how many there are.
	 */
	private function runPage(JobRunFilter $filter, ListQuery $page): array {
		$query = new RunQuery(jobClass: $filter->jobClass, outcome: $filter->outcome, since: $this->since(filter: $filter));
		$rows  = $this->runs->findRecent(filter: $query, limit: $page->limit, offset: ($page->offset ?? 0));

		return [
			'results' => $this->serialised(rows: $rows),
			'total' => $this->runs->countRecent(jobClass: $query->jobClass, outcome: $query->outcome, since: $query->since),
			'filters' => ['job' => $filter->jobClass, 'outcome' => $filter->outcome, 'windowHours' => $filter->windowHours],
		];

	}//end runPage()

	/**
	 * Start a job by hand, once.
	 *
	 * @param string $jobClass The job class, or a maintenance action slug.
	 * @param string $actor    The uid asking for it.
	 *
	 * @return array<string, mixed> The run that was started.
	 *
	 * @throws JobRunRefusedException When the job is unknown, or already running.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
	 */
	#[\Override]
	public function runNow(string $jobClass, string $actor): array {
		$class = (self::MAINTENANCE_ACTIONS[$jobClass] ?? $jobClass);

		$this->refuseUnknownJob(jobClass: $jobClass, class: $class);
		$this->refuseWhileRunning(class: $class);
		$this->startByHand(class: $class, actor: $actor);

		$started = $this->runs->findRecent(filter: new RunQuery(jobClass: $class), limit: 1);

		return [
			'job' => $class,
			'started' => true,
			'run' => ($started[0] ?? null)?->jsonSerialize(),
		];

	}//end runNow()

	/**
	 * Refuse a job this instance does not have.
	 *
	 * @param string $jobClass The job class or slug as asked for, so the refusal names it.
	 * @param string $class    The job class it resolves to.
	 *
	 * @return void
	 *
	 * @throws JobRunRefusedException When the job is unknown.
	 */
	private function refuseUnknownJob(string $jobClass, string $class): void {
		if ($this->mayBeStarted(class: $class) === false) {
			throw new JobRunRefusedException(
				message: 'There is no job called "'.$jobClass.'" on this instance.',
				reason: 'unknown-job'
			);
		}

	}//end refuseUnknownJob()

	/**
	 * Refuse a job that is already running, naming the run that holds it.
	 *
	 * @param string $class The job class.
	 *
	 * @return void
	 *
	 * @throws JobRunRefusedException When a run of the job is still open.
	 */
	private function refuseWhileRunning(string $class): void {
		$holding = $this->runs->findRunning(jobClass: $class);

		if ($holding === null) {
			return;
		}

		// D-2: naming the run is the difference between a refusal an
		// administrator can act on and one they retry until it sticks.
		throw new JobRunRefusedException(
			message: 'This job is already running. It started at '
				.((string)$holding->getStarted()?->format(DateTime::ATOM)).'.',
			reason: 'already-running',
			details: self::holdingRunDetails(holding: $holding)
		);

	}//end refuseWhileRunning()

	/**
	 * What a refusal tells about the run that is still open.
	 *
	 * @param JobRun $holding The open run.
	 *
	 * @return array<string, mixed> The run's id, start, cause and actor.
	 */
	private static function holdingRunDetails(JobRun $holding): array {
		return [
			'runId' => $holding->getId(),
			'startedAt' => $holding->getStarted()?->format(DateTime::ATOM),
			'cause' => $holding->getCause(),
			'actor' => $holding->getActor(),
		];

	}//end holdingRunDetails()

	/**
	 * Start the job once, recorded as a manual run by this actor.
	 *
	 * @param string $class The job class.
	 * @param string $actor The uid asking for it.
	 *
	 * @return void
	 */
	private function startByHand(string $class, string $actor): void {
		$job = $this->resolve(class: $class);

		$this->runNow->recorder->around(
			start: new JobRunStart(jobClass: $class, context: new JobRunContext(cause: JobRun::CAUSE_MANUAL, actor: $actor)),
			work: function () use ($job): void {
				$job->start($this->runNow->jobList);
			}
		);

	}//end startByHand()

	/**
	 * One job's schedule, with its last run and its next due time.
	 *
	 * @param string $jobClass The job class.
	 *
	 * @return array<string, mixed> The schedule.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-recurring-jobs-schedule-is-administered-and-failures-raise-an-alert-req-aoc-003
	 */
	#[\Override]
	public function schedule(string $jobClass): array {
		return $this->schedules->describe(
			jobClass: $jobClass,
			lastRun: $this->lastRunTimestamp(jobClass: $jobClass)
		);

	}//end schedule()

	/**
	 * Administer one job's schedule.
	 *
	 * @param string            $jobClass The job class.
	 * @param JobScheduleChange $change   What to change; a null part is left as it is.
	 *
	 * @return array<string, mixed> The schedule now in force.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-recurring-jobs-schedule-is-administered-and-failures-raise-an-alert-req-aoc-003
	 */
	#[\Override]
	public function administerSchedule(string $jobClass, JobScheduleChange $change): array {
		$this->schedules->administer(jobClass: $jobClass, change: $change);

		return $this->schedule(jobClass: $jobClass);

	}//end administerSchedule()

	/**
	 * Every job currently over the failure threshold.
	 *
	 * @param array<int, string> $jobClasses The jobs to look at.
	 *
	 * @return array<string, mixed> The alerts, and the threshold in force.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-recurring-jobs-schedule-is-administered-and-failures-raise-an-alert-req-aoc-003
	 */
	#[\Override]
	public function alerts(array $jobClasses): array {
		return [
			'settings' => $this->alerts->settings(),
			'alerts' => $this->alerts->alerts(jobClasses: $jobClasses),
		];

	}//end alerts()

	/**
	 * The rows as the console lists them.
	 *
	 * @param JobRun[] $rows The run rows.
	 *
	 * @return array<int, array<string, mixed>> The serialised rows.
	 */
	private function serialised(array $rows): array {
		return array_map(static fn (JobRun $run): array => $run->jsonSerialize(), $rows);

	}//end serialised()

	/**
	 * The start of the filter's period, or null when it has none.
	 *
	 * @param JobRunFilter $filter The job, outcome and period to narrow to.
	 *
	 * @return DateTime|null The moment the period starts.
	 */
	private function since(JobRunFilter $filter): ?DateTime {
		if ($filter->windowHours === null || $filter->windowHours <= 0) {
			return null;
		}

		return new DateTime('-'.$filter->windowHours.' hours');

	}//end since()

	/**
	 * The unix time of a job's last run, 0 when it never ran.
	 *
	 * @param string $jobClass The job class.
	 *
	 * @return int The timestamp.
	 */
	private function lastRunTimestamp(string $jobClass): int {
		$rows = $this->runs->findRecent(filter: new RunQuery(jobClass: $jobClass), limit: 1);

		if ($rows === []) {
			return 0;
		}

		return (int)($rows[0]->getStarted()?->getTimestamp() ?? 0);

	}//end lastRunTimestamp()

	/**
	 * May this class be started from the console at all.
	 *
	 * @param string $class The job class.
	 *
	 * @return bool True when it is a maintenance action or a registered job.
	 */
	private function mayBeStarted(string $class): bool {
		if (in_array($class, self::MAINTENANCE_ACTIONS, true) === true) {
			return true;
		}

		try {
			// A registered recurring job carries no argument, which is the
			// case run now serves; a queued job with an argument was asked for
			// by something that already decided it should happen.
			return $this->runNow->jobList->has($class, null);
		} catch (Throwable $exception) {
			return false;
		}

	}//end mayBeStarted()

	/**
	 * Build the job.
	 *
	 * @param string $class The job class.
	 *
	 * @return \OCP\BackgroundJob\IJob The job.
	 *
	 * @throws JobRunRefusedException When it cannot be built.
	 */
	private function resolve(string $class): \OCP\BackgroundJob\IJob {
		try {
			$job = $this->runNow->container->get($class);
		} catch (Throwable $exception) {
			throw new JobRunRefusedException(
				message: 'This job could not be built: '.$exception->getMessage(),
				reason: 'unresolvable'
			);
		}

		if (($job instanceof \OCP\BackgroundJob\IJob) === false) {
			throw new JobRunRefusedException(
				message: 'The class "'.$class.'" is not a background job.',
				reason: 'not-a-job'
			);
		}

		return $job;

	}//end resolve()
}//end class
