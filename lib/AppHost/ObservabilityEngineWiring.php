<?php

/**
 * The AppHost observability registrations of OpenRegister.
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

use OCA\OpenRegister\AppHost\Observability\AppProviderResolver;
use OCA\OpenRegister\AppHost\Observability\HealthCheckExecutor;
use OCA\OpenRegister\AppHost\Observability\LocalHealthChecks;
use OCA\OpenRegister\AppHost\Observability\ManifestLoader;
use OCA\OpenRegister\AppHost\Observability\MetricsEngine;
use OCA\OpenRegister\AppHost\Observability\MetricsRuntime;
use OCA\OpenRegister\AppHost\Observability\PrometheusRenderer;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * The manifest loader, health-check executor, metric sources, Prometheus renderer and metrics engine,
 * split out of ObservabilityWiring.
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */
final class ObservabilityEngineWiring {

	/**
	 * Register the manifest loader, the health-check executor, the four metric
	 * sources and the Prometheus renderer, in that order.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) registerService() passes the container to the renderer factory, which needs nothing from it.
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	public function registerServices(IRegistrationContext $context): void {
		$context->registerService(ManifestLoader::class, $this->manifestLoader(...));
		$context->registerService(HealthCheckExecutor::class, $this->healthCheckExecutor(...));
		(new ObservabilitySourceWiring())->register(context: $context);
		$context->registerService(
			PrometheusRenderer::class,
			static function (): PrometheusRenderer {
				return new PrometheusRenderer();
			}
		);
	}//end registerServices()
	/**
	 * Register the metrics engine.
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
	 * Build the observability manifest loader.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return ManifestLoader
	 */
	private function manifestLoader(ContainerInterface $container): ManifestLoader {
		return new ManifestLoader(
			appManager: $container->get('OCP\App\IAppManager'),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end manifestLoader()
	/**
	 * Build the health-check executor.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return HealthCheckExecutor
	 */
	private function healthCheckExecutor(ContainerInterface $container): HealthCheckExecutor {
		return new HealthCheckExecutor(
			localChecks: $container->get(LocalHealthChecks::class),
			providers: $container->get(AppProviderResolver::class),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end healthCheckExecutor()
	/**
	 * Build the metrics engine over the registered sources and renderer.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return MetricsEngine
	 */
	private function metricsEngine(ContainerInterface $container): MetricsEngine {
		return new MetricsEngine(
			sources: (new ObservabilitySourceWiring())->metricSources(container: $container),
			runtime: $this->metricsRuntime(container: $container),
			logger: $container->get('Psr\Log\LoggerInterface'),
			health: $container->get(HealthCheckExecutor::class)
		);
	}//end metricsEngine()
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
