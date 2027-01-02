<?php

/**
 * The AppHost registrations of OpenRegister's own observability providers.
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

use OCA\OpenRegister\Service\Observability\OpenRegisterHealthChecks;
use OCA\OpenRegister\Service\Observability\OpenRegisterMetricsProvider;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers OpenRegister's own metrics and health-check providers under the aliases the sources look up.
 *
 * ObservabilityWiring builds it with new and calls register() once.
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */
final class ObservabilityProviderWiring {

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
	public function register(IRegistrationContext $context, string $appId): void {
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
	}//end register()
}//end class
