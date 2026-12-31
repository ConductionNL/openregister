<?php

/**
 * The registry, router, validator and outbound client factories of the integration component.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers the integration registry, the external integration router, the
 * property reference validators, the leaf registry, the built-in providers and
 * the proxy-aware outbound client in the DI container.
 *
 * IntegrationWiring::register() calls registerRegistry() once.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
final class IntegrationRegistryFactories {

	/**
	 * Register the integration registry, the router, the validators, the leaf
	 * registry and the built-in providers, in that order.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function registerRegistry(IRegistrationContext $context): void {
		$this->registerRegistryAndRouter(context: $context);
		$this->registerValidators(context: $context);
		$this->registerLeafRegistry(context: $context);
		$this->registerBuiltinIntegrationProviders(context: $context);
	}//end registerRegistry()

	/**
	 * Register the shared IntegrationRegistry and the ExternalIntegrationRouter.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerRegistryAndRouter(IRegistrationContext $context): void {
		$context->registerService(
			IntegrationRegistry::class,
			static fn (ContainerInterface $container) => new IntegrationRegistry(logger: $container->get('Psr\Log\LoggerInterface'))
		);
		$context->registerService(
			ExternalIntegrationRouter::class,
			static fn (ContainerInterface $container) => new ExternalIntegrationRouter(
				appManager: $container->get('OCP\App\IAppManager'),
				container: $container,
				logger: $container->get('Psr\Log\LoggerInterface')
			)
		);
	}//end registerRegistryAndRouter()

	/**
	 * Register the two property-reference validators.
	 *
	 * PropertyReferenceTypeValidator is consumed by schema-property validation
	 * paths that opt in to the referenceType marker (AD-18); it stays separate
	 * from the entity-level validateLinkedTypesValue path so existing schemas
	 * keep validating exactly as before. PropertySemanticReferenceValidator
	 * validates the opt-in `referenceSemanticType` marker (ADR-048) as a
	 * well-formed absolute IRI.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerValidators(IRegistrationContext $context): void {
		$context->registerService(
			PropertyReferenceTypeValidator::class,
			static fn (ContainerInterface $container) => new PropertyReferenceTypeValidator(
				registry: $container->get(IntegrationRegistry::class),
			)
		);
		$context->registerService(
			PropertySemanticReferenceValidator::class,
			static fn (ContainerInterface $container) => new PropertySemanticReferenceValidator(
				jsonLd: $container->get(\OCA\OpenRegister\Kernel\Contracts\Core\AbsoluteIriCheckInterface::class),
			)
		);
	}//end registerValidators()

	/**
	 * Register the LeafRegistry, the cross-app leaf catalogue (ADR-066).
	 *
	 * It collects the leaves sibling apps contribute through
	 * RegisterLeafProvidersEvent, lazily on first read, and lands their data
	 * providers on the shared IntegrationRegistry so existing per-object
	 * routing reaches them.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerLeafRegistry(IRegistrationContext $context): void {
		$context->registerService(
			LeafRegistry::class,
			static fn (ContainerInterface $container) => new LeafRegistry(
				eventDispatcher: $container->get(\OCP\EventDispatcher\IEventDispatcher::class),
				integrationRegistry: $container->get(IntegrationRegistry::class),
				appManager: $container->get('OCP\App\IAppManager'),
				logger: $container->get('Psr\Log\LoggerInterface')
			)
		);
	}//end registerLeafRegistry()

	/**
	 * Register the integration providers and link services listed in
	 * BuiltinIntegrationServices so they resolve lazily from the container.
	 *
	 * The providers self-register with the IntegrationRegistry during
	 * `boot()` through `bootBuiltinIntegrationProviders()`.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	private function registerBuiltinIntegrationProviders(IRegistrationContext $context): void {
		foreach (array_keys(BuiltinIntegrationServices::factories()) as $class) {
			$context->registerService(
				$class,
				static function (ContainerInterface $container) use ($class) {
					return BuiltinIntegrationServices::build(container: $container, class: $class);
				}
			);
		}
	}//end registerBuiltinIntegrationProviders()
}//end class
