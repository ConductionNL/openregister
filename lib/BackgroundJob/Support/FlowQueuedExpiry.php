<?php

/**
 * The queued-run expiry step of a FlowRunWorker pass.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use DateTime;
use OCA\OpenRegister\BackgroundJob\FlowRunWorkerServices;
use OCA\OpenRegister\Db\FlowRunQueueExpiry;
use Throwable;

/**
 * Abandons queued runs that waited so long that running them is wrong.
 *
 * Two things go wrong without this, and only one of them is the obvious
 * one.
 *
 * The obvious one: a queue that only ever drains is a queue that will
 * eventually execute a week-old intention. A schedule tick from last
 * Tuesday does not catch anything up; it replays a decision against a
 * world that has moved on.
 *
 * The one that actually bites: `hasActiveRun()` counts `queued`, so the
 * scheduler's singleton guard ({@see \OCA\OpenRegister\Service\Flow\FlowScheduleService})
 * refuses to fire a flow that still has a queued run. One starved run therefore
 * stops that flow's ENTIRE schedule, silently and for as long as the run sits
 * there. Expiry is what breaks that deadlock — fairness alone would not,
 * because a flow whose only run is stuck never gets a second one to be fair to.
 *
 * @spec openspec/specs/flow-queue-fairness/spec.md
 */
final class FlowQueuedExpiry {

	/**
	 * How long a run may sit in `queued` before it is too late to run it.
	 *
	 * A queued run says "do this now". Twenty-four hours later that is no
	 * longer what it says, and a schedule tick, a poll or a reminder that
	 * fires a day late is usually worse than one that never fired at all.
	 *
	 * Set to 0 to keep queued runs forever, for an instance whose cron is
	 * deliberately intermittent and which wants every tick eventually run.
	 *
	 * @var int
	 */
	public const DEFAULT_QUEUED_TTL_HOURS = 24;

	/**
	 * How many stale queued runs one pass may expire.
	 *
	 * Higher than FlowRunWorker::BATCH because expiry is a status change and
	 * nothing else — no flow is resolved, no node runs, nothing outside the
	 * database is touched — so it costs a fraction of advancing a run. It is
	 * still capped: a backlog of tens of thousands should not become one
	 * enormous transaction on the cron slot it happens to land in.
	 *
	 * @var int
	 */
	public const EXPIRE_BATCH = 500;

	/**
	 * Constructor.
	 *
	 * @param FlowRunWorkerServices $services The runs, the config and the logger of the pass.
	 */
	public function __construct(
		private readonly FlowRunWorkerServices $services,
	) {
	}//end __construct()

	/**
	 * Expire the queued runs older than the configured TTL; never throws.
	 *
	 * @param DateTime $now The current time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	public function expire(DateTime $now): void {
		$hours = $this->services->intSetting(key: 'flow_run_queued_ttl_hours', default: self::DEFAULT_QUEUED_TTL_HOURS);

		if ($hours <= 0) {
			return;
		}

		try {
			$expired = $this->services->mapper->expireQueuedBefore(expiry: $this->expiry(now: $now, hours: $hours));
			$this->logExpired(expired: $expired, hours: $hours);
		} catch (Throwable $e) {
			// Expiry is housekeeping; it must never cost the pass its ability
			// to actually run the queue.
			$this->services->logger->error(
				message: '[FlowRunWorker] Queued-run expiry pass failed',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
		}//end try

	}//end expire()

	/**
	 * The expiry of runs queued for longer than the TTL, with the reason they get.
	 *
	 * @param DateTime $now   The current time.
	 * @param int      $hours The queued TTL in hours.
	 *
	 * @return FlowRunQueueExpiry
	 */
	private function expiry(DateTime $now, int $hours): FlowRunQueueExpiry {
		$reason = sprintf(
			'Expired: this run waited in the queue for more than %d hours, so whatever it was '
			. 'meant to do now is no longer what it would do. Retry it to run it again from the start.',
			$hours
		);

		$cutoff = (clone $now)->modify('-' . $hours . ' hours');
		return new FlowRunQueueExpiry(before: $cutoff, reason: $reason, limit: self::EXPIRE_BATCH);
	}//end expiry()

	/**
	 * Log the queued runs an expiry pass expired, if any.
	 *
	 * @param array<int, mixed> $expired The expired runs.
	 * @param int               $hours   The queued TTL in hours.
	 *
	 * @return void
	 */
	private function logExpired(array $expired, int $hours): void {
		if ($expired !== []) {
			$this->services->logger->warning(
				message: '[FlowRunWorker] Expired queued runs that waited past their TTL',
				context: [
					'file' => __FILE__,
					'line' => __LINE__,
					'expired' => count($expired),
					'ttlHours' => $hours,
				]
			);
		}
	}//end logExpired()
}//end class
