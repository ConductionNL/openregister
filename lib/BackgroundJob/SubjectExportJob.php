<?php

/**
 * SubjectExportJob — assembles one data subject's own export, off the request.
 *
 * D-4: assembling everything an instance holds about a person walks every
 * register, and a request that times out is a request nobody answers. The
 * subject asks, the row is recorded pending, and this job turns it into a
 * ready export with an expiry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  BackgroundJob
 * @package   OCA\OpenRegister\BackgroundJob
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Service\Gdpr\Export\SubjectExportAssemblerInterface;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Assembles a queued subject export.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
 */
class SubjectExportJob extends QueuedJob {
	/**
	 * Logger, taken from the JobRuntime.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Wire the job.
	 *
	 * @param JobRuntime $runtime The job runtime: scheduler clock and run log.
	 * @param SubjectExportAssemblerInterface $exports The assembler.
	 *
	 * @return void
	 */
	public function __construct(
		JobRuntime $runtime,
		private readonly SubjectExportAssemblerInterface $exports,
	) {
		$this->logger = $runtime->logger;
		parent::__construct(time: $runtime->time);

	}//end __construct()

	/**
	 * Assemble the export named in the argument.
	 *
	 * @param mixed $argument The job argument, carrying `uuid`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	#[\Override]
	protected function run($argument): void {
		$uuid = self::exportUuidOf(argument: $argument);
		if ($uuid === '') {
			$this->logger->warning(
				message: '[SubjectExportJob] Queued with no export uuid, so there is nothing to assemble'
			);
			return;
		}

		$this->assemble(uuid: $uuid);
	}//end run()

	/**
	 * Assemble one export; an exception past the service is logged, not thrown.
	 *
	 * The service records its own failure on the row. This catch keeps one bad
	 * export from taking the job runner down with it.
	 *
	 * @param string $uuid The export's uuid.
	 *
	 * @return void
	 */
	private function assemble(string $uuid): void {
		try {
			$this->exports->assemble(uuid: $uuid);
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[SubjectExportJob] The assembly threw past the service',
				context: ['uuid' => $uuid, 'error' => $e->getMessage()]
			);
		}
	}//end assemble()

	/**
	 * The export uuid a job was queued with; empty when it has none.
	 *
	 * @param mixed $argument The job arguments.
	 *
	 * @return string
	 */
	private static function exportUuidOf(mixed $argument): string {
		$uuid = '';
		if (is_array($argument) === true) {
			$uuid = trim((string)($argument['uuid'] ?? ''));
		}

		return $uuid;
	}//end exportUuidOf()
}//end class
