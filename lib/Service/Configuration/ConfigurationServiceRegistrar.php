<?php

/**
 * The configuration, settings and deployment service registrations of OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;
use OCA\OpenRegister\Kernel\Contracts\Search\SearchBackendSettingsInterface;
use OCA\OpenRegister\Listener\ReferenceCardDeclarationCheckListener;
use OCA\OpenRegister\Listener\Registrar\ConfigurationListenerRegistrar;
use OCA\OpenRegister\Service\Settings\SearchBackendHandler;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the configuration, settings and configuration deployment services:
 * import and export handlers, the GitHub and GitLab handlers, the settings
 * services and the deployment services. Their factories live in
 * ConfigurationServiceFactories.
 *
 * Application::register() calls register() once.
 *
 * @spec openspec/specs/configuration-deployment/spec.md
 */
final class ConfigurationServiceRegistrar {

	/**
	 * Register configuration-related services, and the Configuration area's own listeners.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The factory list and the listener registrar are static: nothing to inject at registration.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public static function register(IRegistrationContext $context): void {
		foreach (ConfigurationServiceFactories::all() as [$serviceId, $factory]) {
			$context->registerService($serviceId, $factory);
		}

		// The search settings API reads the search backend settings through Search's contract.
		(new DirectServiceAliases())->alias(context: $context, alias: SearchBackendSettingsInterface::class, target: SearchBackendHandler::class);

		// The reference-card declaration check runs inside the schema save, in its slot of SchemaDeclarationOrder.
		$context->registerEventListener(SchemaDeclarationChecksEvent::class, ReferenceCardDeclarationCheckListener::class);

		// The Configuration area subscribes its own listeners here, from its own
		// registrar: their events have no listener from another area.
		ConfigurationListenerRegistrar::register(context: $context);
	}//end register()
}//end class
