<?php

/**
 * ManualJobStart: the refusals and the start of a run asked for by hand.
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
use OCA\OpenRegister\Db\JobRun;
use OCA\OpenRegister\Db\JobRunMapperInterface;
use OCA\OpenRegister\Exception\JobRunRefusedException;
use Throwable;

/**
 * Refuses a run-now of a job that is unknown or already running, and starts one by hand.
 *
 * Split out of OperationsJobsService::runNow(), which reads the started run back.
 *
 * @spec openspec/specs/operations-console/spec.md
 */
final class ManualJobStart {

	/**
	 * Constructor.
	 *
	 * @param JobRunMapperInterface    $runs   The run rows: which run holds the job.
	 * @param OperationsRunNowServices $runNow The job list, the container and the run recorder.
	 */
	public function __construct(
		private readonly JobRunMapperInterface $runs,
		private readonly OperationsRunNowServices $runNow,
	) {
	}//end __construct()

	/**
	 * Refuse a job that is not on this instance, or that is running now.
	 *
	 * @param string $jobClass The job as the caller named it.
	 * @param string $class    The job class it resolves to.
	 *
	 * @return void
	 *
	 * @throws JobRunRefusedException When the job is unknown, or already running.
	 *
	 * @spec openspec/specs/operations-console/spec.md
	 */
	public function refuse(string $jobClass, string $class): void {
		$this->refuseUnknownJob(jobClass: $jobClass, class: $class);
		$this->refuseWhileRunning(class: $class);
	}//end refuse()

	/**
	 * Start the job now, recorded as a manual run by the actor.
	 *
	 * @param string $class The job class.
	 * @param string $actor Who asked.
	 *
	 * @return void
	 *
	 * @throws JobRunRefusedException When the job cannot be built, or is no background job.
	 *
	 * @spec openspec/specs/operations-console/spec.md
	 */
	public function start(string $class, string $actor): void {
		$this->startByHand(class: $class, actor: $actor);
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

		$this->runNow->recorder->around(
			start: new JobRunStart(jobClass: $class, context: new JobRunContext(cause: JobRun::CAUSE_MANUAL, actor: $actor)),
			work: function () use ($job): void {
				$job->start($this->runNow->jobList);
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
		if (in_array($class, OperationsJobsService::MAINTENANCE_ACTIONS, true) === true) {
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

		return self::asJob(job: $job, class: $class);

	}//end resolve()

	/**
	 * The built service as a background job.
	 *
	 * @param mixed  $job   What the container built.
	 * @param string $class The job class, for the refusal.
	 *
	 * @return \OCP\BackgroundJob\IJob The job.
	 *
	 * @throws JobRunRefusedException When it is no background job.
	 */
	private static function asJob(mixed $job, string $class): \OCP\BackgroundJob\IJob {
		if (($job instanceof \OCP\BackgroundJob\IJob) === false) {
			throw new JobRunRefusedException(
				message: 'The class "'.$class.'" is not a background job.',
				reason: 'not-a-job'
			);
		}

		return $job;
	}//end asJob()
}//end class
