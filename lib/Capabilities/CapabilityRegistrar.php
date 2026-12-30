<?php

/**
 * The capability registrations of OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Capabilities
 * @package  OCA\OpenRegister\Capabilities
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Capabilities;

use OCA\OpenRegister\Kernel\Contracts\Integrations\IntegrationsCapabilityClass;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers the OCS capabilities and the service one of them is built from.
 *
 * Application::register() calls register() once.
 */
final class CapabilityRegistrar {

	/**
	 * The capabilities, in the order Nextcloud lists them.
	 *
	 * - UrnCapability.
	 * - IntegrationsCapability: surfaces the registry through the OCS capabilities
	 *   endpoint, role-redacted per AD-17. Integrations registers its factory
	 *   (IntegrationsCapabilityFactory); this list names it through the Kernel.
	 * - PlatformCapability: versions, limits, deep link patterns and the platform
	 *   integrations, with a block per claiming app (platform-capability).
	 * - SearchScopesCapabilityOnDemand: the scopes the unified search provider accepts
	 *   for the current user (content-search-index D-2). Nextcloud constructs every
	 *   capability on every page render, and the plain capability (excluded from the
	 *   page state) built the permission handler and the MagicMapper to do so.
	 * - AuthorizationCapability: the access scope kinds the engine enforces
	 *   (access-owner-and-condition-scopes).
	 * - SearchCapability: whether `_search` stems, and with which text search
	 *   configuration (search-dutch-language-quality).
	 *
	 * @var list<class-string>
	 */
	private const CAPABILITIES = [
		UrnCapability::class,
		IntegrationsCapabilityClass::NAME,
		PlatformCapability::class,
		SearchScopesCapabilityOnDemand::class,
		AuthorizationCapability::class,
		SearchCapability::class,
	];

	/**
	 * Register the service one capability is built from, then every capability.
	 *
	 * IntegrationRegistryRows (the admin page's Integrations tab) needs no
	 * registration: Nextcloud's container autowires it.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public static function register(IRegistrationContext $context): void {
		$context->registerService(
			SearchScopesCapabilityOnDemand::class,
			static fn (ContainerInterface $container): SearchScopesCapabilityOnDemand => new SearchScopesCapabilityOnDemand(container: $container)
		);
		foreach (self::CAPABILITIES as $capability) {
			$context->registerCapability($capability);
		}
	}//end register()
}//end class
