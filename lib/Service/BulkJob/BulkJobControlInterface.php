<?php

/**
 * BulkJobControlInterface: steering a running bulk job.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BulkJob;

use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Exception\BulkJobRefusedException;

/**
 * Cancel, pause, resume and retry a bulk job.
 */
interface BulkJobControlInterface {

	/**
	 * Ask a running job to stop before its next object.
	 *
	 * @param BulkJob $job The job to cancel.
	 *
	 * @return BulkJob The job, cancelling or cancelled.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function cancel(BulkJob $job): BulkJob;

	/**
	 * Hold a running job where it stands, keeping its cursor.
	 *
	 * The batch already in flight finishes; the runner then reads a state
	 * that is not `running` and does not re-enqueue itself, which is what
	 * makes the pause hold rather than merely being recorded. Nothing is
	 * rolled back, so resuming carries on at the same member.
	 *
	 * A pause is not a cancel: the members that were never walked stay
	 * pending, and the job keeps its place in `ACTIVE_STATES`.
	 *
	 * @param BulkJob $job The running job.
	 *
	 * @return BulkJob The paused job.
	 *
	 * @throws BulkJobRefusedException When the job is not running.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
	 */
	public function pause(BulkJob $job): BulkJob;

	/**
	 * Set a paused job running again from the member it stopped at.
	 *
	 * The cursor is left alone on purpose: a resume continues, it does not
	 * restart, so an applied member is never walked twice. Re-enqueueing is
	 * the half that matters, because pausing took the job out of the queue by
	 * letting the runner fall through without adding itself back.
	 *
	 * @param BulkJob $job The paused job.
	 *
	 * @return BulkJob The running job.
	 *
	 * @throws BulkJobRefusedException When the job is not paused.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
	 */
	public function resume(BulkJob $job): BulkJob;

	/**
	 * Retry a job that stopped part way, without repeating a member.
	 *
	 * @param BulkJob $job The stopped job.
	 *
	 * @return BulkJob The running job.
	 *
	 * @throws BulkJobRefusedException When the job has nothing to retry.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function retry(BulkJob $job): BulkJob;
}//end interface
