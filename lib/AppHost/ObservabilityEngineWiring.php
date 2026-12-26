<?php

/**
 * The AppHost metrics engine registrations of OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category AppHost
 * @package  OCA\OpenRegister\AppHost
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost;

use OCA\OpenRegister\AppHost\Observability\HealthCheckExecutor;
use OCA\OpenRegister\AppHost\Observability\ManifestLoader;
use OCA\OpenRegister\AppHost\Observability\MetricSources;
use OCA\OpenRegister\AppHost\Observability\MetricsEngine;
use OCA\OpenRegister\AppHost\Observability\MetricsRuntime;
use OCA\OpenRegister\AppHost\Observability\PrometheusRenderer;
use OCA\OpenRegister\AppHost\Observability\Source\AppConfigMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\ObjectMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\ProviderMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\TableMetricSource;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers the Prometheus renderer and the metrics engine.
 *
 * ObservabilityWiring builds it with new and calls registerRenderer() and registerEngine() once each.
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */
final class ObservabilityEngineWiring {

	/**
	 * Register the Prometheus renderer.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	public function registerRenderer(IRegistrationContext $context): void {
		$context->registerService(
			PrometheusRenderer::class,
			static function (): PrometheusRenderer {
				return new PrometheusRenderer();
			}
		);
	}//end registerRenderer()

	/**
	 * Register the metrics engine over the registered sources and renderer.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	public function registerEngine(IRegistrationContext $context): void {
		$context->registerService(MetricsEngine::class, $this->metricsEngine(...));
	}//end registerEngine()

	/**
	 * Build the metrics engine over the registered sources and renderer.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return MetricsEngine
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	private function metricsEngine(ContainerInterface $container): MetricsEngine {
		return new MetricsEngine(
			sources: $this->metricSources(container: $container),
			renderer: $container->get(PrometheusRenderer::class),
			runtime: $this->metricsRuntime(container: $container),
			logger: $container->get('Psr\Log\LoggerInterface'),
			health: $container->get(HealthCheckExecutor::class)
		);
	}//end metricsEngine()

	/**
	 * The four metric sources the engine reads.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return MetricSources
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	private function metricSources(ContainerInterface $container): MetricSources {
		return new MetricSources(
			object: $container->get(ObjectMetricSource::class),
			table: $container->get(TableMetricSource::class),
			appConfig: $container->get(AppConfigMetricSource::class),
			provider: $container->get(ProviderMetricSource::class)
		);
	}//end metricSources()

	/**
	 * The manifest loader, cache and config the engine runs on.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return MetricsRuntime
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	private function metricsRuntime(ContainerInterface $container): MetricsRuntime {
		return new MetricsRuntime(
			manifestLoader: $container->get(ManifestLoader::class),
			cacheFactory: $container->get('OCP\ICacheFactory'),
			config: $container->get('OCP\IConfig')
		);
	}//end metricsRuntime()
}//end class
