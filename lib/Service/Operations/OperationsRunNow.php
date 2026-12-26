<?php

/**
 * Starts a background job by hand, once, and refuses what must not start.
 *
 * Split out of {@see OperationsJobsService}: the service keeps the run history,
 * the schedules and the alerts; this class holds the run-now act with its
 * refusals (unknown job, already running, unbuildable job).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Operations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Operations;

use DateTime;
use OCA\OpenRegister\BackgroundJob\ConfigurationJobHandlesInterface;
use OCA\OpenRegister\Db\JobRun;
use OCA\OpenRegister\Db\JobRunFilter as RunQuery;
use OCA\OpenRegister\Db\JobRunMapperInterface;
use OCA\OpenRegister\Exception\JobRunRefusedException;
use OCA\OpenRegister\Kernel\Contracts\Search\SearchJobHandlesInterface;
use Throwable;

/**
 * The run-now act and its refusals.
 *
 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
 */
class OperationsRunNow {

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
	 * @param JobRunMapperInterface    $runs     The run log.
	 * @param OperationsRunNowServices $services The job list, the container and the recorder.
	 */
	public function __construct(
		private readonly JobRunMapperInterface $runs,
		private readonly OperationsRunNowServices $services,
	) {
	}//end __construct()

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
	public function start(string $jobClass, string $actor): array {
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

	}//end start()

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

		$this->services->recorder->around(
			start: new JobRunStart(jobClass: $class, context: new JobRunContext(cause: JobRun::CAUSE_MANUAL, actor: $actor)),
			work: function () use ($job): void {
				$job->start($this->services->jobList);
			}
		);

	}//end startByHand()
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
			return $this->services->jobList->has($class, null);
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
			$job = $this->services->container->get($class);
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
