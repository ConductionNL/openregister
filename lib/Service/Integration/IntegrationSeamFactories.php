<?php

/**
 * The seam factories of the integration component.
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
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\CredentialStoreResolver;
use OCA\OpenRegister\Service\Sync\SourceFetcherRegistry;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers the integration component's seams: the mail link reader and reply
 * resolution, the credential store, the source fetcher registry and the flow
 * link service.
 *
 * IntegrationWiring::register() calls registerSeams() once.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
final class IntegrationSeamFactories {

	/**
	 * Register the integration seams that need a factory: the published email-link read, the reply-thread resolve, the credential store and the
	 * source-fetcher registry.
	 *
	 * Each is integration work, so this area binds it rather than Core's
	 * ServiceRegistrar, which only names Core classes.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-credential-store-backend-resolution
	 */
	public function registerSeams(IRegistrationContext $context): void {
		(new IntegrationMailSeams())->registerMailSeams(context: $context);
		$this->registerCredentialStore(context: $context);

		// The data-sync source-fetcher registry; every fetcher, the built-in
		// REST/OpenRegister one included, arrives through
		// RegisterSourceFetchersEvent on first use.
		$context->registerService(SourceFetcherRegistry::class, $this->buildSourceFetcherRegistry(...));

		// The flow link service, built with its platform bundle.
		(new IntegrationFlowLinkFactory())->registerFlowLinkService(context: $context);
	}//end registerSeams()

	/**
	 * Register the credential store, chosen by the CredentialStoreResolver.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-credential-store-backend-resolution
	 */
	private function registerCredentialStore(IRegistrationContext $context): void {
		// Credential broker (credential-broker-service + credential-doriath-leaf):
		// bind the CredentialStore abstraction through the CredentialStoreResolver
		// (design D-A) — the Doriath application-vault leaf when the doriath app is
		// eligible (enabled + service classes + application-scoped seam methods +
		// OR self-registration), else the NC encrypted per-user vault leaf. The
		// broker and controller keep depending only on the CredentialStore
		// interface; this factory is the ONLY place the selection happens.
		$context->registerService(
			CredentialStore::class,
			static function (ContainerInterface $c) {
				return $c->get(CredentialStoreResolver::class)->resolve();
			}
		);
	}//end registerCredentialStore()

	/**
	 * Build the SourceFetcherRegistry service.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return SourceFetcherRegistry
	 */
	private function buildSourceFetcherRegistry(ContainerInterface $container): SourceFetcherRegistry {
		// Every fetcher, OpenRegister's own included, arrives through
		// RegisterSourceFetchersEvent on first use.
		return new SourceFetcherRegistry(
			fetchers: [],
			dispatcher: $container->get(\OCP\EventDispatcher\IEventDispatcher::class),
			logger: $container->get(\Psr\Log\LoggerInterface::class)
		);
	}//end buildSourceFetcherRegistry()
}//end class
