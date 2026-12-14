<?php

/**
 * The two request metric providers OpenRegisterMetricsProvider joins.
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
 * Bundles the request metrics and the alert outcomes read from them for the joining provider.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
final class RequestMetricSources {

	/**
	 * Bundle the providers.
	 *
	 * @param RequestMetricsProvider      $requests The request, request duration and error metrics.
	 * @param RequestAlertMetricsProvider $alerts   The error rate and response time alert outcomes.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function __construct(
		public readonly RequestMetricsProvider $requests,
		public readonly RequestAlertMetricsProvider $alerts,
	) {
	}//end __construct()
}//end class
