<?php

/**
 * The thresholds a circuit breaker opens, waits and reopens by.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Resilience
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Resilience;

/**
 * When a breaker opens and how long it waits (design D-1).
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
final class BreakerThresholds {

	/**
	 * Calls in the window before a breaker may open.
	 *
	 * @var integer
	 */
	public readonly int $minCalls;

	/**
	 * Failures in the window before a breaker may open.
	 *
	 * @var integer
	 */
	public readonly int $minFailures;

	/**
	 * The share of failures, in percent, at which it opens.
	 *
	 * @var integer
	 */
	public readonly int $failurePercent;

	/**
	 * The first cool-down in seconds.
	 *
	 * @var integer
	 */
	public readonly int $coolDown;

	/**
	 * The longest cool-down in seconds, after doubling.
	 *
	 * @var integer
	 */
	public readonly int $maxCoolDown;

	/**
	 * The window the counts cover, in seconds.
	 *
	 * @var integer
	 */
	public readonly int $window;

	/**
	 * The size of one counting bucket, in seconds.
	 *
	 * @var integer
	 */
	public readonly int $bucket;

	/**
	 * Constructor.
	 *
	 * @param BreakerTrip    $trip    When the breaker opens.
	 * @param BreakerBackoff $backoff How long it waits once open.
	 * @param BreakerWindow  $counts  The window the calls and failures are counted in.
	 *
	 * @return void
	 */
	public function __construct(
		BreakerTrip $trip=new BreakerTrip(),
		BreakerBackoff $backoff=new BreakerBackoff(),
		BreakerWindow $counts=new BreakerWindow(),
	) {
		$this->adoptTrip(trip: $trip);
		$this->adoptBackoff(backoff: $backoff);
		$this->window = $counts->window;
		$this->bucket = $counts->bucket;
	}//end __construct()

	/**
	 * Take the counts at which the breaker opens.
	 *
	 * @param BreakerTrip $trip When the breaker opens.
	 *
	 * @return void
	 */
	private function adoptTrip(BreakerTrip $trip): void {
		$this->minCalls       = $trip->minCalls;
		$this->minFailures    = $trip->minFailures;
		$this->failurePercent = $trip->failurePercent;
	}//end adoptTrip()

	/**
	 * Take how long the breaker waits once open.
	 *
	 * @param BreakerBackoff $backoff The first and the longest cool-down.
	 *
	 * @return void
	 */
	private function adoptBackoff(BreakerBackoff $backoff): void {
		$this->coolDown    = $backoff->coolDown;
		$this->maxCoolDown = $backoff->maxCoolDown;
	}//end adoptBackoff()
}//end class
