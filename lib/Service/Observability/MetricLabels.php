<?php

/**
 * The label set of one metrics row in openregister_metrics.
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
 * The metric type, entity type, entity id and status that identify one row.
 *
 * The values are kept as given; {@see RequestMetricsStore::add()} cuts them to
 * the column widths.
 */
final class MetricLabels {

	/**
	 * Constructor.
	 *
	 * @param string $metricType One of the RequestMetricsStore::METRIC_ constants.
	 * @param string $entityType The method, error type or query operation.
	 * @param string $entityId   The route, empty for errors and queries.
	 * @param string $status     The status or bucket, empty for errors.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function __construct(
		public readonly string $metricType,
		public readonly string $entityType,
		public readonly string $entityId='',
		public readonly string $status='',
	) {
	}//end __construct()
}//end class
