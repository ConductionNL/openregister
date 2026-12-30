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

use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers the OCS capabilities and the integrations capability service.
 *
 * Application::register() calls register() once.
 */
final class CapabilityRegistrar {

	/**
	 * The capabilities, in the order Nextcloud lists them.
	 *
	 * - UrnCapability.
	 * - IntegrationsCapability: surfaces the registry through the OCS capabilities
	 *   endpoint, role-redacted per AD-17.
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
		IntegrationsCapability::class,
		PlatformCapability::class,
		SearchScopesCapabilityOnDemand::class,
		AuthorizationCapability::class,
		SearchCapability::class,
	];

	/**
	 * Register the services two capabilities are built from, then every capability.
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
			IntegrationsCapability::class,
			static fn (ContainerInterface $container): IntegrationsCapability => self::integrationsCapability(container: $container)
		);
		$context->registerService(
			SearchScopesCapabilityOnDemand::class,
			static fn (ContainerInterface $container): SearchScopesCapabilityOnDemand => new SearchScopesCapabilityOnDemand(container: $container)
		);
		foreach (self::CAPABILITIES as $capability) {
			$context->registerCapability($capability);
		}
	}//end register()

	/**
	 * The integrations capability, built from the container.
	 *
	 * The cache keeps the semantic provider rows per reader, because Nextcloud
	 * renders the capabilities into every page.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return IntegrationsCapability
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function integrationsCapability(ContainerInterface $container): IntegrationsCapability {
		return new IntegrationsCapability(
			registry: $container->get(\OCA\OpenRegister\Service\Integration\IntegrationCatalogueInterface::class),
			userSession: $container->get('OCP\IUserSession'),
			groupManager: $container->get('OCP\IGroupManager'),
			services: new IntegrationsCapabilityServices(
				appManager: $container->get('OCP\App\IAppManager'),
				leafRegistry: $container->get(\OCA\OpenRegister\Kernel\Contracts\Integrations\LeafRegistryInterface::class),
				semanticProviders: $container->get(\OCA\OpenRegister\Kernel\Contracts\SemanticProvidersInterface::class),
				cache: $container->get('OCP\ICacheFactory')->createDistributed(IntegrationsCapability::CACHE_PREFIX),
				l10nFactory: $container->get('OCP\L10N\IFactory')
			)
		);
	}//end integrationsCapability()
}//end class
