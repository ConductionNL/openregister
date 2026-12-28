<?php

/**
 * ExpiredDeletionPurgeJob: the daily purge of soft-deleted objects whose recovery window ran out.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Deletion\ExpiredDeletionPurge;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Runs the purge once a day and logs how many rows went and which stayed.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
 */
class ExpiredDeletionPurgeJob extends TimedJob {

	/**
	 * How many refused rows the log line names; `kept` carries the full count.
	 *
	 * @var integer
	 */
	public const LOGGED_REFUSALS = 10;
	/**
	 * Constructor.
	 *
	 * @param ITimeFactory         $time   The clock.
	 * @param ExpiredDeletionPurge $purge  The purge.
	 * @param LoggerInterface      $logger Where the run's outcome goes.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly ExpiredDeletionPurge $purge,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);

		$this->setInterval(seconds: 86400);
		$this->setTimeSensitivity(sensitivity: IJob::TIME_INSENSITIVE);
		$this->setAllowParallelRuns(allow: false);
	}//end __construct()

	/**
	 * Purge every due row of the bin.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
	 */
	#[\Override]
	protected function run($argument): void {
		$report = $this->purge->sweep(now: new DateTimeImmutable('@' . $this->time->getTime()));
		$this->logger->info(
			'[ExpiredDeletionPurgeJob] purged {purged} expired soft-deleted object(s), kept {kept} refused',
			[
				'purged' => $report['purged'],
				'kept' => count($report['refused']),
				'refused' => array_slice($report['refused'], 0, self::LOGGED_REFUSALS, true),
			]
		);
	}//end run()
}//end class
