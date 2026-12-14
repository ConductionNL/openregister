<?php

/**
 * The counts at which a circuit breaker opens.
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
 * When a breaker opens: enough calls, enough failures and a high enough failure share in the window.
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
final class BreakerTrip {

	/**
	 * Constructor.
	 *
	 * @param int $minCalls       Calls in the window before a breaker may open.
	 * @param int $minFailures    Failures in the window before a breaker may open.
	 * @param int $failurePercent The share of failures, in percent, at which it opens.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly int $minCalls = 10,
		public readonly int $minFailures = 5,
		public readonly int $failurePercent = 50,
	) {
	}//end __construct()
}//end class
