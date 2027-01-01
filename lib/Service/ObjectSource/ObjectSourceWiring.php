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

use OCA\OpenRegister\Kernel\Contracts\Core\TablesSchemaRetirementInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;
use OCA\OpenRegister\Kernel\Contracts\Core\TablesCatalogueInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TablesSchemaReconcilerInterface;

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
	 * The services register() adds, in order: per service, its constructor arguments by name
	 * and the container id each one is resolved from, `(container)` for the container itself.
	 *
	 * Read once per process from object-source-services.json beside this class. A later
	 * registration of the same name replaces an earlier one, so the order matters. The file
	 * holds, in this order: the registry and the federated, app-bridge and built-in providers;
	 * the DBAL virtual registers, whose connection factory only reads secrets through the Core
	 * credential port; the DBAL provider's read guards (the default read-only scope and SQL
	 * guard, and each source behind its own breaker, `source:{id}`, operate-load-shedding D-3);
	 * and the Tables provider stack: a guarded reader (the sole Tables boundary), pure mappers,
	 * a schema-sync reconciler and the provider.
	 *
	 * @return array<class-string, array<string, string>>
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-object-source-provider-registry
	 */
	public static function services(): array {
		static $services = null;
		if ($services === null) {
			$file     = __DIR__ . '/object-source-services.json';
			$services = json_decode((string) file_get_contents($file), true, 4, JSON_THROW_ON_ERROR);
		}

		return $services;
	}//end services()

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
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-object-source-provider-registry
	 */
	public static function register(IRegistrationContext $context): void {
		foreach (array_keys(self::services()) as $class) {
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
	 * @param class-string       $class     A service listed in services().
	 *
	 * @return object The new service.
	 */
	private static function build(ContainerInterface $container, string $class): object {
		$arguments = [];
		foreach (self::services()[$class] as $name => $id) {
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
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-caldav-vtodo-reference-object-source-provider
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
	 * Add every built-in provider to the registry, in order, skipping one that fails to resolve.
	 *
	 * @param mixed                $server   Server container (passed in from boot()).
	 * @param ObjectSourceRegistry $registry The registry to add them to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-caldav-vtodo-reference-object-source-provider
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
