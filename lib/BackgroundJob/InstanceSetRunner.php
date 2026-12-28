<?php

/**
 * InstanceSetRunner: serialises or loads an instance set off the request.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\Support\InstanceSetRun;
use OCA\OpenRegister\Service\Import\InstanceSetActor;
use OCA\OpenRegister\Service\Import\InstanceSetJobs;
use OCP\BackgroundJob\QueuedJob;
use OCP\IUser;
use Psr\Log\LoggerInterface;

/**
 * Runs one instance set bulk job as the administrator who started it, so the
 * serialisation reads only what they may read and the load is written as them.
 *
 * @psalm-suppress UnusedClass Enqueued by InstanceSetJobs.
 */
class InstanceSetRunner extends QueuedJob {

	/**
	 * Runs the job.
	 *
	 * @var InstanceSetJobs
	 */
	private readonly InstanceSetJobs $jobs;

	/**
	 * Finds the starting administrator and signs the job in as them.
	 *
	 * @var InstanceSetActor
	 */
	private readonly InstanceSetActor $actor;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param JobRuntime     $runtime The job runtime: scheduler clock and run log.
	 * @param InstanceSetRun $run     The job it runs and the administrator it signs in as.
	 */
	public function __construct(
		JobRuntime $runtime,
		InstanceSetRun $run,
	) {
		$this->jobs = $run->jobs;
		$this->actor = $run->actor;
		$this->logger = $runtime->logger;
		parent::__construct(time: $runtime->time);

	}//end __construct()

	/**
	 * Run the job named by the argument.
	 *
	 * @param array<string, mixed> $argument Job arguments: job_id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	#[\Override]
	protected function run($argument): void {
		$job = $this->runnableJob(argument: $argument);
		if ($job === null) {
			return;
		}

		$user = $this->actor->userManager->get((string)$job['startedBy']);
		if ($user === null) {
			$this->jobs->fail(id: (int)$argument['job_id'], reason: 'The administrator who started this job no longer exists.');
			return;
		}

		$this->runAs(job: $job, user: $user);
	}//end run()

	/**
	 * The job the argument names, when it is still running; null, logged, when it names none or is gone.
	 *
	 * @param array<string, mixed> $argument Job arguments: job_id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	private function runnableJob(mixed $argument): ?array {
		$jobId = ($argument['job_id'] ?? null);
		if ($jobId === null) {
			$this->logger->error(message: '[InstanceSetRunner] Missing job_id argument');
			return null;
		}

		$job = $this->jobs->runnable(id: (int)$jobId);
		if ($job === null) {
			$this->logger->warning(message: '[InstanceSetRunner] Job '.(string)$jobId.' is gone or not running');
		}

		return $job;
	}//end runnableJob()

	/**
	 * Run the job as the administrator who started it, signing them out again afterwards.
	 *
	 * @param array<string, mixed> $job  The job.
	 * @param IUser                $user The administrator who started it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	private function runAs(array $job, IUser $user): void {
		$this->actor->userSession->setUser($user);
		try {
			$this->jobs->run(job: $job);
		} finally {
			$this->actor->userSession->setUser(null);
		}
	}//end runAs()
}//end class
