<?php

/**
 * How long an open circuit breaker waits.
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
 * How long an open breaker waits before it probes again, and how far the wait may double.
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
final class BreakerBackoff {

	/**
	 * Constructor.
	 *
	 * @param int $coolDown    The first cool-down in seconds.
	 * @param int $maxCoolDown The longest cool-down in seconds, after doubling.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly int $coolDown = 30,
		public readonly int $maxCoolDown = 300,
	) {
	}//end __construct()
}//end class
