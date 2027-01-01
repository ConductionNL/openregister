<?php

/**
 * The webhook and request metric sources OpenRegisterMetricsProvider joins.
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
 * Bundles the webhook gauges and the request metrics with their alerts for the joining provider.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
final class TrafficMetricSources {

	/**
	 * Bundle the providers.
	 *
	 * @param WebhookMetricSources $webhooks The webhook retry queue gauge and delivery latency histogram.
	 * @param RequestMetricSources $requests The request, request duration and error metrics, and the alerts read from them.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function __construct(
		public readonly WebhookMetricSources $webhooks,
		public readonly RequestMetricSources $requests,
	) {
	}//end __construct()
}//end class
