<?php

/**
 * How OpenRegister builds its RegisterMapper.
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

use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use Psr\Container\ContainerInterface;

/**
 * Builds the RegisterMapper with its tenancy and services bundles.
 *
 * MapperWiring builds it with new and registers build() as the RegisterMapper factory.
 *
 * @spec exclude Container wiring; the RegisterMapper carries its own specs.
 */
final class RegisterMapperWiring {

	/**
	 * Build the RegisterMapper.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return RegisterMapper The mapper.
	 *
	 * @spec exclude Container wiring; the RegisterMapper carries its own specs.
	 */
	public function build(ContainerInterface $container): RegisterMapper {
		// Resolved in constructor order: the registrar test pins the order the container is asked.
		[$db, $schemaMapper, $eventDispatcher] = $this->head(container: $container);

		return new RegisterMapper(
			db: $db,
			tenancy: $this->tenancy(container: $container),
			appConfig: $container->get('OCP\IAppConfig'),
			services: new RegisterMapperServices(
				schemaMapper: $schemaMapper,
				container: $container,
				eventDispatcher: $eventDispatcher,
				// Explicitly wired: this factory overrides autowiring, so an
				// argument omitted here is never supplied at all. That is how
				// RegisterMapper ran with four dead logging branches
				// (openregister#2820).
				logger: $container->get('Psr\Log\LoggerInterface')
			)
		);
	}//end build()

	/**
	 * The connection, schema mapper and event dispatcher, asked for in that order.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return array{0: mixed, 1: mixed, 2: mixed} The three services.
	 *
	 * @spec exclude Container wiring; the RegisterMapper carries its own specs.
	 */
	private function head(ContainerInterface $container): array {
		return [
			$container->get('OCP\IDBConnection'),
			$container->get(SchemaMapperInterface::class),
			$container->get('OCP\EventDispatcher\IEventDispatcher'),
		];
	}//end head()

	/**
	 * The RegisterMapper's organisation and user tenancy.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return TenancyServices The tenancy services.
	 *
	 * @spec exclude Container wiring; the RegisterMapper carries its own specs.
	 */
	private function tenancy(ContainerInterface $container): TenancyServices {
		return new TenancyServices(
			organisationMapper: $container->get(OrganisationMapperInterface::class),
			userSession: $container->get('OCP\IUserSession'),
			groupManager: $container->get('OCP\IGroupManager')
		);
	}//end tenancy()
}//end class
