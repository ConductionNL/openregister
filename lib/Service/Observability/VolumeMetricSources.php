<?php

/**
 * The stored-volume metric providers StoreMetricSources bundles.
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
 * Bundles the storage growth threshold and the live object counts.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
final class VolumeMetricSources {

	/**
	 * Bundle the providers.
	 *
	 * @param StorageGrowthMetricsProvider $storage The storage growth threshold.
	 * @param ObjectCountMetricsProvider $objects The live object count per register and schema.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function __construct(
		public readonly StorageGrowthMetricsProvider $storage,
		public readonly ObjectCountMetricsProvider $objects,
	) {
	}//end __construct()
}//end class
