<?php

/**
 * The AppHost health, metrics and readiness controller registrations of OpenRegister.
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
 * Binds the generic health, metrics and readiness controllers of the hosting app.
 *
 * ObservabilityWiring builds it with new and calls register() once.
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */
final class ObservabilityControllerWiring {

	/**
	 * Self-dogfood the GET /api/health and /api/metrics routes at the
	 * generic AppHost controllers.
	 *
	 * The appinfo/routes.php file aliases these URLs
	 * to route names 'AppHost\Controller\GenericMetrics#index' /
	 * 'AppHost\Controller\GenericHealth#index' — NC's RouteParser turns
	 * that into the literal DI lookup key
	 * 'AppHost\Controller\GenericHealthController' (buildControllerName()
	 * appends 'Controller' to the route-name segment verbatim; it does
	 * NOT prefix the app namespace for a route name that already
	 * contains a backslash). Without an explicit binding under that
	 * exact key, \OC\AppFramework\App::main() failed to resolve the
	 * controller, was caught as a QueryException, and — because the
	 * string coincidentally contains '\Controller\' — misread as "a
	 * global route pointing at a disabled app", surfacing as a 503
	 * "App controller is not enabled" HTML error page instead of the
	 * health/metrics JSON contract (ADR-006). Every OTHER AppHost route
	 * (dashboard/preferences/settings) is bound this same way, per
	 * controller, by \OCA\OpenRegister\AppHost\Bootstrap for LEAF apps
	 * that call Bootstrap::register(); OpenRegister's own self-adoption
	 * never calls Bootstrap::register() and must bind these three
	 * controllers (health, metrics, readiness) directly.
	 *
	 * @param IRegistrationContext $context The registration context.
	 * @param string               $appId   The id of the hosting app.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	public function register(IRegistrationContext $context, string $appId): void {
		// The keys are the literal service keys the routes name: GET /api/ready
		// ('AppHost\Controller\GenericReadiness#index') needs the same literal key, or it answers 503.
		$context->registerService(
			name: 'AppHost\\Controller\\GenericHealthController',
			factory: fn (ContainerInterface $container) => $this->healthController(container: $container, appId: $appId)
		);
		$context->registerService(
			name: 'AppHost\\Controller\\GenericMetricsController',
			factory: fn (ContainerInterface $container) => $this->metricsController(container: $container, appId: $appId)
		);
		$context->registerService(
			name: 'AppHost\\Controller\\GenericReadinessController',
			factory: fn (ContainerInterface $container) => $this->readinessController(container: $container, appId: $appId)
		);
	}//end register()

	/**
	 * Build the generic health controller for the hosting app.
	 *
	 * @param ContainerInterface $container The DI container.
	 * @param string             $appId     The id of the hosting app.
	 *
	 * @return GenericHealthController
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	private function healthController(ContainerInterface $container, string $appId): GenericHealthController {
		return new GenericHealthController(
			appName: $appId,
			request: $container->get('OCP\IRequest'),
			manifestLoader: $container->get(ManifestLoader::class),
			executor: $container->get(HealthCheckExecutor::class)
		);
	}//end healthController()

	/**
	 * Build the generic metrics controller for the hosting app.
	 *
	 * @param ContainerInterface $container The DI container.
	 * @param string             $appId     The id of the hosting app.
	 *
	 * @return GenericMetricsController
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	private function metricsController(ContainerInterface $container, string $appId): GenericMetricsController {
		return new GenericMetricsController(
			appName: $appId,
			request: $container->get('OCP\IRequest'),
			manifestLoader: $container->get(ManifestLoader::class),
			engine: $container->get(MetricsEngine::class),
			accessGuard: $container->get(MetricsAccessGuard::class)
		);
	}//end metricsController()

	/**
	 * Build the generic readiness controller for the hosting app.
	 *
	 * @param ContainerInterface $container The DI container.
	 * @param string             $appId     The id of the hosting app.
	 *
	 * @return GenericReadinessController
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	private function readinessController(ContainerInterface $container, string $appId): GenericReadinessController {
		return new GenericReadinessController(
			appName: $appId,
			request: $container->get('OCP\IRequest'),
			appManager: $container->get('OCP\App\IAppManager'),
			storage: $container->get(StorageHealthChecks::class)
		);
	}//end readinessController()
}//end class
