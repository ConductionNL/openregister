<?php

/**
 * OperationsRunNowServices: the collaborators that start a job by hand.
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

use OCA\OpenRegister\Kernel\Contracts\JobRunStart;
use OCA\OpenRegister\Kernel\Contracts\JobRunContext;
use OCA\OpenRegister\Db\JobRun;
use OCA\OpenRegister\Exception\JobRunRefusedException;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\IJobList;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * The job list, the container that builds a job, and the recorder that records the run-now.
 *
 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
 */
final readonly class OperationsRunNowServices {

	/**
	 * Bundle the collaborators.
	 *
	 * @param IJobList           $jobList   Nextcloud's registered jobs.
	 * @param ContainerInterface $container Resolves a job class to a job.
	 * @param JobRunRecorder     $recorder  Records the run-now, with its cause.
	 */
	public function __construct(
		public IJobList $jobList,
		public ContainerInterface $container,
		public JobRunRecorder $recorder,
	) {
	}//end __construct()

	/**
	 * Whether the class is a registered job without an argument, the case run now serves.
	 *
	 * A queued job with an argument was asked for by something that already
	 * decided it should happen.
	 *
	 * @param string $class The job class.
	 *
	 * @return bool True when the job list has it; false when it has not or cannot say.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
	 */
	public function isRegistered(string $class): bool {
		try {
			return $this->jobList->has($class, null);
		} catch (Throwable $exception) {
			return false;
		}
	}//end isRegistered()

	/**
	 * Start the job once, recorded as a manual run by this actor.
	 *
	 * @param string $class The job class.
	 * @param string $actor The uid asking for it.
	 *
	 * @return void
	 *
	 * @throws JobRunRefusedException When the job cannot be built or is not a background job.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
	 */
	public function startByHand(string $class, string $actor): void {
		$job = $this->resolve(class: $class);

		$this->recorder->around(
			start: new JobRunStart(jobClass: $class, context: new JobRunContext(cause: JobRun::CAUSE_MANUAL, actor: $actor)),
			work: function () use ($job): void {
				$job->start($this->jobList);
			}
		);
	}//end startByHand()

	/**
	 * Build the job.
	 *
	 * @param string $class The job class.
	 *
	 * @return IJob The job.
	 *
	 * @throws JobRunRefusedException When it cannot be built.
	 */
	private function resolve(string $class): IJob {
		$job = $this->build(class: $class);
		if (($job instanceof IJob) === false) {
			throw new JobRunRefusedException(
				message: 'The class "'.$class.'" is not a background job.',
				reason: 'not-a-job'
			);
		}

		return $job;
	}//end resolve()

	/**
	 * Ask the container for the class.
	 *
	 * @param string $class The job class.
	 *
	 * @return mixed What the container built; not yet known to be a job.
	 *
	 * @throws JobRunRefusedException When the container cannot build it.
	 */
	private function build(string $class): mixed {
		try {
			return $this->container->get($class);
		} catch (Throwable $exception) {
			throw new JobRunRefusedException(
				message: 'This job could not be built: '.$exception->getMessage(),
				reason: 'unresolvable'
			);
		}
	}//end build()
}//end class
