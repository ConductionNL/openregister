<?php

/**
 * OpenRegister AppHost — Metrics Engine
 *
 * Orchestrates the closed set of metric sources for an app's manifest,
 * always prepends the implicit `{app}_info` and `{app}_up` metrics, honours
 * per-metric `cacheTtl` via the distributed cache, and renders the whole set
 * to Prometheus text 0.0.4. Exposition format and the implicit metrics are
 * engine-owned so adopting apps cannot drift them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Observability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Observability;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Renders an app's declarative + implicit metrics to Prometheus text.
 *
 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.1
 */
class MetricsEngine {

	/**
	 * Reads and writes the cached samples of a metric.
	 *
	 * @var MetricSampleCache
	 */
	private readonly MetricSampleCache $sampleCache;

	/**
	 * Renders the samples as Prometheus text; stateless, so the engine builds its own.
	 *
	 * @var PrometheusRenderer
	 */
	private readonly PrometheusRenderer $renderer;

	/**
	 * Constructor.
	 *
	 * @param MetricSources      $sources  One source per declarative metric kind.
	 * @param MetricsRuntime     $runtime  App versions, cache and NC version.
	 * @param LoggerInterface    $logger   PSR logger.
	 * @param HealthCheckExecutor|null $health Runs the health checks for an app whose
	 *                                         manifest sets `upFollowsHealth`; null keeps `up` at 1.
	 */
	public function __construct(
		private readonly MetricSources $sources,
		private readonly MetricsRuntime $runtime,
		private readonly LoggerInterface $logger,
		private readonly ?HealthCheckExecutor $health = null,
	) {
		$this->sampleCache = new MetricSampleCache();
		$this->renderer    = new PrometheusRenderer();
	}//end __construct()

	/**
	 * Render the full Prometheus exposition for an app's manifest.
	 *
	 * @param ObservabilityManifest $manifest The app's observability config.
	 *
	 * @return string Prometheus text 0.0.4.
	 *
	 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.1
	 */
	public function render(ObservabilityManifest $manifest): string {
		$samples = $this->implicitMetrics(appId: $manifest->appId, upValue: $this->upValue(manifest: $manifest));

		$collected = [];
		foreach ($manifest->metrics as $descriptor) {
			foreach ($this->collectDescriptor(appId: $manifest->appId, descriptor: $descriptor) as $sample) {
				$collected[] = $sample;
			}
		}

		$samples = array_merge($samples, self::newFamilies(known: $samples, candidates: $collected));
		return $this->renderer->render(appId: $manifest->appId, samples: $samples);
	}//end render()

	/**
	 * The candidates whose family is not rendered yet, the first of each family only.
	 *
	 * A second HELP/TYPE for one family makes the exposition invalid (#2308): the first one stands.
	 *
	 * @param MetricSample[] $known      The samples already rendered.
	 * @param MetricSample[] $candidates The samples to add.
	 *
	 * @return MetricSample[]
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-prometheus-metrics-endpoint
	 */
	private static function newFamilies(array $known, array $candidates): array {
		$rendered = [];
		foreach ($known as $sample) {
			$rendered[$sample->name] = true;
		}

		$added = [];
		foreach ($candidates as $sample) {
			if (isset($rendered[$sample->name]) === false) {
				$rendered[$sample->name] = true;
				$added[] = $sample;
			}
		}

		return $added;
	}//end newFamilies()

	/**
	 * Collect one descriptor, honouring cacheTtl.
	 *
	 * @param string $appId Calling app id.
	 * @param MetricDescriptor $descriptor Metric descriptor.
	 *
	 * @return MetricSample[]
	 */
	private function collectDescriptor(string $appId, MetricDescriptor $descriptor): array {
		if ($descriptor->cacheTtl <= 0 || $this->runtime->cacheFactory->isAvailable() === false) {
			return $this->dispatch(appId: $appId, descriptor: $descriptor);
		}

		return $this->collectCached(appId: $appId, descriptor: $descriptor);
	}//end collectDescriptor()

	/**
	 * Collect one descriptor through the distributed cache: serve a usable
	 * cached payload, otherwise dispatch and store the result for cacheTtl.
	 *
	 * @param string           $appId      Calling app id.
	 * @param MetricDescriptor $descriptor Metric descriptor with a positive cacheTtl.
	 *
	 * @return MetricSample[]
	 */
	private function collectCached(string $appId, MetricDescriptor $descriptor): array {
		$cache = $this->runtime->cacheFactory->createDistributed('openregister_apphost_metrics');
		$cacheKey = $appId . ':' . $descriptor->name;

		$restored = $this->sampleCache->cachedSamples(cache: $cache, cacheKey: $cacheKey);
		if ($restored !== null) {
			return $restored;
		}

		$samples = $this->dispatch(appId: $appId, descriptor: $descriptor);
		$cache->set($cacheKey, $this->sampleCache->encodeSamples(samples: $samples), $descriptor->cacheTtl);
		return $samples;
	}//end collectCached()

	/**
	 * Route a descriptor to its source.
	 *
	 * @param string $appId Calling app id.
	 * @param MetricDescriptor $descriptor Metric descriptor.
	 *
	 * @return MetricSample[]
	 */
	private function dispatch(string $appId, MetricDescriptor $descriptor): array {
		try {
			return $this->sourceFor(kind: $descriptor->kind)?->collect(appId: $appId, descriptor: $descriptor) ?? [];
		} catch (Throwable $e) {
			$this->logger->warning(
				message: $this->failurePrefix(appId: $appId, descriptor: $descriptor) . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}
	}//end dispatch()

	/**
	 * The source that collects a kind.
	 *
	 * @param string $kind Source kind.
	 *
	 * @return MetricSourceInterface|null Null for a kind no source collects, which yields no samples.
	 */
	private function sourceFor(string $kind): ?MetricSourceInterface {
		$sources = [
			'objectCount' => $this->sources->object,
			'objectSum' => $this->sources->object,
			'tableCount' => $this->sources->table,
			'appConfig' => $this->sources->appConfig,
			'provider' => $this->sources->provider,
		];

		return $sources[$kind] ?? null;
	}//end sourceFor()

	/**
	 * The log-message prefix for a failed metric; the error message follows it.
	 *
	 * @param string           $appId      Calling app id.
	 * @param MetricDescriptor $descriptor Metric descriptor.
	 *
	 * @return string The prefix.
	 */
	private function failurePrefix(string $appId, MetricDescriptor $descriptor): string {
		return sprintf(
			'[AppHost\\Metrics] metric "%s" (kind %s, app %s) failed: ',
			$descriptor->name,
			$descriptor->kind,
			$appId
		);
	}//end failurePrefix()

	/**
	 * Build the implicit `{app}_info` and `{app}_up` metrics.
	 *
	 * @param string $appId Calling app id.
	 * @param int    $upValue The `up` gauge value.
	 *
	 * @return MetricSample[]
	 */
	private function implicitMetrics(string $appId, int $upValue): array {
		return [
			$this->infoMetric(appId: $appId),
			new MetricSample(name: 'up', type: 'gauge', help: 'Whether the application is up', samples: [['labels' => [], 'value' => $upValue]]),
		];
	}//end implicitMetrics()

	/**
	 * The `up` gauge: 1, or for an app that opted in, 1 only while health is "ok".
	 *
	 * A degraded or failed health status, or health checks that cannot run,
	 * report 0.
	 *
	 * @param ObservabilityManifest $manifest The app's observability config.
	 *
	 * @return int 1 or 0.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	private function upValue(ObservabilityManifest $manifest): int {
		if ($manifest->upFollowsHealth === false || $this->health === null) {
			return 1;
		}

		try {
			$status = $this->health->execute(manifest: $manifest)->status;
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[AppHost\\Metrics] health for the up gauge failed: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return 0;
		}

		return (int) ($status === 'ok');
	}//end upValue()

	/**
	 * Build the implicit `{app}_info` metric: app, PHP and Nextcloud versions.
	 *
	 * @param string $appId Calling app id.
	 *
	 * @return MetricSample The info metric.
	 */
	private function infoMetric(string $appId): MetricSample {
		$labels = [
			'version' => $this->runtime->manifestLoader->appVersion(appId: $appId),
			'php_version' => PHP_VERSION,
			'nextcloud_version' => $this->runtime->config->getSystemValueString('version', 'unknown'),
		];

		return new MetricSample(
			name: 'info',
			type: 'gauge',
			help: 'Application information',
			samples: [['labels' => $labels, 'value' => 1]]
		);
	}//end infoMetric()
}//end class
