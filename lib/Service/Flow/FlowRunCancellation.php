<?php

/**
 * Cancel a run that has not finished: a queued run, or one suspended between steps or slices.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A backfill that runs in slices can be suspended for hours between them. An
 * operator who wants it gone ends it here: the run is stopped with who stopped
 * it, it is not resumed, and the run's terminal event fires as for any other
 * end, so whatever a run settles on its end (an incremental cursor proposal,
 * for one) is dropped rather than applied.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;

/**
 * Stops a queued or suspended run on an operator's request, or a running run
 * whose process is gone: one nothing has touched for the stale window.
 *
 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
 */
final class FlowRunCancellation {

	/**
	 * The statuses a run can be cancelled from.
	 */
	public const CANCELLABLE = [FlowRun::STATUS_QUEUED, FlowRun::STATUS_SUSPENDED];

	/**
	 * Constructor.
	 *
	 * @param FlowRunMapperInterface $mapper      The run rows.
	 * @param int                    $goneMinutes A running run untouched this long has no live process;
	 *                                            0 or less never cancels a running run.
	 */
	public function __construct(
		private readonly FlowRunMapperInterface $mapper,
		private readonly int $goneMinutes=0
	) {
	}//end __construct()

	/**
	 * Stop the run, or answer null when it cannot be cancelled.
	 *
	 * A walk writes its run at every step it commits, so a running run nothing has
	 * touched for the stale window lost its process (a fatal, an out-of-memory, a
	 * restart) and would otherwise read `running` until the reaper's longer window.
	 *
	 * @param FlowRun $run   The run.
	 * @param string  $actor Who cancels it.
	 *
	 * @return FlowRun|null The stopped run, or null when it cannot be cancelled.
	 *
	 * @spec openspec/changes/flow-run-list-and-gone-runs/specs/flow-stale-runs/spec.md
	 */
	public function cancel(FlowRun $run, string $actor): ?FlowRun {
		$error = sprintf('Cancelled by %s.', $actor);
		if ($this->isGone(run: $run) === true) {
			$error = sprintf(
				'Cancelled by %s: nothing had touched this running run for over %d minutes, so its process was gone.',
				$actor,
				$this->goneMinutes
			);
		} else if (in_array((string)$run->getStatus(), self::CANCELLABLE, true) === false) {
			return null;
		}

		return $this->stopped(run: $run, error: $error);
	}//end cancel()

	/**
	 * Stop a run with a reason and store it.
	 *
	 * @param FlowRun $run   The run.
	 * @param string  $error Why it stopped.
	 *
	 * @return FlowRun The stored run.
	 */
	private function stopped(FlowRun $run, string $error): FlowRun {
		$run->setStatus(FlowRun::STATUS_STOPPED);
		$run->setError($error);
		$run->setResumeAt(null);
		$run->setUpdated(new DateTime());

		return $this->mapper->update($run);
	}//end stopped()

	/**
	 * Whether the run reads `running` but nothing has touched it for the stale window.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return bool
	 */
	private function isGone(FlowRun $run): bool {
		$updated = $run->getUpdated();
		if ((string)$run->getStatus() !== FlowRun::STATUS_RUNNING || $this->goneMinutes <= 0 || $updated === null) {
			return false;
		}

		return $updated < new DateTime(sprintf('-%d minutes', $this->goneMinutes));
	}//end isGone()
}//end class
