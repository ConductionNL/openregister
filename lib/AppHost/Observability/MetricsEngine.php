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

use OCP\ICache;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Renders an app's declarative + implicit metrics to Prometheus text.
 *
 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.1
 */
class MetricsEngine {
	/**
	 * Constructor.
	 *
	 * @param MetricSources      $sources  One source per declarative metric kind.
	 * @param PrometheusRenderer $renderer Text renderer.
	 * @param MetricsRuntime     $runtime  App versions, cache and NC version.
	 * @param LoggerInterface    $logger   PSR logger.
	 * @param HealthCheckExecutor|null $health Runs the health checks for an app whose
	 *                                         manifest sets `upFollowsHealth`; null keeps `up` at 1.
	 */
	public function __construct(
		private readonly MetricSources $sources,
		private readonly PrometheusRenderer $renderer,
		private readonly MetricsRuntime $runtime,
		private readonly LoggerInterface $logger,
		private readonly ?HealthCheckExecutor $health = null,
	) {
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

		foreach ($manifest->metrics as $descriptor) {
			foreach ($this->collectDescriptor(appId: $manifest->appId, descriptor: $descriptor) as $sample) {
				$samples[] = $sample;
			}
		}

		return $this->renderer->render(appId: $manifest->appId, samples: $this->firstOfEachFamily(samples: $samples));
	}//end render()

	/**
	 * One family per metric name, the first one collected. A second HELP/TYPE
	 * block for a family makes the whole exposition invalid to a Prometheus
	 * parser, so a family reported twice (two provider descriptors handed the
	 * same payload) is rendered once.
	 *
	 * @param MetricSample[] $samples The collected families.
	 *
	 * @return MetricSample[]
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	private function firstOfEachFamily(array $samples): array {
		$seen = [];
		$kept = [];
		foreach ($samples as $sample) {
			if (isset($seen[$sample->name]) === true) {
				continue;
			}

			$seen[$sample->name] = true;
			$kept[] = $sample;
		}

		return $kept;
	}//end firstOfEachFamily()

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

		$restored = $this->cachedSamples(cache: $cache, cacheKey: $cacheKey);
		if ($restored !== null) {
			return $restored;
		}

		$samples = $this->dispatch(appId: $appId, descriptor: $descriptor);
		$cache->set($cacheKey, $this->encodeSamples(samples: $samples), $descriptor->cacheTtl);
		return $samples;
	}//end collectCached()

	/**
	 * Read and decode a cached payload.
	 *
	 * @param ICache $cache    The distributed cache.
	 * @param string $cacheKey The entry key.
	 *
	 * @return MetricSample[]|null Null when there is no usable cached payload.
	 */
	private function cachedSamples(ICache $cache, string $cacheKey): ?array {
		$cached = $cache->get($cacheKey);
		if (is_string($cached) === false) {
			return null;
		}

		return $this->decodeSamples(payload: $cached);
	}//end cachedSamples()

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
	 * @spec openspec/changes/production-observability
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

	/**
	 * Encode samples for the cache.
	 *
	 * @param MetricSample[] $samples Samples.
	 *
	 * @return string JSON payload.
	 */
	private function encodeSamples(array $samples): string {
		$plain = [];
		foreach ($samples as $sample) {
			$plain[] = [
				'name' => $sample->name,
				'type' => $sample->type,
				'help' => $sample->help,
				'samples' => $sample->samples,
			];
		}

		return (string)json_encode($plain);
	}//end encodeSamples()

	/**
	 * Decode cached samples.
	 *
	 * @param string $payload JSON payload.
	 *
	 * @return MetricSample[]|null Null when the payload is unusable.
	 */
	private function decodeSamples(string $payload): ?array {
		$decoded = json_decode($payload, associative: true);
		if (is_array($decoded) === false) {
			return null;
		}

		$samples = array_map(fn (mixed $row): ?MetricSample => $this->decodeRow(row: $row), $decoded);
		if (in_array(null, $samples, true) === true) {
			return null;
		}

		return array_values($samples);
	}//end decodeSamples()

	/**
	 * Decode one cached sample row.
	 *
	 * @param mixed $row One decoded row.
	 *
	 * @return MetricSample|null Null when the row lacks name, type or samples.
	 */
	private function decodeRow(mixed $row): ?MetricSample {
		if (is_array($row) === false || isset($row['name'], $row['type'], $row['samples']) === false) {
			return null;
		}

		return new MetricSample(
			name: (string)$row['name'],
			type: (string)$row['type'],
			help: (string)($row['help'] ?? ''),
			samples: $this->arrayOrEmpty(value: $row['samples'])
		);
	}//end decodeRow()

	/**
	 * The value when it is an array, otherwise an empty array.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<mixed, mixed> The array.
	 */
	private function arrayOrEmpty(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end arrayOrEmpty()
}//end class
