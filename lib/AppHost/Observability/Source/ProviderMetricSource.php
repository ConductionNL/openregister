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
	public function collect(string $appId, MetricDescriptor $descriptor): array {
		try {
			return $this->familiesOf(descriptor: $descriptor, samples: $this->providerSamples(appId: $appId));
		} catch (Throwable $e) {
			$this->logger->warning(
				message: sprintf('[AppHost\\Metrics] provider for app "%s" threw: %s', $appId, $e->getMessage()),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}//end try
	}//end collect()

	/**
	 * The provider's families that belong to this descriptor: the family named
	 * like it. The engine asks once per provider descriptor, so handing every
	 * descriptor the whole payload rendered each family once per descriptor.
	 * A provider that reports no family under the descriptor's name keeps
	 * getting its whole payload (a manifest with one catch-all provider
	 * descriptor), and the engine drops the repeated families.
	 *
	 * @param MetricDescriptor $descriptor The provider descriptor.
	 * @param MetricSample[]   $samples    Everything the provider reported.
	 *
	 * @return MetricSample[]
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	private function familiesOf(MetricDescriptor $descriptor, array $samples): array {
		$own = array_values(array_filter($samples, static fn (MetricSample $sample): bool => $sample->name === $descriptor->name));
		if ($own !== []) {
			return $own;
		}

		return $samples;
	}//end familiesOf()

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
