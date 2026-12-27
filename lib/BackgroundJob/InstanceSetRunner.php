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

use OCA\OpenRegister\Service\Import\InstanceSetJobs;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Runs one instance set bulk job as the administrator who started it, so the
 * serialisation reads only what they may read and the load is written as them.
 *
 * @psalm-suppress UnusedClass Enqueued by InstanceSetJobs.
 */
class InstanceSetRunner extends QueuedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory           $time        Time factory.
	 * @param InstanceSetJobs        $jobs        Runs the job.
	 * @param IUserManager           $userManager Finds the starting administrator.
	 * @param IUserSession           $userSession The session the job acts in.
	 * @param LoggerInterface        $logger      Logger.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly InstanceSetJobs $jobs,
		private readonly IUserManager $userManager,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);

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
		$jobId = ($argument['job_id'] ?? null);
		if ($jobId === null) {
			$this->logger->error(message: '[InstanceSetRunner] Missing job_id argument');
			return;
		}

		$job = $this->jobs->runnable(id: (int)$jobId);
		if ($job === null) {
			$this->logger->warning(message: '[InstanceSetRunner] Job '.(string)$jobId.' is gone or not running');
			return;
		}

		$this->runAsStarter(jobId: (int)$jobId, job: $job);
	}//end run()

	/**
	 * Run the job as the administrator who started it, or fail it when that
	 * user no longer exists.
	 *
	 * @param int                  $jobId The job id.
	 * @param array<string, mixed> $job   The runnable job.
	 *
	 * @return void
	 */
	private function runAsStarter(int $jobId, array $job): void {
		$user = $this->userManager->get((string)$job['startedBy']);
		if ($user === null) {
			$this->jobs->fail(id: $jobId, reason: 'The administrator who started this job no longer exists.');
			return;
		}

		$this->userSession->setUser($user);
		try {
			$this->jobs->run(job: $job);
		} finally {
			$this->userSession->setUser(null);
		}
	}//end runAsStarter()
}//end class
