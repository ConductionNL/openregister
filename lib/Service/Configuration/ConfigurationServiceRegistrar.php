<?php

/**
 * The configuration, settings and deployment service registrations of OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use GuzzleHttp\Client;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ConfigurationBindingMapperInterface;
use OCA\OpenRegister\Db\ConfigurationDeploymentMapperInterface;
use OCA\OpenRegister\Db\ConfigurationDraftMapperInterface;
use OCA\OpenRegister\Db\ConfigurationDraftSetMapperInterface;
use OCA\OpenRegister\Db\ConfigurationValueMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Listener\Registrar\ConfigurationListenerRegistrar;
use OCA\OpenRegister\Listener\ReferenceCardDeclarationCheckListener;
use OCA\OpenRegister\Service\Configuration\CacheHandler as ConfigurationCacheHandler;
use OCA\OpenRegister\Service\Configuration\ExportHandler as ConfigurationExportHandler;
use OCA\OpenRegister\Service\Configuration\ImportHandler as ConfigurationImportHandler;
use OCA\OpenRegister\Service\Configuration\UploadHandler as ConfigurationUploadHandler;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationBundleService;
use OCA\OpenRegister\Service\ConfigurationDeployment\SeedActionProviderRegistry;
use OCA\OpenRegister\Service\ConfigurationDeployment\SettingsDomainMap;
use OCA\OpenRegister\Service\ConfigurationDeployment\SettingsDraftGate;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationDraftService;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationExplainer;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationKeyRegistry;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationSeedService;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationValueStore;
use OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentPreviewService;
use OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentRecords;
use OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentService;
use OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentValues;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\OpenRegister\Kernel\Contracts\SchemaConfigurationCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaEditHistoryInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\SearchBackendSettingsInterface;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCA\OpenRegister\Service\Settings\CacheSettingsHandler;
use OCA\OpenRegister\Service\Settings\ConfigurationSettingsHandler;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCA\OpenRegister\Service\Settings\LlmSettingsHandler;
use OCA\OpenRegister\Service\Settings\ObjectRetentionHandler;
use OCA\OpenRegister\Service\Settings\SearchBackendHandler;
use OCA\OpenRegister\Service\Settings\SettingsOperationHandlers;
use OCA\OpenRegister\Service\Settings\SettingsStoreHandlers;
use OCA\OpenRegister\Service\Settings\ValidationOperationsHandler;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Service\ShippedBaseline\DescriptorParts;
use OCA\OpenRegister\Service\ShippedBaseline\DivergenceComparator;
use OCA\OpenRegister\Service\ShippedBaseline\GuardedDescriptorMerge;
use OCA\OpenRegister\Service\ShippedBaseline\LocalEditAttribution;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedAuthorizationDecision;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedBaselineStore;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedConfigurationGuard;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedDivergenceReport;
use OCA\OpenRegister\Service\TenantKeyService;
use OCA\OpenRegister\Service\Translation\TranslationProviderInterface;
use OCA\OpenRegister\Service\Translation\TranslationProviderResolver;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;

/**
 * Registers the configuration, settings and configuration deployment services:
 * import and export handlers, the GitHub and GitLab handlers, the settings
 * services and the deployment services.
 *
 * Application::register() calls register() once.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A registrar names every service it wires.
 */
final class ConfigurationServiceRegistrar {

	/**
	 * The import services that are allowed to be missing.
	 *
	 * Setter => [service id, the name the log line used before this list existed].
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const OPTIONAL_IMPORT_SERVICES = [
		'setFileService' => [\OCA\OpenRegister\Kernel\Contracts\Core\StoredFileWriterInterface::class, 'FileService'],
		'setRegisterFolderProvisioner' => [
			\OCA\OpenRegister\Kernel\Contracts\Files\RegisterFolderProvisioningInterface::class,
			'RegisterFolderProvisioner',
		],
		'setNoteService' => [\OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface::class, 'NoteService'],
		'setTaskService' => [\OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface::class, 'TaskService'],
		'setUserSession' => ['OCP\IUserSession', 'IUserSession'],
		'setGroupManager' => ['OCP\IGroupManager', 'IGroupManager'],
		'setUserManager' => ['OCP\IUserManager', 'IUserManager'],
		'setGroupProvisioner' => [
			\OCA\OpenRegister\Service\Authorization\GroupProvisioner::class,
			'GroupProvisioner',
		],
		// Restores product-owned groups' rights at the end of every import (REQ-RAH-003).
		'setGroupReconciler' => [
			\OCA\OpenRegister\Kernel\Contracts\DeclaredGroupsReconcileInterface::class,
			'GroupReconciler',
		],
		// Reads the rights an app gives its declared groups, recorded so the reconciler restores them (REQ-RAH-003).
		'setDeclaredGroupRights' => [
			\OCA\OpenRegister\Kernel\Contracts\DeclaredGroupRightsInterface::class,
			'DeclaredGroupRights',
		],
		// Classifies, versions and logs the schema changes an import makes (#4102).
		'setSchemaVersioning' => [
			SchemaVersioningService::class,
			'SchemaVersioningService',
		],
		// Writes the selectielijst categories an app ships (`components.selectionLists`).
		'setSelectionListSeeder' => [
			\OCA\OpenRegister\Kernel\Contracts\Compliance\SelectionListSeedingInterface::class,
			'SelectionListSeeder',
		],
		// Writes the processing activities a configuration declares as drafts (REQ-PCS-001).
		'setProcessingCatalogueSeeder' => [
			\OCA\OpenRegister\Kernel\Contracts\ProcessingCatalogueSeederInterface::class,
			'ProcessingCatalogueSeeder',
		],
		// Decides the slug of a seed object, so a seed cannot take a slug another
		// live object holds (#4037); without it a seed slug is set as before.
		'setSlugHandler' => [
			\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler::class,
			'ObjectSlugHandler',
		],
		// Imports `components.flows` through the flow engine's port; without it
		// flows are not imported at all.
		'setFlowTransfer' => [
			\OCA\OpenRegister\Kernel\Contracts\ConfigurationFlowTransferInterface::class,
			'ConfigurationFlowTransfer',
		],
	];

	/**
	 * Register configuration-related services, and the Configuration area's own listeners.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The component listener registrar is static; there is no instance to inject at registration time.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public static function register(IRegistrationContext $context): void {
		$context->registerService(ConfigurationUploadHandler::class, self::buildUploadHandler(...));

		// Register GitHubHandler explicitly to fix IConfig auto-wiring issue.
		$context->registerService(GitHubHandler::class, self::buildGitHubHandler(...));

		// Register ImportHandler (with both alias and real name to prevent auto-wiring conflicts).
		$importHandlerFactory = self::buildImportHandler(...);

		// Register under alias.
		$context->registerService(ConfigurationImportHandler::class, $importHandlerFactory);

		// Register under real class name (pointing to same factory).
		$context->registerService(
			'OCA\OpenRegister\Service\Configuration\ImportHandler',
			$importHandlerFactory
		);

		// Register ExportHandler with workflow dependencies.
		$context->registerService(ConfigurationExportHandler::class, self::buildExportHandler(...));
		$context->registerService(ConfigurationService::class, self::buildConfigurationService(...));

		// Bind the translation provider the admin settings select: Nextcloud
		// Task Processing only when an administrator chose it and confirmed
		// that record text may be sent; the no-op identity provider otherwise
		// (ai-translation-with-a-glossary design D-6).
		$context->registerService(
			TranslationProviderInterface::class,
			static function (ContainerInterface $c) {
				return $c->get(TranslationProviderResolver::class)->resolve();
			}
		);

		self::registerSettingsServices(context: $context);
		self::registerConfigurationDeploymentServices(context: $context);

		// The reference-card declaration check runs inside the schema save, in its slot of SchemaDeclarationOrder.
		$context->registerEventListener(SchemaDeclarationChecksEvent::class, ReferenceCardDeclarationCheckListener::class);

		// The Configuration area subscribes its own listeners here, from its own
		// registrar: their events have no listener from another area.
		ConfigurationListenerRegistrar::register(context: $context);
	}//end register()

	/**
	 * Build the configuration UploadHandler.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ConfigurationUploadHandler The handler.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function buildUploadHandler(ContainerInterface $container): ConfigurationUploadHandler {
		return new ConfigurationUploadHandler(
			client: new Client(),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end buildUploadHandler()

	/**
	 * Build the GitHubHandler.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return GitHubHandler The handler.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function buildGitHubHandler(ContainerInterface $container): GitHubHandler {
		return new GitHubHandler(
			client: $container->get('OCP\Http\Client\IClientService')->newClient(),
			appConfig: $container->get('OCP\IAppConfig'),
			config: $container->get('OCP\IConfig'),
			cacheFactory: $container->get('OCP\ICacheFactory'),
			attributionFormatter: $container->get('OCA\OpenRegister\Service\Configuration\AttributionFormatter'),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end buildGitHubHandler()

	/**
	 * Build the configuration ImportHandler with everything it can reach.
	 *
	 * Lifted out of the registration closure so the registration reads as a
	 * list of registrations. The wiring below is unchanged, including which
	 * parts of it are allowed to be missing.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ConfigurationImportHandler The handler.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function buildImportHandler(ContainerInterface $container): ConfigurationImportHandler {
		$run           = self::startImportHandlerBuild(container: $container);
		$importHandler = self::newImportHandler(run: $run);

		// Inject MagicMapper for pre-creating magic mapper tables before seed
		// data import, and for routing seed data to the correct magic table.
		$importHandler->setMagicMapper($container->get(MagicMapperInterface::class));
		$importHandler->setObjectMapper($container->get(MagicMapperInterface::class));

		self::attachOptionalImportServices(
			importHandler: $importHandler,
			container: $container,
			logger: $run->logger
		);

		return $importHandler;
	}//end buildImportHandler()

	/**
	 * Start an ImportHandler build: the app data path, then the logger.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ImportHandlerBuildRun The build.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function startImportHandlerBuild(ContainerInterface $container): ImportHandlerBuildRun {
		$dataDir = $container->get('OCP\IConfig')->getSystemValue('datadirectory', '');

		$run = new ImportHandlerBuildRun(
			container: $container,
			logger: $container->get('Psr\Log\LoggerInterface')
		);
		$run->appDataPath = $dataDir . '/appdata_openregister';

		return $run;
	}//end startImportHandlerBuild()

	/**
	 * Construct the ImportHandler, resolving its three optional services first.
	 *
	 * The optional services are named first so they are resolved, and their
	 * absence logged, before any of the required services are asked for.
	 *
	 * @param ImportHandlerBuildRun $run The build.
	 *
	 * @return ConfigurationImportHandler The handler.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function newImportHandler(ImportHandlerBuildRun $run): ConfigurationImportHandler {
		$shippedGuard      = self::resolveShippedGuard(run: $run);
		$importJobRecorder = self::resolveImportJobRecorder(run: $run);
		$schemaInstaller   = self::resolveSchemaInstaller(run: $run);

		$catalog = new SchemaCatalog(
			schemas: $run->container->get(SchemaMapperInterface::class),
			registers: $run->container->get(RegisterMapperInterface::class),
			tables: $run->container->get(MagicMapperInterface::class)
		);

		$services = new ImportHandlerServices(
			records: new ConfigurationImportRecords(
				configurations: $run->container->get('OCA\OpenRegister\Db\ConfigurationMapper'),
				mappings: $run->container->get(MappingMapper::class),
				appConfig: $run->container->get('OCP\IAppConfig'),
				importJobs: $importJobRecorder
			),
			// With the shape check: an imported schema without a `properties`
			// map is refused before it is touched; without it a malformed schema
			// is stored as is.
			schemaSteps: SchemaImportSteps::checkingShape(
				shippedGuard: $shippedGuard,
				installer: $schemaInstaller,
				configurationCheck: $run->container->get(SchemaConfigurationCheckInterface::class)
			),
			objectService: $run->container->get(ObjectOperationsInterface::class),
			appDataPath: $run->appDataPath,
			logger: $run->logger
		);

		return new ConfigurationImportHandler(catalog: $catalog, services: $services);
	}//end newImportHandler()

	/**
	 * Resolve the guard that keeps a local change to an app-shipped schema alive
	 * across an upgrade (row 11.36).
	 *
	 * Optional on purpose: an instance whose container cannot build it imports
	 * exactly as it did before the guard existed, which is a known state rather
	 * than a broken one, and an unattended `occ upgrade` must finish.
	 *
	 * @param ImportHandlerBuildRun $run The build.
	 *
	 * @return ShippedConfigurationGuard|null The guard, or null when it is not there.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function resolveShippedGuard(ImportHandlerBuildRun $run): ?ShippedConfigurationGuard {
		try {
			return $run->container->get(ShippedConfigurationGuard::class);
		} catch (\Throwable $e) {
			$run->logger->debug('[Application] ShippedConfigurationGuard unavailable for ImportHandler: ' . $e->getMessage());
		}

		return null;
	}//end resolveShippedGuard()

	/**
	 * Resolve the recorder that stamps each app import with an import job id,
	 * so a setup wizard can remove the example set it loaded.
	 *
	 * Resolved like the guard, but its absence is logged as a warning: without
	 * it app imports cannot be removed by job, which somebody should hear about.
	 *
	 * @param ImportHandlerBuildRun $run The build.
	 *
	 * @return AppImportJobRecorder|null The recorder, or null when it is not there.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function resolveImportJobRecorder(ImportHandlerBuildRun $run): ?AppImportJobRecorder {
		try {
			return $run->container->get(AppImportJobRecorder::class);
		} catch (\Throwable $e) {
			$run->logger->warning('[Application] AppImportJobRecorder unavailable for ImportHandler: ' . $e->getMessage());
		}

		return null;
	}//end resolveImportJobRecorder()

	/**
	 * Resolve the installer of a schema's flows and notification webhooks when an
	 * import changed nothing and so fired no SchemaUpdatedEvent.
	 *
	 * Resolved like the guard: without it an unchanged re-import restores nothing
	 * it declares, which is logged as a warning.
	 *
	 * @param ImportHandlerBuildRun $run The build.
	 *
	 * @return SchemaImportInstaller|null The installer, or null when it is not there.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function resolveSchemaInstaller(ImportHandlerBuildRun $run): ?SchemaImportInstaller {
		try {
			return $run->container->get(SchemaImportInstaller::class);
		} catch (\Throwable $e) {
			$run->logger->warning('[Application] SchemaImportInstaller unavailable for ImportHandler: ' . $e->getMessage());
		}

		return null;
	}//end resolveSchemaInstaller()

	/**
	 * Attach the import services that are allowed to be missing.
	 *
	 * Each of these is optional on purpose, and each `catch` says which one
	 * was not there. A missing dependency must not break import for an app
	 * that does not seed related items, does not run under a session, or does
	 * not provision groups.
	 *
	 * @param ConfigurationImportHandler $importHandler The handler being built.
	 * @param ContainerInterface         $container     The container.
	 * @param LoggerInterface            $logger        Where an absence is noted.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function attachOptionalImportServices(
		ConfigurationImportHandler $importHandler,
		ContainerInterface $container,
		LoggerInterface $logger
	): void {
		foreach (self::OPTIONAL_IMPORT_SERVICES as $setter => $service) {
			[$id, $label] = $service;

			try {
				$importHandler->{$setter}($container->get($id));
			} catch (\Throwable $e) {
				$logger->debug('[Application] ' . $label . ' unavailable for ImportHandler: ' . $e->getMessage());
			}
		}
	}//end attachOptionalImportServices()


	/**
	 * Build the configuration ExportHandler with its workflow dependencies.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ConfigurationExportHandler The handler.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function buildExportHandler(ContainerInterface $container): ConfigurationExportHandler {
		$exportHandler = new ConfigurationExportHandler(
			mappers: new ExportHandlerMappers(
				schemas: $container->get(SchemaMapperInterface::class),
				registers: $container->get(RegisterMapperInterface::class),
				objects: $container->get(ObjectReaderInterface::class),
				configurations: $container->get('OCA\OpenRegister\Db\ConfigurationMapper')
			),
			mappingMapper: $container->get(MappingMapper::class),
			flowTransfer: $container->get(\OCA\OpenRegister\Kernel\Contracts\ConfigurationFlowTransferInterface::class),
			logger: $container->get('Psr\Log\LoggerInterface'),
			readableObjects: $container->get(ReadableExportObjects::class)
		);

		return $exportHandler;
	}//end buildExportHandler()

	/**
	 * Build the ConfigurationService from its platform, git hosts and transfer handlers.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ConfigurationService The service.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function buildConfigurationService(ContainerInterface $container): ConfigurationService {
		return new ConfigurationService(
			configurationMapper: $container->get('OCA\OpenRegister\Db\ConfigurationMapper'),
			platform: self::buildConfigurationPlatform(container: $container),
			gitHosts: new ConfigurationGitHosts(
				githubHandler: $container->get(GitHubHandler::class),
				gitlabHandler: $container->get(GitLabHandler::class)
			),
			// NOTE: ImportHandler is lazy-loaded in ConfigurationService to prevent circular dependency.
			transfer: self::buildTransferHandlers(container: $container)
		);
	}//end buildConfigurationService()

	/**
	 * Build the platform the ConfigurationService runs on.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ConfigurationServicePlatform The platform.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function buildConfigurationPlatform(ContainerInterface $container): ConfigurationServicePlatform {
		return new ConfigurationServicePlatform(
			appManager: $container->get('OCP\App\IAppManager'),
			container: $container,
			appConfig: $container->get('OCP\IAppConfig'),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end buildConfigurationPlatform()

	/**
	 * Build the cache, preview, export and upload handlers the ConfigurationService transfers with.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ConfigurationTransferHandlers The handlers.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function buildTransferHandlers(ContainerInterface $container): ConfigurationTransferHandlers {
		return new ConfigurationTransferHandlers(
			cacheHandler: $container->get(ConfigurationCacheHandler::class),
			previewHandler: $container->get(PreviewHandler::class),
			exportHandler: $container->get(ConfigurationExportHandler::class),
			uploadHandler: $container->get(ConfigurationUploadHandler::class)
		);
	}//end buildTransferHandlers()

	/**
	 * Register settings-related services including handlers.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function registerSettingsServices(IRegistrationContext $context): void {
		$context->registerService(ValidationOperationsHandler::class, self::buildValidationOperationsHandler(...));
		$context->registerService(SettingsService::class, self::buildSettingsService(...));

		// Register TenantKeyService for audit-trail HMAC key management.
		$context->registerService(TenantKeyService::class, self::buildTenantKeyService(...));

		// The search settings API reads the search backend settings through Search's contract.
		DirectServiceAliases::alias(context: $context, alias: SearchBackendSettingsInterface::class, target: SearchBackendHandler::class);
	}//end registerSettingsServices()

	/**
	 * Build the ValidationOperationsHandler.
	 *
	 * @param ContainerInterface $container The container; the ValidationOperationsHandler keeps it.
	 *
	 * @return ValidationOperationsHandler The handler.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function buildValidationOperationsHandler(ContainerInterface $container): ValidationOperationsHandler {
		return new ValidationOperationsHandler(
			validateHandler: null,
			schemaMapper: $container->get(SchemaMapperInterface::class),
			logger: $container->get('Psr\Log\LoggerInterface'),
			container: $container
		);
	}//end buildValidationOperationsHandler()

	/**
	 * Build the SettingsService from its settings handlers.
	 *
	 * @param ContainerInterface $container The container; the SettingsService keeps it.
	 *
	 * @return SettingsService The service.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function buildSettingsService(ContainerInterface $container): SettingsService {
		return new SettingsService(
			config: $container->get('OCP\IConfig'),
			logger: $container->get('Psr\Log\LoggerInterface'),
			db: $container->get('OCP\IDBConnection'),
			container: $container,
			stores: new SettingsStoreHandlers(
				llm: $container->get(LlmSettingsHandler::class),
				file: $container->get(FileSettingsHandler::class),
				retention: $container->get(ObjectRetentionHandler::class),
				configuration: $container->get(ConfigurationSettingsHandler::class)
			),
			operations: new SettingsOperationHandlers(
				validation: $container->get(ValidationOperationsHandler::class),
				searchBackend: $container->get(SearchBackendHandler::class),
				cache: $container->get(CacheSettingsHandler::class),
				draftGate: $container->get(SettingsDraftGate::class)
			)
		);
	}//end buildSettingsService()

	/**
	 * Build the TenantKeyService.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return TenantKeyService The service.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function buildTenantKeyService(ContainerInterface $container): TenantKeyService {
		return new TenantKeyService(
			db: $container->get('OCP\IDBConnection'),
			crypto: $container->get('OCP\Security\ICrypto'),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end buildTenantKeyService()

	/**
	 * Register the configuration deployment lifecycle.
	 *
	 * Registered explicitly rather than autowired: every class here takes the
	 * app name as a defaulted string, and a container that resolves a scalar
	 * by guessing is a container that silently builds the wrong object.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private static function registerConfigurationDeploymentServices(IRegistrationContext $context): void {
		// The shipped-baseline guard reuses the deployment value store rather
		// than growing a second place to keep configuration about a schema,
		// which is why it is registered here beside it and not in a corner of
		// its own (row 11.36, ADR-012).
		$context->registerService(ShippedBaselineStore::class, self::buildShippedBaselineStore(...));

		// The administrator's decision to take shipped authorization MUST be
		// shared: the re-import opens it (CountedRegisterImport) and the guard
		// deep in the import stack reads it, also when the import runs through
		// another app's SettingsService. Two instances would let the re-import
		// report a decision the guard never saw.
		$context->registerService(
			ShippedAuthorizationDecision::class,
			static function () {
				return new ShippedAuthorizationDecision();
			}
		);

		$context->registerService(ShippedConfigurationGuard::class, self::buildShippedConfigurationGuard(...));
		$context->registerService(ConfigurationValueStore::class, self::buildConfigurationValueStore(...));
		$context->registerService(ConfigurationDraftService::class, self::buildConfigurationDraftService(...));
		$context->registerService(DeploymentPreviewService::class, self::buildDeploymentPreviewService(...));
		$context->registerService(DeploymentService::class, self::buildDeploymentService(...));
		$context->registerService(ConfigurationExplainer::class, self::buildConfigurationExplainer(...));
		$context->registerService(ConfigurationBundleService::class, self::buildConfigurationBundleService(...));
		$context->registerService(SettingsDraftGate::class, self::buildSettingsDraftGate(...));
		$context->registerService(ConfigurationSeedService::class, self::buildConfigurationSeedService(...));
	}//end registerConfigurationDeploymentServices()

	/**
	 * Build the ShippedBaselineStore on the deployment value store.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ShippedBaselineStore The store.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private static function buildShippedBaselineStore(ContainerInterface $container): ShippedBaselineStore {
		return new ShippedBaselineStore(
			values: $container->get(ConfigurationValueStore::class),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end buildShippedBaselineStore()

	/**
	 * Build the ShippedConfigurationGuard; its merge and itself share one comparator.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ShippedConfigurationGuard The guard.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private static function buildShippedConfigurationGuard(ContainerInterface $container): ShippedConfigurationGuard {
		$parts      = new DescriptorParts();
		$comparator = new DivergenceComparator(parts: $parts);

		return new ShippedConfigurationGuard(
			baselines: $container->get(ShippedBaselineStore::class),
			merge: new GuardedDescriptorMerge(
				parts: $parts,
				comparator: $comparator,
				decision: $container->get(ShippedAuthorizationDecision::class)
			),
			comparator: $comparator,
			audit: $container->get(AuditTrailMapperInterface::class),
			session: $container->get('OCP\IUserSession'),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end buildShippedConfigurationGuard()

	/**
	 * Build the ConfigurationValueStore.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ConfigurationValueStore The store.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private static function buildConfigurationValueStore(ContainerInterface $container): ConfigurationValueStore {
		return new ConfigurationValueStore(
			values: $container->get(ConfigurationValueMapper::class),
			appConfig: $container->get('OCP\IAppConfig')
		);
	}//end buildConfigurationValueStore()

	/**
	 * Build the ConfigurationDraftService.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ConfigurationDraftService The service.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private static function buildConfigurationDraftService(ContainerInterface $container): ConfigurationDraftService {
		return new ConfigurationDraftService(
			sets: $container->get(ConfigurationDraftSetMapperInterface::class),
			drafts: $container->get(ConfigurationDraftMapperInterface::class),
			store: $container->get(ConfigurationValueStore::class),
			registry: $container->get(ConfigurationKeyRegistry::class),
			session: $container->get('OCP\IUserSession'),
			appConfig: $container->get('OCP\IAppConfig')
		);
	}//end buildConfigurationDraftService()

	/**
	 * Build the DeploymentPreviewService.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return DeploymentPreviewService The service.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private static function buildDeploymentPreviewService(ContainerInterface $container): DeploymentPreviewService {
		return new DeploymentPreviewService(
			drafts: $container->get(ConfigurationDraftService::class),
			store: $container->get(ConfigurationValueStore::class),
			registry: $container->get(ConfigurationKeyRegistry::class)
		);
	}//end buildDeploymentPreviewService()

	/**
	 * Build the DeploymentService.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return DeploymentService The service.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private static function buildDeploymentService(ContainerInterface $container): DeploymentService {
		return new DeploymentService(
			values: new DeploymentValues(
				drafts: $container->get(ConfigurationDraftService::class),
				previews: $container->get(DeploymentPreviewService::class),
				store: $container->get(ConfigurationValueStore::class)
			),
			records: new DeploymentRecords(
				deployments: $container->get(ConfigurationDeploymentMapperInterface::class),
				sets: $container->get(ConfigurationDraftSetMapperInterface::class),
				db: $container->get('OCP\IDBConnection')
			),
			session: $container->get('OCP\IUserSession'),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end buildDeploymentService()

	/**
	 * Build the ConfigurationExplainer.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ConfigurationExplainer The explainer.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private static function buildConfigurationExplainer(ContainerInterface $container): ConfigurationExplainer {
		return new ConfigurationExplainer(
			store: $container->get(ConfigurationValueStore::class),
			deployments: $container->get(ConfigurationDeploymentMapperInterface::class),
			bindings: $container->get(ConfigurationBindingMapperInterface::class),
			divergence: new ShippedDivergenceReport(
				schemas: $container->get(SchemaMapperInterface::class),
				baselines: $container->get(ShippedBaselineStore::class),
				comparator: new DivergenceComparator(parts: new DescriptorParts()),
				attribution: new LocalEditAttribution(
					history: $container->get(SchemaEditHistoryInterface::class),
					logger: $container->get(LoggerInterface::class)
				)
			)
		);
	}//end buildConfigurationExplainer()

	/**
	 * Build the bundle service over the bindings, the layered values and the drafts.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ConfigurationBundleService The service.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private static function buildConfigurationBundleService(ContainerInterface $container): ConfigurationBundleService {
		return new ConfigurationBundleService(
			bindings: $container->get(ConfigurationBindingMapperInterface::class),
			values: $container->get(ConfigurationValueMapper::class),
			drafts: $container->get(ConfigurationDraftService::class),
			session: $container->get('OCP\IUserSession')
		);
	}//end buildConfigurationBundleService()

	/**
	 * Build the draft gate the settings facade asks before every write.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return SettingsDraftGate The gate.
	 *
	 * @spec openspec/specs/settings-management/spec.md
	 */
	private static function buildSettingsDraftGate(ContainerInterface $container): SettingsDraftGate {
		return new SettingsDraftGate(
			drafts: $container->get(ConfigurationDraftService::class),
			store: $container->get(ConfigurationValueStore::class),
			domains: new SettingsDomainMap(),
			appConfig: $container->get('OCP\IAppConfig'),
			appName: 'openregister'
		);
	}//end buildSettingsDraftGate()

	/**
	 * Build the seed action over the drafts, the live values and the settings getters.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ConfigurationSeedService The service.
	 *
	 * @spec openspec/specs/settings-management/spec.md
	 */
	private static function buildConfigurationSeedService(ContainerInterface $container): ConfigurationSeedService {
		return new ConfigurationSeedService(
			drafts: $container->get(ConfigurationDraftService::class),
			store: $container->get(ConfigurationValueStore::class),
			settings: $container->get(SettingsService::class),
			// The leaf apps' seed providers; without it every provider-backed
			// seed action answers "unknown provider".
			providers: $container->get(SeedActionProviderRegistry::class)
		);
	}//end buildConfigurationSeedService()
}//end class
