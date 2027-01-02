<?php

/**
 * IntegrationsBootstrap: the entry Application calls to register and boot the Integrations component.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers and boots the Integrations component.
 *
 * The registrations and boot steps themselves are IntegrationRegistrar. This
 * class is the Integrations area's small entry into them, so the application
 * names this class and not the registrar. Application keeps calling the boot
 * steps at the same points as before, because their order relative to the
 * other components' boot steps matters.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) IntegrationRegistrar is a stateless boot-time registration step, like the others Application calls.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
 */
final class IntegrationsBootstrap {

	/**
	 * Register the container services of the Integrations component.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public static function register(IRegistrationContext $context): void {
		IntegrationRegistrar::register(context: $context);
	}//end register()

	/**
	 * Install the built-in provider loader on the integration registry.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public static function boot($server): void {
		IntegrationRegistrar::boot(server: $server);
	}//end boot()

	/**
	 * Install the lazy leaf loader on the integration registry.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public static function bootLeafRegistry($server): void {
		IntegrationRegistrar::bootLeafRegistry(server: $server);
	}//end bootLeafRegistry()

	/**
	 * Add the Integrations object-source providers, after the built-in ones.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public static function bootObjectSources($server): void {
		IntegrationRegistrar::bootObjectSources(server: $server);
	}//end bootObjectSources()

	/**
	 * Register the federation provider when a federation stack is present.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public static function bootFederation($server): void {
		IntegrationRegistrar::bootFederation(server: $server);
	}//end bootFederation()
}//end class
