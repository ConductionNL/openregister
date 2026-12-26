<?php

/**
 * Fails the runs that waited in the queue past their cut-off.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-queue-fairness/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;


use DateTime;

/**
 * The queued-run expiry over the run mapper: reads the queued runs past the
 * cut-off and fails the ones still queued, one row at a time.
 *
 * Kept out of {@see FlowRunMapper} so the mapper stays a persistence class:
 * the mapper reads ({@see FlowRunWorkQueueInterface::queuedBefore()}) and
 * writes ({@see FlowRunWriterInterface::update()}), this class decides.
 *
 * @spec openspec/specs/flow-queue-fairness/spec.md
 */
final class FlowRunQueueExpirer implements FlowRunQueueExpirerInterface {
	/**
	 * Constructor.
	 *
	 * @param FlowRunMapperInterface $runs The run mapper that reads and writes the runs.
	 */
	public function __construct(
		private readonly FlowRunMapperInterface $runs,
	) {
	}//end __construct()

	/**
	 * Abandon runs that have waited in `queued` past their sell-by date.
	 *
	 * A queued run is an intention to do something NOW. Running a schedule tick
	 * from last Tuesday does not catch the flow up, it replays a decision
	 * against a world that has moved on — and a poll, a reminder or a sync that
	 * fires days late is usually worse than one that never fired, because
	 * nothing downstream expects it any more.
	 *
	 * FAILED rather than deleted, and failed one row at a time in capped
	 * batches rather than in a single sweeping statement. The status carries an
	 * explanation, the run stays visible on every surface that lists runs, and
	 * the existing retry endpoint turns it back into work if a person decides
	 * the tick still matters. That is the same call `reapStale()` makes for
	 * abandoned `running` rows, for the same reason: a cron job may say "this
	 * did not happen", never "this should happen anyway".
	 *
	 * This also unwedges the SCHEDULER. `hasActiveRun()` counts `queued`, so a
	 * starved run makes the singleton guard refuse every later tick of its own
	 * flow ({@see FlowScheduleService}) — one stuck run silently stops the
	 * whole schedule. Expiring it lets the next tick fire.
	 *
	 * @param FlowRunQueueExpiry $expiry The cut-off, the recorded reason and the batch cap.
	 *
	 * @return array<int, FlowRun> The runs that were expired.
	 *
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	#[\Override]
	public function expireQueuedBefore(FlowRunQueueExpiry $expiry): array {
		if ($expiry->limit < 1) {
			return [];
		}

		return $this->expireStillQueued(
			runs: $this->runs->queuedBefore(before: $expiry->before, limit: $expiry->limit),
			reason: $expiry->reason
		);
	}//end expireQueuedBefore()

	/**
	 * Fail every run of a list that is still queued, all at one moment.
	 *
	 * @param array<int, FlowRun> $runs   The queued runs read for expiry.
	 * @param string              $reason Written to each expired run's error.
	 *
	 * @return array<int, FlowRun> The runs that were expired.
	 */
	private function expireStillQueued(array $runs, string $reason): array {
		$expired = [];
		$now = new DateTime();

		foreach ($runs as $run) {
			// Re-checked rather than assumed: the row was read outside a
			// transaction and a worker pass may have started it since.
			if ($run->getStatus() !== FlowRun::STATUS_QUEUED) {
				continue;
			}

			$run->setStatus(FlowRun::STATUS_FAILED);
			$run->setError($reason);
			$run->setUpdated($now);
			$expired[] = $this->runs->update(entity: $run);
		}

		return $expired;
	}//end expireStillQueued()
}//end class
