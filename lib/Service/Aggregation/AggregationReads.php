<?php

/**
 * OpenRegister AggregationReads
 *
 * Where the aggregation runner reads figures from, and the cache in front of those reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Aggregation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Aggregation;

use OCA\OpenRegister\Kernel\Contracts\Core\AggregationCacheInterface;

/**
 * The sources an aggregation reads and the result cache in front of them, handed to the runner as one.
 *
 * @spec openspec/specs/aggregation-api/spec.md
 */
final class AggregationReads {
	/**
	 * Constructor.
	 *
	 * @param AggregationSources        $sources The schema catalogue, native SQL connection and DBAL provider.
	 * @param AggregationCacheInterface $cache   60s aggregation result cache.
	 */
	public function __construct(
		public readonly AggregationSources $sources,
		public readonly AggregationCacheInterface $cache,
	) {
	}//end __construct()
}//end class
