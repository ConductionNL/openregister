<?php

/**
 * The AppHost health, metrics and readiness controllers of OpenRegister.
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

use OCA\OpenRegister\AppHost\Controller\GenericHealthController;
use OCA\OpenRegister\AppHost\Controller\GenericMetricsController;
use OCA\OpenRegister\AppHost\Controller\GenericReadinessController;
use OCA\OpenRegister\AppHost\Observability\HealthCheckExecutor;
use OCA\OpenRegister\AppHost\Observability\ManifestLoader;
use OCA\OpenRegister\AppHost\Observability\MetricsAccessGuard;
use OCA\OpenRegister\AppHost\Observability\MetricsEngine;
use OCA\OpenRegister\AppHost\Observability\StorageHealthChecks;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers the generic health, metrics and readiness controllers of the hosting app.
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */
final class ObservabilityControllerWiring {
	/**
	 * Register the three controllers under their AppHost service names.
	 *
	 * @param IRegistrationContext $context The registration context.
	 * @param string               $appId   The id of the hosting app.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	public static function register(IRegistrationContext $context, string $appId): void {
		$context->registerService(
			name: 'AppHost\\Controller\\GenericHealthController',
			factory: static fn (ContainerInterface $container) => self::healthController(container: $container, appId: $appId)
		);
		$context->registerService(
			name: 'AppHost\\Controller\\GenericMetricsController',
			factory: static fn (ContainerInterface $container) => self::metricsController(container: $container, appId: $appId)
		);
		$context->registerService(
			name: 'AppHost\\Controller\\GenericReadinessController',
			factory: static fn (ContainerInterface $container) => self::readinessController(container: $container, appId: $appId)
		);
	}//end register()

	/**
	 * Build the health controller.
	 *
	 * @param ContainerInterface $container The DI container.
	 * @param string             $appId     The id of the hosting app.
	 *
	 * @return GenericHealthController
	 */
	private static function healthController(ContainerInterface $container, string $appId): GenericHealthController {
		return new GenericHealthController(
			appName: $appId,
			request: $container->get('OCP\IRequest'),
			manifestLoader: $container->get(ManifestLoader::class),
			executor: $container->get(HealthCheckExecutor::class)
		);
	}//end healthController()

	/**
	 * Build the metrics controller.
	 *
	 * @param ContainerInterface $container The DI container.
	 * @param string             $appId     The id of the hosting app.
	 *
	 * @return GenericMetricsController
	 */
	private static function metricsController(ContainerInterface $container, string $appId): GenericMetricsController {
		return new GenericMetricsController(
			appName: $appId,
			request: $container->get('OCP\IRequest'),
			manifestLoader: $container->get(ManifestLoader::class),
			engine: $container->get(MetricsEngine::class),
			accessGuard: $container->get(MetricsAccessGuard::class)
		);
	}//end metricsController()

	/**
	 * Build the readiness controller.
	 *
	 * @param ContainerInterface $container The DI container.
	 * @param string             $appId     The id of the hosting app.
	 *
	 * @return GenericReadinessController
	 */
	private static function readinessController(ContainerInterface $container, string $appId): GenericReadinessController {
		return new GenericReadinessController(
			appName: $appId,
			request: $container->get('OCP\IRequest'),
			appManager: $container->get('OCP\App\IAppManager'),
			storage: $container->get(StorageHealthChecks::class)
		);
	}//end readinessController()
}//end class
