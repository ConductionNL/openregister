<?php

/**
 * OpenRegister FlowRunQueueExpirer
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\FlowRun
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

namespace OCA\OpenRegister\Db\FlowRun;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowRunQueueExpiry;

/**
 * Abandons runs that have waited in `queued` past their sell-by date.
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
 * flow ({@see \OCA\OpenRegister\Service\Flow\FlowScheduleService}) — one
 * stuck run silently stops the whole schedule. Expiring it lets the next
 * tick fire.
 *
 * Split out of FlowRunMapper so the mapper stays within phpmd's coupling
 * limit; the mapper keeps the read ({@see FlowRunMapperInterface::queuedBefore()}).
 *
 * @spec openspec/specs/flow-queue-fairness/spec.md
 */
final class FlowRunQueueExpirer {
	/**
	 * Constructor.
	 *
	 * @param FlowRunMapperInterface $runs The run store: the queued read and the update.
	 */
	public function __construct(
		private readonly FlowRunMapperInterface $runs,
	) {
	}//end __construct()

	/**
	 * Fail the runs still queued since before the expiry's cut-off.
	 *
	 * @param FlowRunQueueExpiry $expiry The cut-off, the recorded reason and the batch cap.
	 *
	 * @return array<int, FlowRun> The runs that were expired.
	 *
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	public function expire(FlowRunQueueExpiry $expiry): array {
		if ($expiry->limit < 1) {
			return [];
		}

		$runs = $this->runs->queuedBefore(before: $expiry->before, limit: $expiry->limit);
		return $this->expireStillQueued(runs: $runs, reason: $expiry->reason);
	}//end expire()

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
