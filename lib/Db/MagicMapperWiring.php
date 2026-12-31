<?php

/**
 * The MagicMapper registration of OpenRegister.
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

use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Builds the MagicMapper and its three constructor bundles.
 *
 * Split out of MapperWiring, which registers this factory for MagicMapper.
 */
final class MagicMapperWiring {

	/**
	 * Register the MagicMapper factory.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerService(MagicMapper::class, $this->magicMapper(...));
	}//end register()

	/**
	 * Build the MagicMapper.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return MagicMapper The mapper.
	 */
	private function magicMapper(ContainerInterface $container): MagicMapper {
		return new MagicMapper(
			db: $container->get('OCP\IDBConnection'),
			lookups: $this->magicLookups(container: $container),
			identity: $this->magicIdentity(container: $container),
			runtime: $this->magicRuntime(container: $container)
		);
	}//end magicMapper()

	/**
	 * The MagicMapper's schema and register lookups.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return MagicMapperLookups The lookups.
	 */
	private function magicLookups(ContainerInterface $container): MagicMapperLookups {
		return new MagicMapperLookups(
			schemaMapper: $container->get(SchemaMapperInterface::class),
			registerMapper: $container->get(RegisterMapperInterface::class),
			container: $container
		);
	}//end magicLookups()

	/**
	 * The MagicMapper's user and group services.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return MagicMapperIdentity The identity services.
	 */
	private function magicIdentity(ContainerInterface $container): MagicMapperIdentity {
		return new MagicMapperIdentity(
			userSession: $container->get('OCP\IUserSession'),
			groupManager: $container->get('OCP\IGroupManager'),
			userManager: $container->get('OCP\IUserManager')
		);
	}//end magicIdentity()

	/**
	 * The MagicMapper's configuration, events and logging.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return MagicMapperRuntime The runtime services.
	 */
	private function magicRuntime(ContainerInterface $container): MagicMapperRuntime {
		return new MagicMapperRuntime(
			config: $container->get('OCP\IConfig'),
			appConfig: $container->get('OCP\IAppConfig'),
			eventDispatcher: $container->get('OCP\EventDispatcher\IEventDispatcher'),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end magicRuntime()
}//end class
