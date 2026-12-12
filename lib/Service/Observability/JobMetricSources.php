<?php

/**
 * The background work metric providers OpenRegisterMetricsProvider joins.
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

use OCA\OpenRegister\Kernel\Contracts\Integrations\TaskGaugeInterface;

/**
 * Bundles the overdue-task gauge and the import job progress for the joining provider.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
final class JobMetricSources {

	/**
	 * Bundle the providers.
	 *
	 * @param TaskGaugeInterface $tasks The overdue-task gauge.
	 * @param ImportJobMetricsProvider $imports The progress of running import jobs.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function __construct(
		public readonly TaskGaugeInterface $tasks,
		public readonly ImportJobMetricsProvider $imports,
	) {
	}//end __construct()
}//end class
