<?php

/**
 * OpenRegister AppHost — Provider Metric Source
 *
 * Executes the `provider` escape-hatch descriptor: resolves the calling app's
 * IMetricsProvider via the container alias
 * `OCA\OpenRegister\AppHost\IMetricsProvider::{appId}` (ADR-035 pattern) and
 * merges its MetricSample output into the response. Used by truly imperative
 * metrics (shillinq customer-bridge, nldesign CSS parsing).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Observability\Source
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

namespace OCA\OpenRegister\AppHost\Observability\Source;

use OCA\OpenRegister\AppHost\IMetricsProvider;
use OCA\OpenRegister\AppHost\Observability\AppProviderResolver;
use OCA\OpenRegister\AppHost\Observability\MetricDescriptor;
use OCA\OpenRegister\AppHost\Observability\MetricSample;
use OCA\OpenRegister\AppHost\Observability\MetricSourceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Provider escape-hatch source via container-alias discovery.
 *
 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.5
 */
class ProviderMetricSource implements MetricSourceInterface {
	/**
	 * Constructor.
	 *
	 * @param AppProviderResolver $providers Resolves the calling app's IMetricsProvider.
	 * @param LoggerInterface     $logger    PSR logger.
	 */
	public function __construct(
		private readonly AppProviderResolver $providers,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 *
	 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.5
	 */
	#[\Override]
	public function kind(): string {
		return 'provider';
	}//end kind()

	/**
	 * {@inheritDoc}
	 *
	 * @param string $appId Calling app id.
	 * @param MetricDescriptor $descriptor The metric descriptor (no params).
	 *
	 * @return MetricSample[]
	 *
	 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.5
	 */
	#[\Override]
	public function collect(string $appId, MetricDescriptor $descriptor): array {
		try {
			return self::familyOf(samples: $this->providerSamples(appId: $appId), name: $descriptor->name);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: sprintf('[AppHost\\Metrics] provider for app "%s" threw: %s', $appId, $e->getMessage()),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}//end try
	}//end collect()

	/**
	 * The family a descriptor names, when the provider reports one by that name; else everything.
	 *
	 * The engine collects once per provider descriptor, so returning every family
	 * from each rendered each one N times (openregister#2308). A descriptor that
	 * names none of the provider's families keeps the escape-hatch behaviour of
	 * passing all of them on; the engine drops a family it already rendered.
	 *
	 * @param MetricSample[] $samples The provider's samples.
	 * @param string         $name    The descriptor's metric name.
	 *
	 * @return MetricSample[]
	 *
	 * @spec openspec/specs/apphost-observability/spec.md#requirement-grouped-metrics-keep-their-label-names-and-their-zero-series-req-aho-grp-001
	 */
	private static function familyOf(array $samples, string $name): array {
		$named = array_values(array_filter($samples, static fn (MetricSample $sample): bool => $sample->name === $name));
		if ($named !== []) {
			return $named;
		}

		return $samples;
	}//end familyOf()

	/**
	 * The samples the app's own IMetricsProvider reports; none when it has no provider.
	 *
	 * @param string $appId Calling app id.
	 *
	 * @return MetricSample[]
	 */
	private function providerSamples(string $appId): array {
		$provider = $this->providers->resolve(appId: $appId, interface: IMetricsProvider::class);
		if ($provider === null) {
			return [];
		}

		$samples = [];
		foreach ($provider->metrics() as $sample) {
			if ($sample instanceof MetricSample) {
				$samples[] = $sample;
			}
		}

		return $samples;
	}//end providerSamples()
}//end class
