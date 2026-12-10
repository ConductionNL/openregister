<?php

/**
 * OpenRegister Bulk Job Stall
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BulkJob;

use DateTime;
use DateTimeInterface;
use OCA\OpenRegister\Db\BulkJob;

/**
 * Whether a running bulk job has stopped moving: its worker died mid-run.
 *
 * Every batch saves the job, which stamps `updated`, so a running job whose
 * last save is older than STALLED_AFTER_SECONDS has no runner any more. Such a
 * job is in none of the stopped states, so without this it could never be
 * retried, and a cancel would wait for a handshake nobody completes
 * (#3975 finding 5).
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
final class BulkJobStall {

	/**
	 * How long a running job may go without a saved batch before it counts as
	 * stalled. A batch is 25 members by default; 15 minutes is far beyond any
	 * healthy batch and the background job interval.
	 *
	 * @var int
	 */
	public const STALLED_AFTER_SECONDS = 900;

	/**
	 * The moment to judge against.
	 *
	 * @var DateTimeInterface
	 */
	private readonly DateTimeInterface $now;

	/**
	 * Constructor.
	 *
	 * @param DateTimeInterface|null $now The moment to judge against; now when null.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function __construct(?DateTimeInterface $now = null) {
		$this->now = ($now ?? new DateTime());
	}//end __construct()

	/**
	 * Whether the job is running but has not saved a batch for too long.
	 *
	 * @param BulkJob $job The job.
	 *
	 * @return bool True when the job has stalled.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function isStalled(BulkJob $job): bool {
		$updated = $job->getUpdated();
		if ($job->getState() !== BulkJob::STATE_RUNNING || $updated === null) {
			return false;
		}

		return ($this->now->getTimestamp() - $updated->getTimestamp()) > self::STALLED_AFTER_SECONDS;
	}//end isStalled()
}//end class
