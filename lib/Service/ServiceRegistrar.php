<?php

/**
 * The service registrations of OpenRegister that need a hand-written factory.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface;
use OCA\OpenRegister\Contract\ObjectFileReaderInterface;
use OCA\OpenRegister\Contract\RegisterSlugResolverInterface;
use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Service\Schema\SchemaServiceRegistrar;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\StoredFileWriterInterface;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\File\FolderManagementHandlerServices;
use OCA\OpenRegister\Service\File\FolderSignals;
use OCA\OpenRegister\Service\File\FolderCaller;
use OCA\OpenRegister\Service\File\FolderRecordMappers;
use OCA\OpenRegister\Service\File\FolderTree;
use OCA\OpenRegister\Service\File\ObjectFileReader;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\DeferredFileAccessRegistrar;
use OCA\OpenRegister\Service\Object\CacheHandlerRuntime;
use OCA\OpenRegister\Service\Object\CacheHandlerStores;
use OCA\OpenRegister\Service\Object\CacheNameScopeSources;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectAccessServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectPlatformServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectQueryServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectWriteServices;
use OCA\OpenRegister\Service\Organisation\OrganisationPlatformServices;
use OCA\OpenRegister\Service\Organisation\OrganisationUserServices;
use OCA\OpenRegister\Service\SchemaImport\DialectDetector;
use OCA\OpenRegister\Service\SchemaImport\Objecttypen\ObjecttypenImporter;
use OCA\OpenRegister\Service\SchemaImport\SchemaImportService;
use OCA\OpenRegister\Service\SchemaImport\ThreeWayMerge;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use LogicException;

/**
 * Registers the services that need a hand-written factory: request-scoped state, replaceable seams, and services that break a circular dependency.
 *
 * Application::register() calls register() once.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A registrar names every service it wires.
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)  Factory closures list every constructor argument.
 */
final class ServiceRegistrar {

	/**
	 * Register every service of this registrar.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public static function register(IRegistrationContext $context): void {
		// Core binds its own interfaces here; each other area binds its own in its own map.
		DbRegistrar::bind(context: $context, bindings: CoreServiceBindings::bindings());
		self::registerRequestScoped(context: $context);
		self::registerSeams(context: $context);
		self::registerUserAndOrganisation(context: $context);
		self::registerObjectServices(context: $context);
		SchemaServiceRegistrar::register(context: $context);
		DeferredFileAccessRegistrar::register(context: $context);
	}//end register()

	/**
	 * Register the services that hold per-request state and must be shared.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function registerRequestScoped(IRegistrationContext $context): void {
		// Register request-scoped LanguageService as a singleton (shared per request).
		$context->registerService(
			LanguageService::class,
			function () {
				return new LanguageService();
			}
		);

		// The register-slug resolver MUST be shared. It memoises one indexed
		// read per candidate list for the life of the request, and a sweep asks
		// the same question at every call site of the same tick. Nextcloud
		// auto-wires a fresh instance at every injection point, so without this
		// registration the memo would be empty every time and the probe would
		// re-read the register table once per call site.
		$context->registerService(RegisterSlugResolver::class, self::buildRegisterSlugResolver(...));

		self::registerPublishedReaders(context: $context);
	}//end registerRequestScoped()

	/**
	 * Register the published read contracts consuming apps type-hint, each bound to its shared instance.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private static function registerPublishedReaders(IRegistrationContext $context): void {
		// The published contract (ADR-084) consuming apps type-hint. Bound to
		// the same shared instance, so an app that injects the interface and one
		// that injects the class share a memo rather than probing twice.
		$context->registerService(
			RegisterSlugResolverInterface::class,
			function ($c) {
				return $c->get(RegisterSlugResolver::class);
			}
		);

		// The published read of an object's attached files, for consuming apps.
		$context->registerService(
			ObjectFileReaderInterface::class,
			function ($c) {
				return $c->get(ObjectFileReader::class);
			}
		);

		// Core's object-files role, answered by the file service. Resolved through the Kernel port the
		// Files area binds, so Core names no Files class and every caller gets the same shared instance.
		$context->registerService(ObjectFilesInterface::class, self::buildObjectFiles(...));
	}//end registerPublishedReaders()

	/**
	 * The object-files role: the shared service behind the Kernel stored-file port.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ObjectFilesInterface
	 *
	 * @throws \LogicException When the port's service does not also offer the object-files role.
	 */
	private static function buildObjectFiles(ContainerInterface $container): ObjectFilesInterface {
		$files = $container->get(StoredFileWriterInterface::class);
		if ($files instanceof ObjectFilesInterface === false) {
			throw new LogicException('The stored-file port must resolve to a service that implements ObjectFilesInterface.');
		}

		return $files;
	}//end buildObjectFiles()

	/**
	 * Register the replaceable seams and the services that cannot be autowired.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function registerSeams(IRegistrationContext $context): void {
		// Web Push hex-icon service (openregister-web-push-engine): needs an
		// app-scoped IAppData for its rendered-PNG cache, which is not
		// auto-wirable, so resolve it via IAppDataFactory here.

		// Register the standards schema-import service with the bundled,
		// versioned snapshot resources (schema-import-standards). Built
		// explicitly so the resource root is deterministic; the dialect
		// registry inside it makes DCAT/SKOS/ZGW importers follow-ups.
		$context->registerService(\OCA\OpenRegister\Service\SchemaImport\SchemaImportService::class, self::buildSchemaImportService(...));
	}//end registerSeams()

	/**
	 * Register the organisation service, without its settings service.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function registerUserAndOrganisation(IRegistrationContext $context): void {
		// OrganisationService is built without SettingsService. The old reason,
		// a circular dependency, no longer holds: nothing in SettingsService's
		// constructor graph reaches OrganisationService. Wiring it is not a
		// no-op, though. Without it OrganisationService reads and writes only
		// the flat `defaultOrganisation` app-config key. Wired, it would still
		// write that key (setDefaultOrganisationId()), additionally write
		// `organisation.default_organisation` through SettingsService, and read
		// the nested key instead of the flat one. The two keys already diverge
		// today; reconciling them is a separate change.
		$context->registerService(OrganisationService::class, self::buildOrganisationService(...));

	}//end registerUserAndOrganisation()

	/**
	 * Register the object, file, vectorization and note services that are built by hand.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function registerObjectServices(IRegistrationContext $context): void {
		$context->registerService(CacheHandler::class, self::buildCacheHandler(...));

		// The write bundle is built on first use: a read request never constructs the save, removal and history handlers.
		$context->registerService(ObjectService::class, self::buildObjectService(...));

		// FolderManagementHandler without FileService to break circular dependency.
		$context->registerService(FolderManagementHandler::class, self::buildFolderManagementHandler(...));
	}//end registerObjectServices()

	/**
	 * Build the ObjectService with its write bundle deferred until a write property is first used.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ObjectService
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	private static function buildObjectService(ContainerInterface $container): ObjectService {
		return new ObjectService(
			write: static fn (): ObjectWriteServices => $container->get(ObjectWriteServices::class),
			query: $container->get(ObjectQueryServices::class),
			access: $container->get(ObjectAccessServices::class),
			platform: $container->get(ObjectPlatformServices::class)
		);
	}//end buildObjectService()

	/**
	 * Build the RegisterSlugResolver service.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return RegisterSlugResolver
	 */
	private static function buildRegisterSlugResolver(ContainerInterface $container): RegisterSlugResolver {
			return new RegisterSlugResolver(
				registerMapper: $container->get(RegisterMapperInterface::class),
				logger: $container->get(LoggerInterface::class)
			);
	}//end buildRegisterSlugResolver()

	/**
	 * Build the OrganisationService service.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return OrganisationServiceInterface
	 */
	private static function buildOrganisationService(ContainerInterface $container): OrganisationServiceInterface {
			return new OrganisationService(
				organisationMapper: $container->get(OrganisationMapperInterface::class),
				users: self::buildOrganisationUserServices(container: $container),
				platform: self::buildOrganisationPlatformServices(container: $container)
			);
	}//end buildOrganisationService()

	/**
	 * Build the user and session services of the OrganisationService.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return OrganisationUserServices
	 */
	private static function buildOrganisationUserServices(ContainerInterface $container): OrganisationUserServices {
		return new OrganisationUserServices(
			userSession: $container->get('OCP\IUserSession'),
			session: $container->get('OCP\ISession'),
			groupManager: $container->get('OCP\IGroupManager'),
			userManager: $container->get('OCP\IUserManager')
		);
	}//end buildOrganisationUserServices()

	/**
	 * Build the configuration and logging services of the OrganisationService.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return OrganisationPlatformServices
	 */
	private static function buildOrganisationPlatformServices(ContainerInterface $container): OrganisationPlatformServices {
		return new OrganisationPlatformServices(
			config: $container->get('OCP\IConfig'),
			appConfig: $container->get('OCP\IAppConfig'),
			logger: $container->get('Psr\Log\LoggerInterface'),
			settingsService: null
		);
	}//end buildOrganisationPlatformServices()

	/**
	 * Build the CacheHandler service.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return CacheHandlerInterface
	 */
	private static function buildCacheHandler(ContainerInterface $container): CacheHandlerInterface {
		return new CacheHandler(
			stores: self::buildCacheHandlerStores(container: $container),
			runtime: self::buildCacheHandlerRuntime(container: $container),
			nameScope: self::buildCacheNameScopeSources(container: $container)
		);
	}//end buildCacheHandler()

	/**
	 * Build the stores the CacheHandler reads registers, schemas and organisations from.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return CacheHandlerStores
	 */
	private static function buildCacheHandlerStores(ContainerInterface $container): CacheHandlerStores {
		return new CacheHandlerStores(
			organisationMapper: $container->get(OrganisationMapperInterface::class),
			registerMapper: $container->get(RegisterMapperInterface::class),
			schemaMapper: $container->get(SchemaMapperInterface::class),
			db: $container->get('OCP\IDBConnection')
		);
	}//end buildCacheHandlerStores()

	/**
	 * Build the runtime collaborators of the CacheHandler: logging, cache factory and metrics.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return CacheHandlerRuntime
	 */
	private static function buildCacheHandlerRuntime(ContainerInterface $container): CacheHandlerRuntime {
		return new CacheHandlerRuntime(
			logger: $container->get('Psr\Log\LoggerInterface'),
			cacheFactory: $container->get('OCP\ICacheFactory'),
			container: $container,
			metrics: $container->get(\OCA\OpenRegister\Kernel\Contracts\RequestMetricsInterface::class)
		);
	}//end buildCacheHandlerRuntime()

	/**
	 * Build the sources the CacheHandler scopes cache names with.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return CacheNameScopeSources
	 */
	private static function buildCacheNameScopeSources(ContainerInterface $container): CacheNameScopeSources {
		return new CacheNameScopeSources(
			userSession: $container->get('OCP\IUserSession'),
			// The name scope reads the multitenancy switches and the
			// admin override through these two; without them it
			// treats multitenancy as on and the override as off.
			groupManager: $container->get('OCP\IGroupManager'),
			appConfig: $container->get('OCP\IAppConfig')
		);
	}//end buildCacheNameScopeSources()

	/**
	 * Build the FolderManagementHandler service.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return FolderManagementHandler
	 */
	private static function buildFolderManagementHandler(ContainerInterface $container): FolderManagementHandler {
		return new FolderManagementHandler(
			services: self::folderServices(container: $container),
			fileService: null,
			// Not FileService itself (that would be the cycle this
			// factory breaks), only the means to resolve it on first use.
			container: $container,
			documentStore: $container->get(\OCA\OpenRegister\Service\File\DocumentStore::class)
		);
	}//end buildFolderManagementHandler()

	/**
	 * Build the folder tree, record mappers, caller and signals the FolderManagementHandler works with.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return FolderManagementHandlerServices
	 */
	private static function folderServices(ContainerInterface $container): FolderManagementHandlerServices {
		return new FolderManagementHandlerServices(
			tree: self::folderTree(container: $container),
			records: self::folderRecords(container: $container),
			caller: new FolderCaller(
				userSession: $container->get('OCP\IUserSession'),
				groupManager: $container->get('OCP\IGroupManager')
			),
			signals: new FolderSignals(
				logger: $container->get('Psr\Log\LoggerInterface'),
				eventDispatcher: $container->get('OCP\EventDispatcher\IEventDispatcher')
			)
		);
	}//end folderServices()

	/**
	 * Build the object, register and folder-record mappers the folder handler reads and writes.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return FolderRecordMappers
	 */
	private static function folderRecords(ContainerInterface $container): FolderRecordMappers {
		return new FolderRecordMappers(
			objectEntityMapper: $container->get(MagicMapperInterface::class),
			registerMapper: $container->get(RegisterMapperInterface::class),
			folderRecorder: $container->get(\OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface::class)
		);
	}//end folderRecords()

	/**
	 * Build the folder tree over the root folder and the user mount cache.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return FolderTree
	 */
	private static function folderTree(ContainerInterface $container): FolderTree {
		return new FolderTree(
			rootFolder: $container->get('OCP\Files\IRootFolder'),
			mountCache: $container->get('OCP\Files\Config\IUserMountCache')
		);
	}//end folderTree()

	/**
	 * Build the SchemaImportService service.
	 *
	 * @param ContainerInterface $container The container, for the live importers.
	 *
	 * @return SchemaImportService
	 */
	private static function buildSchemaImportService(ContainerInterface $container): SchemaImportService {
		$service = new SchemaImportService(
			detector: new DialectDetector(),
			merge: new ThreeWayMerge(),
			jsonSchemaImporter: $container->get(\OCA\OpenRegister\Service\SchemaImport\JsonSchema\JsonSchemaImporter::class),
			openApiImporter: $container->get(\OCA\OpenRegister\Service\SchemaImport\OpenApi\OpenApiImporter::class)
		);
		$service->register(importer: $container->get(ObjecttypenImporter::class));

		return $service;
	}//end buildSchemaImportService()
}//end class
