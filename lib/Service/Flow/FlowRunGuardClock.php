<?php

/**
 * The clock one FlowRunGuard keeps for its run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/flow-stale-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Which run is guarded, when its walk began, how long it may take and how
 * often its liveness is written.
 *
 * The start is read from a MONOTONIC clock (`now()`), never the wall clock: a
 * system clock that jumps mid-run (an NTP or WSL time resync) must not make a
 * run look hours older than it is. Measured: a settle batch failed with
 * "exceeded its maximum runtime of 3600 seconds (8,307.5 elapsed)" after the
 * clock jumped about 2 h 17 min while it ran.
 *
 * @spec openspec/specs/flow-stale-runs/spec.md
 */
final class FlowRunGuardClock {
	/**
	 * Bundle the clock.
	 *
	 * @param string  $runUuid     The run being guarded.
	 * @param float   $startedAt   `self::now()` when the walk began.
	 * @param integer $budget      Seconds the whole run may take; 0 disables.
	 * @param integer $minInterval Seconds between liveness writes.
	 *
	 * @spec openspec/specs/flow-stale-runs/spec.md
	 */
	public function __construct(
		public readonly string $runUuid,
		public readonly float $startedAt,
		public readonly int $budget,
		public readonly int $minInterval = 30,
	) {
	}//end __construct()

	/**
	 * Monotonic seconds, for measuring how long a run has walked.
	 *
	 * Only differences between two readings mean anything; the value is not a
	 * time of day.
	 *
	 * @return float Seconds on the monotonic clock.
	 *
	 * @spec openspec/specs/flow-stale-runs/spec.md
	 */
	public static function now(): float {
		return ((float) hrtime(true) / 1.0e9);
	}//end now()

	/**
	 * Seconds since the walk began, on the monotonic clock.
	 *
	 * @return float The elapsed time.
	 *
	 * @spec openspec/specs/flow-stale-runs/spec.md
	 */
	public function elapsed(): float {
		return (self::now() - $this->startedAt);
	}//end elapsed()
}//end class
