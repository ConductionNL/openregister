<?php

/**
 * The search and cache metric providers OpenRegisterMetricsProvider joins.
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
 * Bundles the search and embedding metrics and the cache hit and miss counters for the joining provider.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
final class LookupMetricSources {

	/**
	 * Bundle the providers.
	 *
	 * @param SearchMetricsProvider $search The search and embedding metrics.
	 * @param CacheMetricsProvider $caches The cache hit and miss counters.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function __construct(
		public readonly SearchMetricsProvider $search,
		public readonly CacheMetricsProvider $caches,
	) {
	}//end __construct()
}//end class
