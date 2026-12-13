<?php

/**
 * The window a circuit breaker counts calls in.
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
 * The sliding window a breaker counts calls and failures in, and the buckets it is cut into.
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
final class BreakerWindow {

	/**
	 * Constructor.
	 *
	 * @param int $window The window the counts cover, in seconds.
	 * @param int $bucket The size of one counting bucket, in seconds.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly int $window = 60,
		public readonly int $bucket = 10,
	) {
	}//end __construct()
}//end class
