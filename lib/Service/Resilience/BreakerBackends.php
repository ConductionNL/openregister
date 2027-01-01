<?php

/**
 * Where the circuit breakers keep their state and read their thresholds.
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

use OCP\IAppConfig;
use OCP\ICacheFactory;

/**
 * The two backends a breaker registry reads: the cache its breaker state lives
 * in and the app config its thresholds come from.
 *
 * @psalm-immutable
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
final class BreakerBackends {
	/**
	 * Constructor.
	 *
	 * @param ICacheFactory $cacheFactory The cache factory the breaker state is kept in.
	 * @param IAppConfig    $appConfig    The app config the thresholds are read from.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ICacheFactory $cacheFactory,
		public readonly IAppConfig $appConfig,
	) {
	}//end __construct()
}//end class
