<?php

/**
 * The AppHost metrics and health engine services of OpenRegister.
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
 * Registers the manifest loader, the health-check executor, the metric sources
 * and the Prometheus renderer, and separately the metrics engine (ADR-040).
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */
final class ObservabilityEngineWiring {
	/**
	 * Register the declarative observability engine's services.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	public static function register(IRegistrationContext $context): void {
		$context->registerService(ManifestLoader::class, self::manifestLoader(...));
		$context->registerService(HealthCheckExecutor::class, self::healthCheckExecutor(...));
		ObservabilitySourceWiring::register(context: $context);
		$context->registerService(
			PrometheusRenderer::class,
			static function (): PrometheusRenderer {
				return new PrometheusRenderer();
			}
		);
	}//end register()

	/**
	 * Register the metrics engine; the hosting wiring calls this after its own providers.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	public static function registerMetricsEngine(IRegistrationContext $context): void {
		$context->registerService(MetricsEngine::class, self::metricsEngine(...));
	}//end registerMetricsEngine()

	/**
	 * Build the manifest loader.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return ManifestLoader
	 */
	private static function manifestLoader(ContainerInterface $container): ManifestLoader {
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
	private static function healthCheckExecutor(ContainerInterface $container): HealthCheckExecutor {
		return new HealthCheckExecutor(
			localChecks: $container->get(LocalHealthChecks::class),
			providers: $container->get(AppProviderResolver::class),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end healthCheckExecutor()

	/**
	 * Build the metrics engine over the four sources and the runtime.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return MetricsEngine
	 */
	private static function metricsEngine(ContainerInterface $container): MetricsEngine {
		return new MetricsEngine(
			sources: ObservabilitySourceWiring::metricSources(container: $container),
			runtime: self::metricsRuntime(container: $container),
			logger: $container->get('Psr\Log\LoggerInterface'),
			health: $container->get(HealthCheckExecutor::class)
		);
	}//end metricsEngine()

	/**
	 * Build the metrics runtime.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return MetricsRuntime
	 */
	private static function metricsRuntime(ContainerInterface $container): MetricsRuntime {
		return new MetricsRuntime(
			manifestLoader: $container->get(ManifestLoader::class),
			cacheFactory: $container->get('OCP\ICacheFactory'),
			config: $container->get('OCP\IConfig')
		);
	}//end metricsRuntime()
}//end class
