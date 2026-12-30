<?php

/**
 * IntegrationsCapabilityFactory: builds the integrations capability from the container.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use OCA\OpenRegister\Capabilities\IntegrationsCapability;
use OCA\OpenRegister\Capabilities\IntegrationsCapabilityServices;
use OCA\OpenRegister\Kernel\Contracts\Integrations\IntegrationCatalogueInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LeafRegistryInterface;
use OCA\OpenRegister\Kernel\Contracts\SemanticProvidersInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers the integrations capability service; CapabilityRegistrar registers the capability itself.
 *
 * @spec openspec/specs/integration-registry/spec.md#requirement-registered-integrations-must-be-advertised-via-ocs-capabilities
 */
final class IntegrationsCapabilityFactory {

	/**
	 * Register the factory of the integrations capability.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-registered-integrations-must-be-advertised-via-ocs-capabilities
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerService(
			IntegrationsCapability::class,
			static fn (ContainerInterface $container): IntegrationsCapability => self::build(container: $container)
		);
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
	 * @spec openspec/specs/integration-registry/spec.md#requirement-registered-integrations-must-be-advertised-via-ocs-capabilities
	 */
	public static function build(ContainerInterface $container): IntegrationsCapability {
		return new IntegrationsCapability(
			registry: $container->get(IntegrationCatalogueInterface::class),
			userSession: $container->get('OCP\IUserSession'),
			groupManager: $container->get('OCP\IGroupManager'),
			services: new IntegrationsCapabilityServices(
				appManager: $container->get('OCP\App\IAppManager'),
				leafRegistry: $container->get(LeafRegistryInterface::class),
				semanticProviders: $container->get(SemanticProvidersInterface::class),
				cache: $container->get('OCP\ICacheFactory')->createDistributed(IntegrationsCapability::CACHE_PREFIX),
				l10nFactory: $container->get('OCP\L10N\IFactory')
			)
		);
	}//end build()
}//end class
