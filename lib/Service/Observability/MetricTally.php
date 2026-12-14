<?php

/**
 * The observations added to one metrics row in openregister_metrics.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Observability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Observability;

/**
 * A number of observations and their summed duration.
 */
final class MetricTally {

	/**
	 * Constructor.
	 *
	 * @param int $count The number of observations.
	 * @param int $sumMs Their summed duration in milliseconds.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function __construct(
		public readonly int $count,
		public readonly int $sumMs=0,
	) {
	}//end __construct()
}//end class
