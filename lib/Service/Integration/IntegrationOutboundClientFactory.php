<?php

/**
 * The proxy-aware outbound client binding of OpenRegister.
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
use OCA\OpenRegister\Service\Outbound\OutboundClientFactory;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Binds this app's IClientService to the proxy-aware outbound client factory.
 *
 * IntegrationWiring::registerOutboundClient() calls register() once.
 *
 * @spec openspec/specs/api-surface-governance/spec.md#requirement-the-instance-answers-the-well-known-paths-and-honours-an-administered-proxy-req-avs-004
 */
final class IntegrationOutboundClientFactory {

	/**
	 * Bind this app's IClientService to the proxy-aware outbound client factory.
	 *
	 * Every outbound call this app makes goes through the administered
	 * proxy (api-as-a-versioned-surface, design D-6). Most gemeenten have
	 * no direct egress, so a call that bypasses the proxy does not fail
	 * visibly: it works on a developer's laptop and times out in
	 * production.
	 *
	 * 🔑 BOUND UNDER `IClientService` RATHER THAN MIGRATING CALL SITES.
	 * This app creates clients from fourteen files across twenty call
	 * sites. Editing all twenty would leave the guarantee resting on
	 * nobody ever adding a twenty-first, which is exactly the failure D-6
	 * names. Overriding the binding means every existing call site is
	 * untouched and every future one is covered by construction.
	 *
	 * The override is scoped to this app's container: nothing resolved
	 * outside OpenRegister sees it. IntegrationRegistrar::register() calls
	 * this right after register().
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) OCP\Server::get is the public accessor for the server's own binding (see the inline note).
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-the-instance-answers-the-well-known-paths-and-honours-an-administered-proxy-req-avs-004
	 */
	public function registerOutboundClient(IRegistrationContext $context): void {
		$context->registerService(\OCP\Http\Client\IClientService::class, $this->buildOutboundClientFactory(...));
	}//end registerOutboundClient()

	/**
	 * Build the proxy-aware outbound client factory around the server's own client service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return \OCP\Http\Client\IClientService
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) OCP\Server::get is the public accessor for the server's own binding (see the inline note).
	 */
	private function buildOutboundClientFactory(ContainerInterface $container): \OCP\Http\Client\IClientService {
		// 🔴 The inner client comes from the SERVER container, not from
		// `$container`. Asking the app container for `IClientService`
		// here would resolve to this very factory and recurse until the
		// stack runs out. `OCP\Server::get()` is the public accessor
		// for the server's own binding, and it is what reaches past
		// the override we are installing.
		// phpcs:ignore CustomSniffs.Nextcloud.NoServiceLocator.GlobalContainerLookup -- the server's own binding, see the note above.
		$serverClients = \OCP\Server::get(\OCP\Http\Client\IClientService::class);
		return new OutboundClientFactory(
			clientService: $serverClients,
			proxy: $container->get(\OCA\OpenRegister\Service\Outbound\ProxySettingsInterface::class),
			breakers: $container->get(\OCA\OpenRegister\Kernel\Contracts\Integrations\OutboundBreakerInterface::class),
		);
	}//end buildOutboundClientFactory()
}//end class
