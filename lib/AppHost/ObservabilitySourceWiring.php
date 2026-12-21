<?php

/**
 * The AppHost observability loader, executor and metric sources of OpenRegister.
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
use OCA\OpenRegister\AppHost\Observability\Source\AppConfigMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\ObjectMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\ProviderMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\TableMetricSource;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers the manifest loader, the health-check executor and the four metric sources.
 *
 * ObservabilityWiring builds it with new and calls register() once.
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */
final class ObservabilitySourceWiring {

	/**
	 * Register the manifest loader, the health-check executor and the four metric sources, in that order.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerService(ManifestLoader::class, $this->manifestLoader(...));
		$context->registerService(HealthCheckExecutor::class, $this->healthCheckExecutor(...));
		$context->registerService(ObjectMetricSource::class, $this->objectMetricSource(...));
		$context->registerService(TableMetricSource::class, $this->tableMetricSource(...));
		$context->registerService(AppConfigMetricSource::class, $this->appConfigMetricSource(...));
		$context->registerService(ProviderMetricSource::class, $this->providerMetricSource(...));
	}//end register()

	/**
	 * Build the observability manifest loader.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return ManifestLoader
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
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
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	private function healthCheckExecutor(ContainerInterface $container): HealthCheckExecutor {
		return new HealthCheckExecutor(
			localChecks: $container->get(LocalHealthChecks::class),
			providers: $container->get(AppProviderResolver::class),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end healthCheckExecutor()

	/**
	 * Build the object-count metric source.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return ObjectMetricSource
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	private function objectMetricSource(ContainerInterface $container): ObjectMetricSource {
		return new ObjectMetricSource(
			objectService: $container->get(\OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface::class),
			lookups: $container->get(SchemaScopeLookups::class)
		);
	}//end objectMetricSource()

	/**
	 * Build the table-count metric source.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return TableMetricSource
	 *
	 * @spec openspec/specs/apphost-observability/spec.md#requirement-declarative-metrics-execution
	 */
	private function tableMetricSource(ContainerInterface $container): TableMetricSource {
		return new TableMetricSource(
			db: $container->get('OCP\IDBConnection'),
			logger: $container->get('Psr\Log\LoggerInterface'),
			cacheFactory: $container->get('OCP\ICacheFactory')
		);
	}//end tableMetricSource()

	/**
	 * Build the app-config metric source.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return AppConfigMetricSource
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	private function appConfigMetricSource(ContainerInterface $container): AppConfigMetricSource {
		return new AppConfigMetricSource(
			appConfig: $container->get('OCP\IAppConfig')
		);
	}//end appConfigMetricSource()

	/**
	 * Build the provider metric source.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return ProviderMetricSource
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	private function providerMetricSource(ContainerInterface $container): ProviderMetricSource {
		return new ProviderMetricSource(
			providers: $container->get(AppProviderResolver::class),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end providerMetricSource()
}//end class
