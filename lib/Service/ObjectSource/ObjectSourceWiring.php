<?php

/**
 * The object source registrations of OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Kernel\Contracts\Core\CredentialSecretReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\UserCalendarEventsInterface;
use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionService;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactory;
use OCA\OpenRegister\Service\Dbal\IntrospectionTools;
use OCA\OpenRegister\Service\Dbal\SqlTypeMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\TablesSchemaRetirementInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\UserTaskListInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;

/**
 * The wiring behind ObjectSourceRegistrar.
 *
 * ObjectSourceRegistrar keeps the public entry points and delegates each of them here.
 *
 * Registers the object source registry, the built-in object source providers
 * and the DBAL services they use, and adds those providers to the registry.
 *
 * Application::register() calls register() once; Application::boot() calls boot() once.
 */
final class ObjectSourceWiring {

	/**
	 * Stands for the container itself as a constructor argument.
	 */
	private const CONTAINER = '(container)';

	/**
	 * Contract => the service that implements it, for callers outside the Service component.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		TablesCatalogueInterface::class => TablesTableReader::class,
		TablesSchemaReconcilerInterface::class => TablesSchemaSyncService::class,
		TablesSchemaRetirementInterface::class => TablesSchemaSyncService::class,
	];

	/**
	 * The built-in object-source providers boot() adds to the registry, in order.
	 *
	 * @var array<int, class-string>
	 */
	private const BUILTIN_PROVIDERS = [
		CalDavVtodoObjectSourceProvider::class,
		UserDirectoryObjectSourceProvider::class,
		GroupObjectSourceProvider::class,
		OrganisationObjectSourceProvider::class,
		ContactsObjectSourceProvider::class,
		CalendarEventObjectSourceProvider::class,
		FilesObjectSourceProvider::class,
		DeckObjectSourceProvider::class,
		TalkObjectSourceProvider::class,
		CommentNoteObjectSourceProvider::class,
		FederatedObjectSourceProvider::class,
		TablesObjectSourceProvider::class,
		// Virtual registers (dbal-virtual-registers): external SQL databases over Doctrine DBAL.
		DbalObjectSourceProvider::class,
		// A saved view's rows as a read-only type (modelling-query-backed-type).
		\OCA\OpenRegister\Service\ObjectSource\ViewObjectSourceProvider::class,
	];

	/**
	 * The services register() adds, in order: per service, its constructor
	 * arguments by name and the container id each one is resolved from.
	 *
	 * A later registration of the same name replaces an earlier one, so the order matters.
	 *
	 * @var array<class-string, array<string, string>>
	 */
	private const SERVICES = [
		ObjectSourceRegistry::class => [
			'logger' => 'Psr\Log\LoggerInterface',
		],
		FederatedObjectSourceProvider::class => [
			'clientService' => 'OCP\Http\Client\IClientService',
			'logger'        => 'Psr\Log\LoggerInterface',
		],
		OptionalAppBridge::class => [
			'appManager' => 'OCP\App\IAppManager',
			'container'  => self::CONTAINER,
			'logger'     => 'Psr\Log\LoggerInterface',
		],
		CalDavVtodoObjectSourceProvider::class => [
			'taskService' => UserTaskListInterface::class,
			'app'         => OptionalAppBridge::class,
		],
		UserDirectoryObjectSourceProvider::class => [
			'userManager'  => 'OCP\IUserManager',
			'userSession'  => 'OCP\IUserSession',
			'groupManager' => 'OCP\IGroupManager',
			'logger'       => 'Psr\Log\LoggerInterface',
		],
		GroupObjectSourceProvider::class => [
			'groupManager' => 'OCP\IGroupManager',
			'session'      => \OCA\OpenRegister\Service\LinkSessionRuntime::class,
		],
		OrganisationActingUser::class => [
			'userSession'  => 'OCP\IUserSession',
			'groupManager' => 'OCP\IGroupManager',
		],
		OrganisationPublication::class => [
			'organisationMapper' => 'OCA\OpenRegister\Db\OrganisationMapperInterface',
			'eventDispatcher'    => 'OCP\EventDispatcher\IEventDispatcher',
			'logger'             => 'Psr\Log\LoggerInterface',
		],
		OrganisationObjectSourceProvider::class => [
			'organisationMapper'  => 'OCA\OpenRegister\Db\OrganisationMapperInterface',
			'actingUser'          => OrganisationActingUser::class,
			'logger'              => 'Psr\Log\LoggerInterface',
			'organisationService' => 'OCA\OpenRegister\Service\OrganisationService',
			'publication'         => OrganisationPublication::class,
		],
		ContactsObjectSourceProvider::class => [
			'contactsManager' => 'OCP\Contacts\IManager',
			'app'             => OptionalAppBridge::class,
		],
		CalendarEventObjectSourceProvider::class => [
			'calendarEventService' => UserCalendarEventsInterface::class,
			'app'                  => OptionalAppBridge::class,
		],
		FilesObjectSourceProvider::class => [
			'rootFolder' => 'OCP\Files\IRootFolder',
			'session'    => \OCA\OpenRegister\Service\LinkSessionRuntime::class,
		],
		DeckObjectSourceProvider::class => [
			'app'         => OptionalAppBridge::class,
			'userSession' => 'OCP\IUserSession',
		],
		TalkObjectSourceProvider::class => [
			'app'         => OptionalAppBridge::class,
			'userSession' => 'OCP\IUserSession',
		],
		CommentNoteObjectSourceProvider::class => [
			'appManager'  => 'OCP\App\IAppManager',
			'db'          => 'OCP\IDBConnection',
			'userSession' => 'OCP\IUserSession',
			'objects'     => \OCA\OpenRegister\Db\MagicMapper\MagicCrossTableReaderInterface::class,
			'logger'      => 'Psr\Log\LoggerInterface',
		],
		// DBAL virtual registers: the connection factory only reads secrets, through the Core credential port.
		DbalConnectionFactory::class => [
			'credentialStore' => CredentialSecretReaderInterface::class,
			'logger'          => 'Psr\Log\LoggerInterface',
		],
		SqlTypeMapper::class => [
			'logger' => 'Psr\Log\LoggerInterface',
		],
		DatabaseIntrospectionService::class => [
			'tools'          => IntrospectionTools::class,
			'registerMapper' => \OCA\OpenRegister\Db\RegisterMapperInterface::class,
			'schemaMapper'   => \OCA\OpenRegister\Db\SchemaMapperInterface::class,
			'logger'         => 'Psr\Log\LoggerInterface',
		],
		// The DBAL provider's read guards: the default read-only scope and SQL guard, and each
		// source behind its own breaker, `source:{id}` (operate-load-shedding D-3).
		DbalReadGuards::class => [
			'breakers' => \OCA\OpenRegister\Kernel\Contracts\DependencyBreakerInterface::class,
		],
		DbalObjectSourceProvider::class => [
			'sources'           => \OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface::class,
			'connectionFactory' => DbalConnectionFactory::class,
			'logger'            => 'Psr\Log\LoggerInterface',
			'guards'            => DbalReadGuards::class,
		],
		// Tables provider stack: a guarded reader (the sole Tables boundary), pure mappers, a schema-sync reconciler and the provider.
		TablesUuidDeriver::class => [],
		TablesTableReader::class => [
			'app' => OptionalAppBridge::class,
		],
		TablesColumnMapper::class => [
			'uuidDeriver' => TablesUuidDeriver::class,
			'logger'      => 'Psr\Log\LoggerInterface',
		],
		TablesSchemaSyncService::class => [
			'registerMapper' => \OCA\OpenRegister\Db\RegisterMapperInterface::class,
			'schemaMapper'   => \OCA\OpenRegister\Db\SchemaMapperInterface::class,
			'columnMapper'   => TablesColumnMapper::class,
			'logger'         => 'Psr\Log\LoggerInterface',
		],
		TablesProviderParts::class => [
			'reader'       => TablesTableReader::class,
			'columnMapper' => TablesColumnMapper::class,
			'uuidDeriver'  => TablesUuidDeriver::class,
			'syncService'  => TablesSchemaSyncService::class,
		],
		TablesObjectSourceProvider::class => [
			'parts'   => TablesProviderParts::class,
			'session' => \OCA\OpenRegister\Service\LinkSessionRuntime::class,
		],
	];

	/**
	 * Register the ObjectSourceRegistry (shared), the built-in object source
	 * providers and the DBAL and Tables services they use.
	 *
	 * The registry is shared so `addProvider()` registrations made during
	 * `boot()` persist for the whole request; GetObject auto-wires it.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-source-providers/tasks.md#1-provider-interface-registry
	 */
	public static function register(IRegistrationContext $context): void {
		foreach (array_keys(self::SERVICES) as $class) {
			$context->registerService(
				$class,
				function (ContainerInterface $container) use ($class) {
					return self::build(container: $container, class: $class);
				}
			);
		}

		(new DirectServiceAliases())->aliasAll(context: $context, bindings: self::BINDINGS);
	}//end register()

	/**
	 * Build one listed service, resolving its constructor arguments from the container in their listed order.
	 *
	 * @param ContainerInterface $container The container to resolve from.
	 * @param class-string       $class     A service listed in SERVICES.
	 *
	 * @return object The new service.
	 */
	private static function build(ContainerInterface $container, string $class): object {
		$arguments = [];
		foreach (self::SERVICES[$class] as $name => $id) {
			$arguments[$name] = $container;
			if ($id !== self::CONTAINER) {
				$arguments[$name] = $container->get($id);
			}
		}

		return new $class(...$arguments);
	}//end build()

	/**
	 * Install the loader that adds the built-in object-source providers to the
	 * shared ObjectSourceRegistry.
	 *
	 * Runs in boot() (post-registration) because it needs the registry
	 * instance. boot() runs on every Nextcloud request, so the providers are
	 * not built here: the loader runs on the registry's first read, and a
	 * request that never reads it constructs none of them (building the
	 * thirteen, the flow task service among them, cost ~20 ms per request).
	 * Each provider is added independently so one absent provider never blocks
	 * the others: a failing provider simply won't serve its bound schemas.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-source-providers/tasks.md#5-caldav-vtodo-provider
	 */
	public static function boot($server): void {
		try {
			$registry = $server->get(ObjectSourceRegistry::class);
		} catch (\Throwable $e) {
			return;
		}

		$registry->addLoader(
			static function (ObjectSourceRegistry $registry) use ($server): void {
				self::addBuiltinProviders(server: $server, registry: $registry);
			}
		);
	}//end boot()

	/**
	 * Add another component's providers to the registry on its first read, after the built-in ones.
	 *
	 * Installs a loader, so nothing is built at boot. Without a registry nothing is added; a provider
	 * that cannot be resolved is logged and skipped.
	 *
	 * @param mixed        $server          Server container (passed in from boot()).
	 * @param list<string> $providerClasses The provider classes, in order.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	public static function bootProviders($server, array $providerClasses): void {
		try {
			$registry = $server->get(ObjectSourceRegistry::class);
		} catch (\Throwable $e) {
			return;
		}

		$registry->addLoader(
			static function (ObjectSourceRegistry $registry) use ($server, $providerClasses): void {
				foreach ($providerClasses as $providerClass) {
					try {
						$registry->addProvider($server->get($providerClass));
					} catch (\Throwable $e) {
						self::warnUnregistered(server: $server, message: '[ObjectSource] could not register ' . $providerClass . ': ' . $e->getMessage());
					}
				}
			}
		);
	}//end bootProviders()

	/**
	 * Add every built-in provider to the registry, in order, skipping one that fails to resolve.
	 *
	 * @param mixed                $server   Server container (passed in from boot()).
	 * @param ObjectSourceRegistry $registry The registry to add them to.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-source-providers/tasks.md#5-caldav-vtodo-provider
	 */
	private static function addBuiltinProviders($server, ObjectSourceRegistry $registry): void {
		foreach (self::BUILTIN_PROVIDERS as $providerClass) {
			try {
				$registry->addProvider($server->get($providerClass));
			} catch (\Throwable $e) {
				self::warnUnregistered(server: $server, message: '[ObjectSource] could not register ' . $providerClass . ': ' . $e->getMessage());
			}
		}
	}//end addBuiltinProviders()

	/**
	 * Log that a built-in provider could not be registered, when a logger can be resolved.
	 *
	 * @param mixed  $server  Server container (passed in from boot()).
	 * @param string $message The warning.
	 *
	 * @return void
	 */
	private static function warnUnregistered($server, string $message): void {
		try {
			$server->get(\Psr\Log\LoggerInterface::class)->warning(
				$message
			);
		} catch (\Throwable $inner) {
			// Logger unavailable on this build — nothing to do.
		}
	}//end warnUnregistered()
}//end class
