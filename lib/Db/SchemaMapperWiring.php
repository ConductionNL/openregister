<?php

/**
 * The SchemaMapper's hand-built registration, and the tenancy collaborators the mappers share.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandlerInterface;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperOptions;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\Schema\DeclarationChecks;
use OCA\OpenRegister\Kernel\Contracts\Core\CalendarDateDeclarationCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ShaclShapesBodyCheckInterface;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use Psr\Container\ContainerInterface;

/**
 * Builds the SchemaMapper for MapperWiring, which registers it.
 *
 * Split out of MapperWiring so each class depends on fewer types.
 *
 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
 */
final class SchemaMapperWiring {

	/**
	 * Build the SchemaMapper.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return SchemaMapper The mapper.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public function build(ContainerInterface $container): SchemaMapper {
		// Resolved in constructor order: the registrar test pins the order the container is asked.
		$db    = $container->get('OCP\IDBConnection');
		$early = [
			'eventDispatcher' => $container->get('OCP\EventDispatcher\IEventDispatcher'),
			'validator'       => $container->get(PropertyValidatorHandlerInterface::class),
		];
		$tenancy   = $this->tenancy(container: $container);
		$appConfig = $container->get('OCP\IAppConfig');

		return new SchemaMapper(
			db: $db,
			tenancy: $tenancy,
			appConfig: $appConfig,
			services: $this->schemaMapperServices(container: $container, early: $early)
		);
	}//end build()

	/**
	 * The SchemaMapper's collaborators, the ones resolved before the tenancy first.
	 *
	 * @param ContainerInterface  $container The container.
	 * @param array<string,mixed> $early     The event dispatcher and the property validator, already resolved.
	 *
	 * @return SchemaMapperServices The collaborators.
	 */
	private function schemaMapperServices(ContainerInterface $container, array $early): SchemaMapperServices {
		return new SchemaMapperServices(
			eventDispatcher: $early['eventDispatcher'],
			validator: $early['validator'],
			logger: $container->get('Psr\Log\LoggerInterface'),
			options: new SchemaMapperOptions(
				cacheFactory: $container->get('OCP\ICacheFactory'),
				checks: new DeclarationChecks(
					calendarDates: $container->get(CalendarDateDeclarationCheckInterface::class),
					shapesBodies: $container->get(ShaclShapesBodyCheckInterface::class)
				)
			)
		);
	}//end schemaMapperServices()

	/**
	 * The tenancy collaborators both mappers take: the organisation mapper, the user session and the group manager.
	 *
	 * MapperWiring builds the RegisterMapper with them too.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return TenancyServices The tenancy collaborators.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public function tenancy(ContainerInterface $container): TenancyServices {
		return new TenancyServices(
			organisationMapper: $container->get(OrganisationMapperInterface::class),
			userSession: $container->get('OCP\IUserSession'),
			groupManager: $container->get('OCP\IGroupManager')
		);
	}//end tenancy()
}//end class
