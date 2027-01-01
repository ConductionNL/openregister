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

use OCA\OpenRegister\Db\ConfigurationMapperRegistrar;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;
use OCA\OpenRegister\Kernel\Contracts\Search\SearchBackendSettingsInterface;
use OCA\OpenRegister\Listener\ReferenceCardDeclarationCheckListener;
use OCA\OpenRegister\Listener\Registrar\ConfigurationListenerRegistrar;
use OCA\OpenRegister\Service\ContractBindingsRegistrar;
use OCA\OpenRegister\Service\Settings\SearchBackendHandler;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the configuration, settings and configuration deployment services:
 * import and export handlers, the GitHub and GitLab handlers, the settings
 * services and the deployment services. Their factories live in
 * ConfigurationServiceFactories.
 *
 * It is also the Configuration area's one entry for the app bootstrap (ADR-013: lib/AppInfo
 * references one registrar per component). Application::register() calls contracts(), mappers()
 * and register() at the three points where it used to call ContractBindingsRegistrar,
 * ConfigurationMapperRegistrar and this registrar, so the registration order does not change.
 *
 * @spec openspec/specs/configuration-deployment/spec.md
 */
final class ConfigurationServiceRegistrar {

	/**
	 * Bind the contracts other components type-hint to their services.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The area registrars are static: nothing to inject at registration.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public static function contracts(IRegistrationContext $context): void {
		ContractBindingsRegistrar::register(context: $context);
	}//end contracts()

	/**
	 * Register the Configuration area's mappers and bind them to their interfaces.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The area registrars are static: nothing to inject at registration.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public static function mappers(IRegistrationContext $context): void {
		ConfigurationMapperRegistrar::register(context: $context);
	}//end mappers()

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
		(new DirectServiceAliases())->aliasAll(context: $context, bindings: [SearchBackendSettingsInterface::class => SearchBackendHandler::class]);

		// The reference-card declaration check runs inside the schema save, in its slot of SchemaDeclarationOrder.
		$context->registerEventListener(SchemaDeclarationChecksInterface::class, ReferenceCardDeclarationCheckListener::class);

		// The Configuration area subscribes its own listeners here, from its own
		// registrar: their events have no listener from another area.
		ConfigurationListenerRegistrar::register(context: $context);
	}//end register()
}//end class
