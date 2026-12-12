<?php

/**
 * The database and stored-volume metric sources OpenRegisterMetricsProvider joins.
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
 * Bundles the database connection health gauge and the stored-volume providers for the joining provider.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
final class StoreMetricSources {

	/**
	 * Bundle the providers.
	 *
	 * @param DatabaseHealthMetricsProvider $database The database connection health gauge.
	 * @param VolumeMetricSources $volume The storage growth threshold and the live object counts.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function __construct(
		public readonly DatabaseHealthMetricsProvider $database,
		public readonly VolumeMetricSources $volume,
	) {
	}//end __construct()
}//end class
