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
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Kernel\Contracts\Core\CalendarDateDeclarationCheckInterface;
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
		$context->registerService(RegisterMapper::class, (new RegisterMapperWiring())->build(...));
		$context->registerService(MagicMapper::class, (new MagicMapperWiring())->build(...));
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
		$db              = $container->get('OCP\IDBConnection');
		$eventDispatcher = $container->get('OCP\EventDispatcher\IEventDispatcher');
		$validator       = $container->get(PropertyValidatorHandlerInterface::class);
		$tenancy         = new TenancyServices(
			organisationMapper: $container->get(OrganisationMapperInterface::class),
			userSession: $container->get('OCP\IUserSession'),
			groupManager: $container->get('OCP\IGroupManager')
		);
		$appConfig       = $container->get('OCP\IAppConfig');

		return new SchemaMapper(
			db: $db,
			tenancy: $tenancy,
			appConfig: $appConfig,
			services: new SchemaMapperServices(
				eventDispatcher: $eventDispatcher,
				validator: $validator,
				logger: $container->get('Psr\Log\LoggerInterface'),
				cacheFactory: $container->get('OCP\ICacheFactory'),
				calendarDates: $container->get(CalendarDateDeclarationCheckInterface::class)
			)
		);
	}//end schemaMapper()
}//end class
