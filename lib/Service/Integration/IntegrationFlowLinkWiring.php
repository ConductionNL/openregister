<?php

/**
 * The flow link service registration of OpenRegister.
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

use OCA\OpenRegister\Service\FlowLinkPlatform;
use OCA\OpenRegister\Service\FlowLinkService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * The flow link service of the integration area, built with its platform bundle.
 *
 * IntegrationSeamWiring::registerSeams() builds it with new and calls register() once.
 *
 * @spec openspec/specs/integration-flow/spec.md
 */
final class IntegrationFlowLinkWiring {

	/**
	 * Register the FlowLinkService, built with its platform bundle.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-flow/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerService(FlowLinkService::class, $this->buildFlowLinkService(...));
	}//end register()

	/**
	 * Build the FlowLinkService with its platform bundle.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return FlowLinkService
	 *
	 * @spec openspec/specs/integration-flow/spec.md
	 */
	private function buildFlowLinkService(ContainerInterface $container): FlowLinkService {
		return new FlowLinkService(
			platform: new FlowLinkPlatform(
				flowLinkMapper: $container->get(\OCA\OpenRegister\Db\FlowLinkMapperInterface::class),
				db: $container->get(\OCP\IDBConnection::class),
				appManager: $container->get(\OCP\App\IAppManager::class)
			),
			userSession: $container->get(\OCP\IUserSession::class),
			groupManager: $container->get(\OCP\IGroupManager::class),
			logger: $container->get(\Psr\Log\LoggerInterface::class)
		);
	}//end buildFlowLinkService()
}//end class
