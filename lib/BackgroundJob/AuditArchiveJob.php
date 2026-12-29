<?php

/**
 * AuditArchiveJob - moves old audit rows to the archive once a day
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Audit\AuditArchiveMover;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs the archive mover daily at a quiet moment; off until `audit.archiveAfter` is set.
 */
class AuditArchiveJob extends TimedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory      $time   The clock.
	 * @param AuditArchiveMover $mover  Moves the rows.
	 * @param LoggerInterface   $logger Logs a failed run.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly AuditArchiveMover $mover,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: 86400);
		$this->setTimeSensitivity(sensitivity: IJob::TIME_INSENSITIVE);
		$this->setAllowParallelRuns(allow: false);
	}//end __construct()

	/**
	 * Move the rows that are old enough; a failed batch rolls back and the next run tries again.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's.
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	#[\Override]
	protected function run($argument): void {
		try {
			$moved = $this->mover->run(now: new DateTimeImmutable());
			if ($moved > 0) {
				$this->logger->info(message: '[AuditArchiveJob] Archived ' . $moved . ' audit rows.');
			}
		} catch (Throwable $failure) {
			$this->logger->error(
				message: '[AuditArchiveJob] Archiving audit rows failed: ' . $failure->getMessage(),
				context: ['exception' => $failure]
			);
		}
	}//end run()
}//end class
