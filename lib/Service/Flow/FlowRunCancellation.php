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
 * Stops a queued or suspended run on an operator's request.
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
	 * @param FlowRunMapperInterface $mapper The run rows.
	 */
	public function __construct(private readonly FlowRunMapperInterface $mapper) {
	}//end __construct()

	/**
	 * Stop the run, or answer null when it is not queued or suspended.
	 *
	 * @param FlowRun $run   The run.
	 * @param string  $actor Who cancels it.
	 *
	 * @return FlowRun|null The stopped run, or null when it cannot be cancelled.
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
	 */
	public function cancel(FlowRun $run, string $actor): ?FlowRun {
		if (in_array((string)$run->getStatus(), self::CANCELLABLE, true) === false) {
			return null;
		}

		$run->setStatus(FlowRun::STATUS_STOPPED);
		$run->setError(sprintf('Cancelled by %s.', $actor));
		$run->setResumeAt(null);
		$run->setUpdated(new DateTime());

		return $this->mapper->update($run);
	}//end cancel()
}//end class
