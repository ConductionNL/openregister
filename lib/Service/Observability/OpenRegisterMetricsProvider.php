<?php

/**
 * OpenRegister's own metrics provider: every provider-backed gauge at once.
 *
 * The observability engine resolves ONE IMetricsProvider per app and runs it
 * for each `provider` descriptor in the manifest. OpenRegister has more than
 * one gauge the declarative kinds cannot express, so this class joins them
 * under that one alias, in a fixed order, and the manifest keeps a single
 * `provider` descriptor.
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

use OCA\OpenRegister\AppHost\IMetricsProvider;
use OCA\OpenRegister\AppHost\Observability\MetricSample;

/**
 * Joins the task, webhook, search, storage, request, object count, cache, import and alert metrics under OpenRegister's provider alias.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
final class OpenRegisterMetricsProvider implements IMetricsProvider {

	/**
	 * Constructor.
	 *
	 * @param JobMetricSources     $jobs    The overdue-task gauge and the progress of running import jobs.
	 * @param TrafficMetricSources $traffic The webhook gauges, and the request metrics with the alerts read from them.
	 * @param LookupMetricSources  $lookups The search and embedding metrics, and the cache hit and miss counters.
	 * @param StoreMetricSources   $store   The database connection health, the storage growth threshold and the live object counts.
	 */
	public function __construct(
		private readonly JobMetricSources $jobs,
		private readonly TrafficMetricSources $traffic,
		private readonly LookupMetricSources $lookups,
		private readonly StoreMetricSources $store,
	) {
	}//end __construct()

	/**
	 * The samples of every joined provider, in order.
	 *
	 * Tasks, webhook retries, search, webhook durations, database health,
	 * storage growth, requests and errors, object counts, cache hits and misses, import progress, then the request alerts.
	 *
	 * @return array<int, MetricSample>
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	#[\Override]
	public function metrics(): array {
		return [
			...$this->jobs->tasks->metrics(),
			...$this->traffic->webhooks->retries->metrics(),
			...$this->lookups->search->metrics(),
			...$this->traffic->webhooks->durations->metrics(),
			...$this->store->database->metrics(),
			...$this->store->volume->storage->metrics(),
			...$this->traffic->requests->requests->metrics(),
			...$this->store->volume->objects->metrics(),
			...$this->lookups->caches->metrics(),
			...$this->jobs->imports->metrics(),
			...$this->traffic->requests->alerts->metrics(),
		];
	}//end metrics()
}//end class
