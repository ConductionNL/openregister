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

use OCA\OpenRegister\Kernel\Contracts\QueryTimerInterface;
use OCA\OpenRegister\Service\Observability\DatabaseQueryTimer;
use OCA\OpenRegister\Service\Observability\OpenRegisterHealthChecks;
use OCA\OpenRegister\Service\Observability\OpenRegisterMetricsProvider;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;

/**
 * The wiring behind ObservabilityRegistrar.
 *
 * ObservabilityRegistrar keeps the public entry points and delegates each of them here.
 *
 * Registers the AppHost observability services: the engine (ObservabilityEngineWiring),
 * OpenRegister's own providers, the query timer alias and the health, metrics and
 * readiness controllers (ObservabilityControllerWiring).
 *
 * Application::register() calls register() once.
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */
final class ObservabilityWiring {

	/**
	 * Register the AppHost declarative observability engine (ADR-040).
	 *
	 * Wires the manifest loader, the health-check executor, the four metric
	 * sources, the Prometheus renderer and the metrics engine. The generic
	 * controllers are auto-resolved by Nextcloud's container (their `$appName`
	 * is supplied by the alias registration in each adopting leaf app's own
	 * Application.php). Services that need the DI container itself (lazy
	 * orAvailable + IMetricsProvider/IHealthCheckProvider alias discovery) get
	 * explicit factory closures; the rest auto-wire.
	 *
	 * @param IRegistrationContext $context The registration context.
	 * @param string               $appId   The id of the hosting app.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	public static function register(IRegistrationContext $context, string $appId): void {
		ObservabilityEngineWiring::register(context: $context);

		self::registerOwnProviders(context: $context, appId: $appId);

		// The object mapper (Core) times its queries through the Kernel contract.
		(new DirectServiceAliases())->alias(context: $context, alias: QueryTimerInterface::class, target: DatabaseQueryTimer::class);
		ObservabilityEngineWiring::registerMetricsEngine(context: $context);

		ObservabilityControllerWiring::register(context: $context, appId: $appId);
	}//end register()

	/**
	 * Register OpenRegister's own metrics and health-check providers under the aliases the sources look up.
	 *
	 * @param IRegistrationContext $context The registration context.
	 * @param string               $appId   The id of the hosting app.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-observability/spec.md
	 */
	private static function registerOwnProviders(IRegistrationContext $context, string $appId): void {
		// OpenRegister's own IMetricsProvider, under the alias
		// ProviderMetricSource looks up for this app id. It carries the
		// metrics the declarative kinds cannot express because they compare
		// with the clock: overdue tasks (COALESCE(due_at, expires_at) < now)
		// and queued webhook retries (next_retry_at > now), while a
		// tableCount filter compares one column to a literal. Registered here, in OR's own
		// container, because the source resolves the alias from the CALLING
		// app's container (#390) and OR is the calling app when it scrapes
		// itself.
		$context->registerService(
			\OCA\OpenRegister\AppHost\IMetricsProvider::class . '::' . $appId,
			function (ContainerInterface $container) {
				return $container->get(OpenRegisterMetricsProvider::class);
			}
		);

		// OpenRegister's own IHealthCheckProvider, under the alias the health
		// executor looks up for this app id: the search index, webhook
		// delivery and database latency checks, all of degraded severity.
		$context->registerService(
			\OCA\OpenRegister\AppHost\IHealthCheckProvider::class . '::' . $appId,
			function (ContainerInterface $container) {
				return $container->get(OpenRegisterHealthChecks::class);
			}
		);
	}//end registerOwnProviders()
}//end class
