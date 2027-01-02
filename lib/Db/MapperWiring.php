<?php

/**
 * The mapper registrations of OpenRegister.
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
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;


/**
 * The wiring behind MapperRegistrar.
 *
 * MapperRegistrar keeps the public entry points and delegates each of them here.
 *
 * Registers the mappers that are built by hand rather than autowired.
 *
 * Application::register() calls register() once.
 */
final class MapperWiring {

	/**
	 * Register the schema, register and magic mappers.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public static function register(IRegistrationContext $context): void {
		$context->registerService(SchemaMapper::class, self::schemaMapper(...));
		$context->registerService(RegisterMapper::class, self::registerMapper(...));
		(new MagicMapperWiring())->register(context: $context);
	}//end register()

	/**
	 * Build the SchemaMapper.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return SchemaMapper The mapper.
	 */
	private static function schemaMapper(ContainerInterface $container): SchemaMapper {
		// Resolved in constructor order: the registrar test pins the order the container is asked.
		$db    = $container->get('OCP\IDBConnection');
		$early = [
			'eventDispatcher' => $container->get('OCP\EventDispatcher\IEventDispatcher'),
			'validator'       => $container->get(PropertyValidatorHandlerInterface::class),
		];
		$tenancy   = self::tenancy(container: $container);
		$appConfig = $container->get('OCP\IAppConfig');

		return new SchemaMapper(
			db: $db,
			tenancy: $tenancy,
			appConfig: $appConfig,
			services: self::schemaMapperServices(container: $container, early: $early)
		);
	}//end schemaMapper()

	/**
	 * The SchemaMapper's collaborators, the ones resolved before the tenancy first.
	 *
	 * @param ContainerInterface  $container The container.
	 * @param array<string,mixed> $early     The event dispatcher and the property validator, already resolved.
	 *
	 * @return SchemaMapperServices The collaborators.
	 */
	private static function schemaMapperServices(ContainerInterface $container, array $early): SchemaMapperServices {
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
	 * Build the RegisterMapper.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return RegisterMapper The mapper.
	 */
	private static function registerMapper(ContainerInterface $container): RegisterMapper {
		// Resolved in constructor order: the registrar test pins the order the container is asked.
		$db    = $container->get('OCP\IDBConnection');
		$early = [
			'schemaMapper'    => $container->get(SchemaMapperInterface::class),
			'eventDispatcher' => $container->get('OCP\EventDispatcher\IEventDispatcher'),
		];
		$tenancy   = self::tenancy(container: $container);
		$appConfig = $container->get('OCP\IAppConfig');

		return new RegisterMapper(
			db: $db,
			tenancy: $tenancy,
			appConfig: $appConfig,
			services: self::registerMapperServices(container: $container, early: $early)
		);
	}//end registerMapper()

	/**
	 * The RegisterMapper's collaborators, the ones resolved before the tenancy first.
	 *
	 * @param ContainerInterface  $container The container.
	 * @param array<string,mixed> $early     The schema mapper and the event dispatcher, already resolved.
	 *
	 * @return RegisterMapperServices The collaborators.
	 */
	private static function registerMapperServices(ContainerInterface $container, array $early): RegisterMapperServices {
		return new RegisterMapperServices(
			schemaMapper: $early['schemaMapper'],
			container: $container,
			eventDispatcher: $early['eventDispatcher'],
			// Explicitly wired: this factory overrides autowiring, so an
			// argument omitted here is never supplied at all. That is how
			// RegisterMapper ran with four dead logging branches
			// (openregister#2820).
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end registerMapperServices()

	/**
	 * The tenancy collaborators both mappers take: the organisation mapper, the user session and the group manager.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return TenancyServices The tenancy collaborators.
	 */
	private static function tenancy(ContainerInterface $container): TenancyServices {
		return new TenancyServices(
			organisationMapper: $container->get(OrganisationMapperInterface::class),
			userSession: $container->get('OCP\IUserSession'),
			groupManager: $container->get('OCP\IGroupManager')
		);
	}//end tenancy()
}//end class
