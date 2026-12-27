<?php

/**
 * The AppHost metric sources of OpenRegister.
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
use OCA\OpenRegister\AppHost\Observability\MetricSources;
use OCA\OpenRegister\AppHost\Observability\Source\AppConfigMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\ObjectMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\ProviderMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\TableMetricSource;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers the four metric sources of the AppHost metrics engine and bundles them.
 *
 * ObservabilityEngineWiring calls register() and hands metricSources() to the engine.
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */
final class ObservabilitySourceWiring {
	/**
	 * Register the object, table, app config and provider metric sources.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	public static function register(IRegistrationContext $context): void {
		$context->registerService(ObjectMetricSource::class, self::objectMetricSource(...));
		$context->registerService(TableMetricSource::class, self::tableMetricSource(...));
		$context->registerService(AppConfigMetricSource::class, self::appConfigMetricSource(...));
		$context->registerService(ProviderMetricSource::class, self::providerMetricSource(...));
	}//end register()

	/**
	 * The four registered sources, bundled for the metrics engine.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return MetricSources
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	public static function metricSources(ContainerInterface $container): MetricSources {
		return new MetricSources(
			object: $container->get(ObjectMetricSource::class),
			table: $container->get(TableMetricSource::class),
			appConfig: $container->get(AppConfigMetricSource::class),
			provider: $container->get(ProviderMetricSource::class)
		);
	}//end metricSources()

	/**
	 * Build the object metric source.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return ObjectMetricSource
	 */
	private static function objectMetricSource(ContainerInterface $container): ObjectMetricSource {
		return new ObjectMetricSource(
			objectService: $container->get(ObjectOperationsInterface::class),
			lookups: $container->get(SchemaScopeLookups::class)
		);
	}//end objectMetricSource()

	/**
	 * Build the table metric source.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return TableMetricSource
	 */
	private static function tableMetricSource(ContainerInterface $container): TableMetricSource {
		return new TableMetricSource(
			db: $container->get('OCP\IDBConnection'),
			logger: $container->get('Psr\Log\LoggerInterface'),
			cacheFactory: $container->get('OCP\ICacheFactory')
		);
	}//end tableMetricSource()

	/**
	 * Build the app config metric source.
	 *
	 * @param ContainerInterface $container The DI container.
	 *
	 * @return AppConfigMetricSource
	 */
	private static function appConfigMetricSource(ContainerInterface $container): AppConfigMetricSource {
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
	 */
	private static function providerMetricSource(ContainerInterface $container): ProviderMetricSource {
		return new ProviderMetricSource(
			providers: $container->get(AppProviderResolver::class),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end providerMetricSource()
}//end class
