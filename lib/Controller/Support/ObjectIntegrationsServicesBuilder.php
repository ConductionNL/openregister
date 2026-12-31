<?php

/**
 * OpenRegister object integrations services builder
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\IntegrationCatalogueInterface;
use OCA\OpenRegister\Service\Integration\IntegrationCreateIdempotency;
use Psr\Container\ContainerInterface;

/**
 * Builds the service bundle of the ObjectIntegrationsController from the container.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
final class ObjectIntegrationsServicesBuilder {
	/**
	 * Build the service bundle of the ObjectIntegrationsController.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ObjectIntegrationsControllerServices
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function build(ContainerInterface $container): ObjectIntegrationsControllerServices {
		return new ObjectIntegrationsControllerServices(
			domain: new ObjectIntegrationsDomain(
				registry: $container->get(IntegrationCatalogueInterface::class),
				objectService: $container->get(ObjectOperationsInterface::class),
				schemaMapper: $container->get(SchemaMapperInterface::class)
			),
			access: new ObjectIntegrationsAccess(
				visibility: $container->get(ObjectTimelineInterface::class),
				permissions: $container->get(ObjectAccessInterface::class)
			),
			logger: $container->get('Psr\Log\LoggerInterface'),
			idempotency: $container->get(IntegrationCreateIdempotency::class)
		);
	}//end build()
}//end class
