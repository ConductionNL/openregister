<?php

/**
 * The two webhook metric providers OpenRegisterMetricsProvider joins.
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
 * Bundles the webhook retry queue gauge and the delivery latency histogram for the joining provider.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
final class WebhookMetricSources {

	/**
	 * Bundle the providers.
	 *
	 * @param WebhookRetryMetricsProvider    $retries   The webhook retry queue gauge.
	 * @param WebhookDurationMetricsProvider $durations The webhook delivery latency histogram.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function __construct(
		public readonly WebhookRetryMetricsProvider $retries,
		public readonly WebhookDurationMetricsProvider $durations,
	) {
	}//end __construct()
}//end class
