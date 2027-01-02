<?php

/**
 * OpenRegister Configuration Service
 *
 * This file contains the service class for handling configuration imports and exports
 * in the OpenRegister application, supporting various formats including OpenAPI.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-28
 */

namespace OCA\OpenRegister\Service;

use DateTime;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCA\OpenRegister\Service\Configuration\AppImportJobRecorder;
use OCA\OpenRegister\Service\Configuration\CacheHandler;
use OCA\OpenRegister\Service\Configuration\ConfigurationGitHosts;
use OCA\OpenRegister\Service\Configuration\ConfigurationJsonImport;
use OCA\OpenRegister\Service\Configuration\ConfigurationFileImport;
use OCA\OpenRegister\Service\Configuration\ConfigurationServicePlatform;
use OCA\OpenRegister\Service\Configuration\ConfigurationTransferHandlers;
use OCA\OpenRegister\Service\Configuration\ExportHandler;
use OCA\OpenRegister\Service\Configuration\FetchHandler;
use OCA\OpenRegister\Service\Configuration\GitHubHandler;
use OCA\OpenRegister\Service\Configuration\GitLabHandler;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\ImportSelection;
use OCA\OpenRegister\Service\Configuration\PreviewHandler;
use OCA\OpenRegister\Service\Configuration\UploadHandler;
use OCA\OpenRegister\Support\FleetAppId;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\RepositorySearchPage;

/**
 * Class ConfigurationService
 *
 * Service for importing and exporting configurations in various formats.
 *
 * @package OCA\OpenRegister\Service
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyFields)            Configuration service coordinates many handler classes
 * @SuppressWarnings(PHPMD.LongVariable)
 */
class ConfigurationService implements ConfigurationServiceInterface {

	/**
	 * The comparison message when the remote version is no update, by version_compare(remote, local).
	 *
	 * @var array<int, string>
	 */
	private const NO_UPDATE_MESSAGES = [
		0 => 'Local version is up to date',
		-1 => 'Local version is newer than remote version',
	];

	/**
	 * Configuration mapper instance for handling configuration operations.
	 *
	 * @var ConfigurationMapperInterface The configuration mapper instance.
	 */
	private ConfigurationMapperInterface $configurationMapper;

	/**
	 * App manager for checking installed apps
	 *
	 * Used to check if OpenConnector app is installed.
	 *
	 * @var IAppManager App manager instance
	 */
	private readonly IAppManager $appManager;

	/**
	 * Container for getting services
	 *
	 * Used to lazily load OpenConnector service when needed.
	 *
	 * @var ContainerInterface Container instance
	 */
	private readonly ContainerInterface $container;

	/**
	 * App config for storing configuration metadata
	 *
	 * Used for reading and writing configuration metadata.
	 *
	 * @var IAppConfig App config instance
	 */
	private readonly IAppConfig $appConfig;

	/**
	 * Logger instance for logging operations.
	 *
	 * @var LoggerInterface The logger instance.
	 */
	private LoggerInterface $logger;

	/**
	 * Export handler for configuration export operations.
	 *
	 * @var ExportHandler The export handler instance.
	 */
	private readonly ExportHandler $exportHandler;

	/**
	 * Upload handler for file upload and JSON parsing operations.
	 *
	 * @var UploadHandler The upload handler instance.
	 */
	private readonly UploadHandler $uploadHandler;




	/**
	 * GitHub handler for GitHub API operations
	 *
	 * @var GitHubHandler The GitHub handler instance.
	 */
	private readonly GitHubHandler $githubHandler;

	/**
	 * GitLab handler for GitLab API operations
	 *
	 * @var GitLabHandler The GitLab handler instance.
	 */
	private readonly GitLabHandler $gitlabHandler;

	/**
	 * Cache handler for configuration caching
	 *
	 * @var CacheHandler The cache handler instance.
	 */
	private readonly CacheHandler $cacheHandler;

	/**
	 * Preview handler for configuration preview operations
	 *
	 * @var PreviewHandler The preview handler instance.
	 */
	private readonly PreviewHandler $previewHandler;

	/**
	 * OpenConnector configuration service for optional integration.
	 *
	 * @var object|null The OpenConnector configuration service instance.
	 */
	private ?object $openConnectorConfigurationService = null;

	/**
	 * Constructor
	 *
	 * Initializes service with required dependencies for configuration operations.
	 *
	 * @param ConfigurationMapperInterface           $configurationMapper Configuration mapper for configuration operations
	 * @param ConfigurationServicePlatform  $platform            App manager, container, app config and logger
	 * @param ConfigurationGitHosts         $gitHosts            The GitHub and GitLab handlers
	 * @param ConfigurationTransferHandlers $transfer            The cache, preview, export and upload handlers
	 *
	 * @return void
	 */
	public function __construct(
		ConfigurationMapperInterface $configurationMapper,
		ConfigurationServicePlatform $platform,
		ConfigurationGitHosts $gitHosts,
		// NOTE: ImportHandler is lazy-loaded via getImportHandler() to prevent circular dependency.
		ConfigurationTransferHandlers $transfer,
	) {
		// Store dependencies for use in service methods.
		$this->configurationMapper = $configurationMapper;
		$this->takePlatform(platform: $platform);
		$this->takeHandlers(gitHosts: $gitHosts, transfer: $transfer);

		// NOTE: PreviewHandler wiring removed to prevent circular dependency during construction.
		// PreviewHandler should use lazy loading or dependency injection if it needs ConfigurationService.
	}//end __construct()

	/**
	 * Keep the app manager, container, app config and logger of the platform.
	 *
	 * @param ConfigurationServicePlatform $platform App manager, container, app config and logger.
	 *
	 * @return void
	 *
	 * @spec exclude Construction helper; no business logic.
	 */
	private function takePlatform(ConfigurationServicePlatform $platform): void {
		$this->appManager = $platform->appManager;
		$this->container  = $platform->container;
		$this->appConfig  = $platform->appConfig;
		$this->logger     = $platform->logger;
	}//end takePlatform()

	/**
	 * Keep the git host handlers and the cache, preview, export and upload handlers.
	 *
	 * @param ConfigurationGitHosts         $gitHosts The GitHub and GitLab handlers.
	 * @param ConfigurationTransferHandlers $transfer The cache, preview, export and upload handlers.
	 *
	 * @return void
	 *
	 * @spec exclude Construction helper; no business logic.
	 */
	private function takeHandlers(ConfigurationGitHosts $gitHosts, ConfigurationTransferHandlers $transfer): void {
		$this->githubHandler  = $gitHosts->githubHandler;
		$this->gitlabHandler  = $gitHosts->gitlabHandler;
		$this->cacheHandler   = $transfer->cacheHandler;
		$this->previewHandler = $transfer->previewHandler;
		$this->exportHandler  = $transfer->exportHandler;
		// NOTE: ImportHandler is lazy-loaded via getImportHandler().
		$this->uploadHandler = $transfer->uploadHandler;
	}//end takeHandlers()

	/**
	 * Lazy load ImportHandler to break circular dependency.
	 *
	 * ImportHandler is not injected in constructor because it would create a circular dependency:
	 * ConfigurationService → ImportHandler → (various mappers) → ConfigurationService
	 *
	 * Instead, we load it on-demand when needed.
	 *
	 * @return ImportHandler The import handler instance.
	 */
	private function getImportHandler(): ImportHandler {
		// Always get a fresh instance from the container to avoid circular dependency issues.
		// The container handles caching/singletons if configured.
		return $this->container->get('OCA\OpenRegister\Service\Configuration\ImportHandler');
	}//end getImportHandler()

	/**
	 * Get FetchHandler instance.
	 *
	 * FetchHandler is responsible for fetching configuration data from remote sources.
	 * It was extracted to avoid circular dependencies between ConfigurationService and PreviewHandler.
	 *
	 * @return FetchHandler The fetch handler instance.
	 */
	private function getFetchHandler(): FetchHandler {
		// Instantiate directly since FetchHandler is not registered in DI container.
		return new FetchHandler(
			client: $this->container->get(Client::class),
			logger: $this->container->get(LoggerInterface::class)
		);
	}//end getFetchHandler()

	/**
	 * Checks if the OpenConnector service is available from the container.
	 *
	 * @return bool True if the OpenConnector service is available, false otherwise.
	 * @throws ContainerExceptionInterface|NotFoundExceptionInterface
	 *
	 * @spec exclude Facade plumbing: peer-app presence probe (installed-apps check + container resolve), no standalone behavioral contract.
	 */
	#[\Override]
	public function hasOpenConnector(): bool {
		// Both halves resolve through FleetAppId: the app is `integriq` with
		// namespace OCA\Integriq on development and `openconnector` with
		// OCA\OpenConnector on beta/main. A membership test against the id an
		// instance does not carry is simply false, and `$container->get()` on
		// the wrong FQCN throws into the catch below — so a stale name here
		// reported "no connector" instead of failing, and the connector half
		// of every configuration export was quietly dropped.
		if (FleetAppId::isInstalled($this->appManager, 'integriq') === false) {
			return false;
		}

		$serviceName = FleetAppId::resolveClass('integriq', 'Service\\ConfigurationService');
		if ($serviceName === null) {
			return false;
		}

		try {
			$this->openConnectorConfigurationService = $this->container->get($serviceName);
			return true;
		} catch (Exception $e) {
			// If the service is not available, return false.
			return false;
		}
	}//end hasOpenConnector()

	/**
	 * Build OpenAPI Specification from configuration or register
	 *
	 * @param array|Configuration|Register $input The configuration array, Configuration object,
	 *                                            or Register object to build the OAS from.
	 * @param bool $includeObjects Whether to include objects in the registers.
	 *
	 * @psalm-param   array<string, mixed>|Configuration|Register $input
	 * @phpstan-param array<string, mixed>|Configuration|Register $input
	 *
	 * @return array The OpenAPI specification.
	 *
	 * @throws Exception If configuration is invalid.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)  Toggle to include/exclude objects in export
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Export requires handling multiple input types
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-6
	 */
	#[\Override]
	public function exportConfig(array|Configuration|Register $input = [], bool $includeObjects = false): array {
		// Delegate to ExportHandler for the actual export logic.
		$openConnectorService = null;
		$openConnector = $this->hasOpenConnector();
		if ($openConnector === true) {
			$openConnectorService = $this->openConnectorConfigurationService;
		}

		return $this->exportHandler->exportConfig(
			input: $input,
			includeObjects: $includeObjects,
			openConnectorService: $openConnectorService
		);
	}//end exportConfig()

	/**
	 * Gets the uploaded json from the request data and returns it as a PHP array.
	 * Will first try to find an uploaded 'file', then if an 'url' is present in the body,
	 * and lastly if a 'json' dump has been posted.
	 *
	 * @param array $data All request params
	 * @param array|null $uploadedFiles The uploaded files array
	 *
	 * @return JSONResponse|array A PHP array with the uploaded json data or a JSONResponse in case of an error
	 *
	 * @throws Exception
	 * @throws GuzzleException
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-6
	 */
	#[\Override]
	public function getUploadedJson(array $data, ?array $uploadedFiles): array|JSONResponse {
		// Delegate to UploadHandler for processing uploaded JSON data.
		return $this->uploadHandler->getUploadedJson(
			data: $data,
			uploadedFiles: $uploadedFiles
		);
	}//end getUploadedJson()

	/**
	 * Uses Guzzle to call the given URL and returns response as PHP array (DELEGATED).
	 *
	 * @param string $url The URL to call.
	 *
	 * @throws GuzzleException
	 *
	 * @return JSONResponse|array
	 *
	 * @psalm-return JSONResponse<400, array{error: string, 'Content-Type'?: string}, array{}>|array
	 */

	/**
	 * Get JSON data from a URL.
	 *
	 * @param string $url The URL to fetch JSON from.
	 *
	 * @return array|JSONResponse The parsed JSON data or error response.
	 *
	 * @deprecated Use FetchHandler::getJSONfromURL() directly instead.
	 */
	private function getJSONfromURL(string $url): array|JSONResponse {
		return $this->getFetchHandler()->getJSONfromURL($url);
	}//end getJSONfromURL()

	/**
	 * Import configuration from a JSON file.
	 *
	 * This method imports configuration data from a JSON file. It can handle:
	 * - Full configurations with schemas, registers, and objects
	 * - Partial configurations with only objects (using existing schemas and registers)
	 * - Objects with references to existing schemas and registers
	 * - Version checking to prevent unnecessary imports
	 *
	 * ⚠️ IMPORTANT: This method MUST be called with a Configuration entity.
	 * Direct calls without a Configuration entity will throw an exception.
	 * This ensures proper tracking of imported entities.
	 *
	 * @param array $data The configuration JSON content
	 * @param Configuration|null $configuration The configuration entity (REQUIRED)
	 * @param string|null $owner The owner of the imported data (deprecated, use configuration->app)
	 * @param string|null $appId The app ID for version tracking (deprecated, use configuration->app)
	 * @param string|null $version The version for version tracking (deprecated, use data version)
	 * @param bool $force Force import even if the same or newer version already exists
	 *
	 * @throws Exception If called without a Configuration entity or if import fails
	 * @return array Array of created/updated entities
	 *
	 * @phpstan-return array{
	 *     registers: array<Register>,
	 *     schemas: array<Schema>,
	 *     objects: array<ObjectEntity>,
	 *     endpoints: array,
	 *     sources: array,
	 *     mappings: array,
	 *     jobs: array,
	 *     synchronizations: array,
	 *     rules: array
	 * }
	 *
	 * @deprecated Use importConfiguration(ConfigurationJsonImport) instead; this wrapper is removed in the next major version.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)    Force flag to override version checks
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Configuration import requires many optional parameters
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-28
	 */
	#[\Override]
	public function importFromJson(
		array $data,
		?Configuration $configuration = null,
		?string $owner = null,
		?string $appId = null,
		?string $version = null,
		bool $force = false,
	): array {
		$import = (new ConfigurationJsonImport(data: $data, configuration: $configuration))->ownedBy(owner: $owner)->forApp(appId: $appId);
		return $this->importConfiguration(import: $import->atVersion(version: $version)->forced(force: $force));
	}//end importFromJson()

	/**
	 * Import one configuration array, tracked on its Configuration entity (the typed form of importFromJson()).
	 *
	 * @param ConfigurationJsonImport $import The data, the Configuration it is tracked on, owner, app, version and force.
	 *
	 * @throws Exception If the import has no Configuration entity or fails.
	 *
	 * @return array Array of created/updated entities, keyed as importFromJson() returns them.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function importConfiguration(ConfigurationJsonImport $import): array {
		$this->enableOpenConnectorFor(data: $import->data);
		return $this->getImportHandler()->importConfiguration(import: $import);
	}//end importConfiguration()

	/**
	 * Enable installing OpenConnector resources when the data carries an OpenConnector-specific component.
	 *
	 * @param array $data The configuration JSON content.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-28
	 */
	private function enableOpenConnectorFor(array $data): void {
		// If a OpenConnector specific object is in the data, enable installing OpenConnector resources.
		$openConnectorResources = ['mappings', 'jobs', 'synchronizations', 'rules', 'sources'];
		if (count(array_intersect(array_keys($data['components']), $openConnectorResources)) > 0
			&& $this->hasOpenConnector() === true
		) {
			$this->getImportHandler()->setOpenConnectorConfigurationService($this->openConnectorConfigurationService);
		}
	}//end enableOpenConnectorFor()

	/**
	 * Import configuration from a file path.
	 *
	 * This method reads a configuration file from the filesystem and imports it.
	 * It's designed to be used by apps that store their configurations as JSON files
	 * and want OpenRegister to handle the file reading and import process.
	 *
	 * The file path should be relative to the Nextcloud root
	 * (e.g., 'apps-extra/opencatalogi/lib/Settings/publication_register.json')
	 * This enables the cron job to later check if the configuration file has been updated.
	 *
	 * @param string $appId The application ID (e.g. 'opencatalogi')
	 * @param string $filePath The file path relative to Nextcloud root
	 * @param string $version The version of the configuration
	 * @param bool $force Whether to force import regardless of version checks
	 *
	 * @return (ObjectEntity|Register|Schema|mixed)[][] Import result with counts and IDs
	 *
	 * @throws Exception If file cannot be read or import fails
	 *
	 * @since 0.2.10
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 *
	 * @psalm-return array{
	 *     registers: array<Register>,
	 *     schemas: array<Schema>,
	 *     objects: array<ObjectEntity>,
	 *     endpoints: array,
	 *     sources: array,
	 *     mappings: array,
	 *     jobs: array,
	 *     synchronizations: array,
	 *     rules: array
	 * }
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Force flag to override version checks
	 *
	 * @deprecated Use importApp(new AppImport(...)); the force flag goes once no app passes it.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-6
	 */
	#[\Override]
	public function importFromFilePath(string $appId, string $filePath, string $version, bool $force = false): array {
		return $this->getImportHandler()->importFile(
			import: new ConfigurationFileImport(appId: $appId, filePath: $filePath, version: $version, force: $force)
		);
	}//end importFromFilePath()

	/**
	 * Import configuration from an app's JSON data.
	 *
	 * This is a convenience wrapper method for apps that want to import their
	 * configuration without manually managing Configuration entities. It:
	 * - Finds or creates a Configuration entity for the app
	 * - Handles version checking
	 * - Calls importFromJson with proper entity tracking
	 *
	 * @param string $appId The application ID (e.g. 'opencatalogi')
	 * @param array $data The configuration data to import
	 * @param string $version The version of the configuration
	 * @param bool $force Whether to force import regardless of version checks
	 *
	 * @return array The import results
	 * @throws Exception If import fails
	 *
	 * @phpstan-return array{
	 *     registers: array<Register>,
	 *     schemas: array<Schema>,
	 *     objects: array<ObjectEntity>,
	 *     endpoints: array,
	 *     sources: array,
	 *     mappings: array,
	 *     jobs: array,
	 *     synchronizations: array,
	 *     rules: array
	 * }
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Force flag to override version checks
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-6
	 */
	#[\Override]
	public function importFromApp(string $appId, array $data, string $version, bool $force = false): array {
		return $this->importApp(import: new AppImport(appId: $appId, data: $data, version: $version, force: $force));
	}//end importFromApp()

	/**
	 * Import the configuration an app ships, version-checked unless the import says it is forced.
	 *
	 * @param AppImport $import The app, its decoded configuration, its version and whether it is forced.
	 *
	 * @return array The import results
	 *
	 * @throws Exception If import fails
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	#[\Override]
	public function importApp(AppImport $import): array {
		// App config imports are code-initiated (the data is the app's own
		// shipped register config) but frequently run without a user session:
		// app boot happens before session resolution and webcron never has
		// one. Run them as a scoped system operation so RBAC treats them like
		// the CLI cron path instead of denying them as anonymous every boot.
		// NOSEMGREP: php.lang.security.exec-use.exec-use -- SystemOperationContext is a scope flag, no process is started.
		return (new SystemOperationContext())->run(
			fn (): array => $this->getImportHandler()->importApp(import: $import)
		);
	}//end importApp()

	/**
	 * The recorded import jobs of an app id, oldest first.
	 *
	 * Only jobs that created at least one traceable object are recorded, so an
	 * empty list means there is nothing an app can remove by job; a setup
	 * wizard hides its "remove this example set" button then.
	 *
	 * @param string $appId The app id the imports ran under (e.g. `learniq.demo`).
	 *
	 * @return array<int, array{jobId: string, version: string, created: int, importedAt: string}>
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-app-must-be-able-to-remove-the-objects-its-recorded-imports-created
	 */
	#[\Override]
	public function listImportJobs(string $appId): array {
		return $this->getImportJobRecorder()->jobs(appId: $appId);
	}//end listImportJobs()

	/**
	 * Soft-delete every object the recorded imports of an app id created.
	 *
	 * The call a setup wizard's "remove this example set" makes. It runs
	 * in-process and as a system operation, as importFromApp() did: the
	 * objects were written by the system, and an administrator's own RBAC on,
	 * say, an append-only schema must not stop the app removing its own
	 * example rows. WHO may remove is the calling app's decision; nothing
	 * routes here over HTTP.
	 *
	 * A job whose report has no errors is forgotten. A job with errors stays
	 * recorded, so the removal can be retried or finished with
	 * `occ openregister:objects:purge --import-job <id>`.
	 *
	 * @param string $appId The app id the imports ran under.
	 *
	 * @return array{appId: string, jobs: array<int, array<string, mixed>>, softDeleted: int, errors: array<int, array<string, string>>}
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-app-must-be-able-to-remove-the-objects-its-recorded-imports-created
	 */
	#[\Override]
	public function softDeleteAppImports(string $appId): array {
		// NOSEMGREP: php.lang.security.exec-use.exec-use -- SystemOperationContext is a scope flag, no process is started.
		return (new SystemOperationContext())->run(
			fn (): array => $this->removeRecordedImports(appId: $appId)
		);
	}//end softDeleteAppImports()

	/**
	 * Remove each recorded import of an app id and forget the clean ones.
	 *
	 * @param string $appId The app id the imports ran under.
	 *
	 * @return array{appId: string, jobs: array<int, array<string, mixed>>, softDeleted: int, errors: array<int, array<string, string>>}
	 */
	private function removeRecordedImports(string $appId): array {
		$recorder = $this->getImportJobRecorder();
		$importService = $this->container->get(ImportService::class);

		$summary = ['appId' => $appId, 'jobs' => [], 'softDeleted' => 0, 'errors' => []];
		foreach ($recorder->jobs(appId: $appId) as $job) {
			$report = $importService->softDeleteByImportJobId(importJobId: $job['jobId']);
			$summary['jobs'][] = $report;
			$summary['softDeleted'] += count($report['softDeleted']);
			$summary['errors'] = array_merge($summary['errors'], $this->removalErrors(importJobId: $job['jobId'], errors: $report['errors']));

			if ($report['errors'] === []) {
				$recorder->forget(appId: $appId, importJobId: $job['jobId']);
			}
		}

		return $summary;
	}//end removeRecordedImports()

	/**
	 * The errors of one import's removal, each naming the import job.
	 *
	 * @param string                                       $importJobId The import job.
	 * @param array<int, array{uuid: string, error: string}> $errors      The objects that could not be removed.
	 *
	 * @return array<int, array{importJobId: string, uuid: string, error: string}>
	 */
	private function removalErrors(string $importJobId, array $errors): array {
		return array_map(
			static fn (array $error): array => ['importJobId' => $importJobId, 'uuid' => $error['uuid'], 'error' => $error['error']],
			array_values($errors)
		);
	}//end removalErrors()

	/**
	 * The app import job recorder, resolved lazily like the ImportHandler.
	 *
	 * @return AppImportJobRecorder
	 */
	private function getImportJobRecorder(): AppImportJobRecorder {
		return $this->container->get(AppImportJobRecorder::class);
	}//end getImportJobRecorder()

	/**
	 * Check the remote version of a configuration
	 *
	 * Fetches the configuration from the source URL and extracts its version.
	 * Updates the configuration entity with the remote version and last checked timestamp.
	 *
	 * @param Configuration $configuration The configuration to check
	 *
	 * @return string|null The remote version, or null if check failed
	 * @throws GuzzleException If HTTP request fails
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-7
	 */
	#[\Override]
	public function checkRemoteVersion(Configuration $configuration): ?string {
		$sourceUrl = $this->remoteSourceUrl(configuration: $configuration);
		if ($sourceUrl === null) {
			return null;
		}

		return $this->checkVersionAt(configuration: $configuration, sourceUrl: $sourceUrl);
	}//end checkRemoteVersion()

	/**
	 * Record the remote version found at a source URL; a failed request is logged and rethrown, anything else logged.
	 *
	 * @param Configuration $configuration The configuration to update.
	 * @param string        $sourceUrl     The configuration's source URL.
	 *
	 * @return string|null The remote version, or null when there is none or the check failed.
	 *
	 * @throws GuzzleException If the HTTP request fails.
	 */
	private function checkVersionAt(Configuration $configuration, string $sourceUrl): ?string {
		try {
			return $this->recordRemoteVersion(configuration: $configuration, sourceUrl: $sourceUrl);
		} catch (GuzzleException $e) {
			$message = "[ConfigurationService] Failed to check remote version for configuration {$configuration->getId()}: {$e->getMessage()}";
			$this->logger->error(message: $message, context: $this->logContext());
			throw $e;
		} catch (Exception $e) {
			$message = '[ConfigurationService] Unexpected error checking remote version: '.$e->getMessage();
			$this->logger->error(message: $message, context: $this->logContext());
			return null;
		}//end try
	}//end checkVersionAt()

	/**
	 * The context every log line of this service carries: this file and line, then the given values.
	 *
	 * @param array<string, mixed> $extra The values to add.
	 *
	 * @return array<string, mixed>
	 */
	private function logContext(array $extra=[]): array {
		return (['file' => __FILE__, 'line' => __LINE__] + $extra);
	}//end logContext()

	/**
	 * Fetch a configuration's remote version and record it, with the time it was checked.
	 *
	 * @param Configuration $configuration The configuration to update.
	 * @param string        $sourceUrl     The configuration's source URL.
	 *
	 * @return string|null The remote version, or null when the remote has none.
	 *
	 * @throws GuzzleException If the HTTP request fails.
	 * @throws Exception       If saving the configuration fails.
	 */
	private function recordRemoteVersion(Configuration $configuration, string $sourceUrl): ?string {
		$remoteVersion = $this->fetchRemoteVersion(sourceUrl: $sourceUrl);
		if ($remoteVersion === null) {
			return null;
		}

		$configuration->setRemoteVersion($remoteVersion);
		$configuration->setLastChecked(new DateTime());
		$this->configurationMapper->update($configuration);

		$configId = $configuration->getId();
		$this->logger->info(
			message: "[ConfigurationService] Checked remote version for configuration {$configId}: {$remoteVersion}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return $remoteVersion;
	}//end recordRemoteVersion()

	/**
	 * The source URL of a remote configuration, or null (logged) when it has none to check.
	 *
	 * @param Configuration $configuration The configuration.
	 *
	 * @return string|null The source URL.
	 */
	private function remoteSourceUrl(Configuration $configuration): ?string {
		if ($configuration->isRemoteSource() === false) {
			$message = '[ConfigurationService] Configuration is not from a remote source, skipping version check';
			$this->logger->info(message: $message, context: $this->logContext());
			return null;
		}

		$sourceUrl = $configuration->getSourceUrl();
		if (empty($sourceUrl) === true) {
			$message = '[ConfigurationService] Configuration has no source URL, cannot check remote version';
			$this->logger->warning(message: $message, context: $this->logContext());
			return null;
		}

		return $sourceUrl;
	}//end remoteSourceUrl()

	/**
	 * Fetch a remote configuration and read its version: `version`, else `info.version`.
	 *
	 * @param string $sourceUrl The configuration's URL.
	 *
	 * @return mixed The version, or null (logged) when the fetch failed or there is none.
	 */
	private function fetchRemoteVersion(string $sourceUrl): mixed {
		$remoteData = $this->fetchRemoteData(sourceUrl: $sourceUrl);
		if ($remoteData === null) {
			return null;
		}

		$remoteVersion = $this->versionOf(document: $remoteData);
		if ($remoteVersion === null) {
			$this->logger->warning(message: '[ConfigurationService] Remote configuration does not contain a version field', context: $this->logContext());
		}

		return $remoteVersion;
	}//end fetchRemoteVersion()

	/**
	 * Fetch a remote configuration document, or null (logged) when the fetch failed.
	 *
	 * @param string $sourceUrl The configuration's URL.
	 *
	 * @return array|null The document.
	 */
	private function fetchRemoteData(string $sourceUrl): ?array {
		$remoteData = $this->getJSONfromURL(url: $sourceUrl);
		if ($remoteData instanceof JSONResponse) {
			$this->logger->error(
				message: '[ConfigurationService] Failed to fetch remote configuration',
				context: $this->logContext(extra: ['error' => $remoteData->getData()])
			);
			return null;
		}

		return $remoteData;
	}//end fetchRemoteData()

	/**
	 * A configuration document's version: `version`, else `info.version`, else null.
	 *
	 * @param array $document The configuration document.
	 *
	 * @return mixed The version.
	 */
	private function versionOf(array $document): mixed {
		return $document['version'] ?? $document['info']['version'] ?? null;
	}//end versionOf()

	/**
	 * Compare versions and get update status
	 *
	 * Returns detailed information about version comparison including
	 * whether an update is available and what the versions are.
	 *
	 * @param Configuration $configuration The configuration to compare versions for
	 *
	 * @return (bool|null|string)[]
	 *
	 * @phpstan-return array{
	 *     hasUpdate: bool,
	 *     localVersion: string|null,
	 *     remoteVersion: string|null,
	 *     lastChecked: string|null,
	 *     message: string
	 * }
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-7
	 */
	#[\Override]
	public function compareVersions(Configuration $configuration): array {
		$localVersion = $configuration->getLocalVersion();
		$remoteVersion = $configuration->getRemoteVersion();
		$lastCheckedFormatted = $configuration->getLastChecked()?->format('c');

		// The verdict overwrites hasUpdate and message in place, so the key order stays.
		$result = [
			'hasUpdate' => false,
			'localVersion' => $localVersion,
			'remoteVersion' => $remoteVersion,
			'lastChecked' => $lastCheckedFormatted,
			'message' => '',
		];

		return array_merge($result, $this->versionVerdict(localVersion: $localVersion, remoteVersion: $remoteVersion));
	}//end compareVersions()

	/**
	 * Whether a remote version is an update over a local one, and the message saying so.
	 *
	 * @param string|null $localVersion  The installed version, null when unknown.
	 * @param string|null $remoteVersion The remote version, null when not checked yet.
	 *
	 * @return array{hasUpdate: bool, message: string} The verdict.
	 */
	private function versionVerdict(string|null $localVersion, string|null $remoteVersion): array {
		if ($localVersion === null) {
			return ['hasUpdate' => false, 'message' => 'No local version information available'];
		}

		if ($remoteVersion === null) {
			return ['hasUpdate' => false, 'message' => 'No remote version information available. Check remote version first.'];
		}

		$comparison = version_compare($remoteVersion, $localVersion);
		if ($comparison > 0) {
			return ['hasUpdate' => true, 'message' => "Update available: {$localVersion} → {$remoteVersion}"];
		}

		return ['hasUpdate' => false, 'message' => self::NO_UPDATE_MESSAGES[$comparison]];
	}//end versionVerdict()

	/**
	 * Fetch remote configuration data.
	 *
	 * Downloads the configuration file from the source URL and returns
	 * the parsed data as an array. Delegates to FetchHandler for actual fetching.
	 *
	 * @param Configuration $configuration The configuration to fetch.
	 *
	 * @return JSONResponse|array The fetched configuration data or error response.
	 *
	 * @throws GuzzleException If HTTP request fails.
	 *
	 * @psalm-return JSONResponse<400|500, array{error: string, 'Content-Type'?: string}, array{}>|array
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-6
	 */
	#[\Override]
	public function fetchRemoteConfiguration(Configuration $configuration): array|JSONResponse {
		return $this->getFetchHandler()->fetchRemoteConfiguration($configuration);
	}//end fetchRemoteConfiguration()

	/**
	 * Preview configuration changes before importing
	 *
	 * Compares the remote configuration with local entities and returns
	 * a detailed list of changes that would be applied, organized by entity type.
	 * Each change includes the action (create/update/skip), current state,
	 * and proposed state.
	 *
	 * @param Configuration $configuration The configuration to preview
	 *
	 * @throws GuzzleException If fetching remote configuration fails
	 *
	 * @return array|JSONResponse Preview data with registers, schemas, objects, endpoints, and metadata.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-6
	 */
	#[\Override]
	public function previewConfigurationChanges(Configuration $configuration): array|JSONResponse {
		return $this->previewHandler->previewConfigurationChanges($configuration);
	}//end previewConfigurationChanges()

	/**
	 * Get the configured app version from appconfig
	 *
	 * This method retrieves the stored version of a given app from the appconfig,
	 * which is used to track which version of configuration was last imported.
	 *
	 * @param string $appId The app ID to get the version for.
	 *
	 * @return null|string The configured version or null if not set.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-7
	 */
	#[\Override]
	public function getConfiguredAppVersion(string $appId): ?string {
		try {
			return ($this->versionFromConfiguration(appId: $appId) ?? $this->legacyConfiguredVersion(appId: $appId));
		} catch (Exception $e) {
			// Log error and return null.
			$this->logger->error(
				message: '[ConfigurationService] Failed to get configured app version',
				context: $this->logContext(extra: ['appId' => $appId, 'error' => $e->getMessage()])
			);

			return null;
		}//end try
	}//end getConfiguredAppVersion()

	/**
	 * The version of the app's first (most recent) configuration.
	 *
	 * @param string $appId The app ID.
	 *
	 * @return string|null The version, or null when the app has no configuration or it carries none.
	 */
	private function versionFromConfiguration(string $appId): ?string {
		$configurations = $this->configurationMapper->findByApp($appId);
		if (count($configurations) === 0) {
			return null;
		}

		$version = $configurations[0]->getVersion();
		if ($version === null || $version === '') {
			return null;
		}

		return $version;
	}//end versionFromConfiguration()

	/**
	 * The version stored under the legacy `<appId>_config_version` app config key.
	 *
	 * @param string $appId The app ID.
	 *
	 * @return string|null The version, or null when the key is empty or unset.
	 */
	private function legacyConfiguredVersion(string $appId): ?string {
		$version = $this->appConfig->getValueString(
			app: 'openregister',
			key: $appId . '_config_version',
			default: ''
		);
		if ($version === '') {
			return null;
		}

		return $version;
	}//end legacyConfiguredVersion()

	/**
	 * Set the configured app version in appconfig
	 *
	 * This method stores the version of a configuration that was imported,
	 * allowing version tracking and comparison for updates.
	 *
	 * @param string $appId The app ID to set the version for.
	 * @param string $version The version to store.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-7
	 */
	#[\Override]
	public function setConfiguredAppVersion(string $appId, string $version): void {
		try {
			$this->storeConfiguredAppVersion(appId: $appId, version: $version);
		} catch (Exception $e) {
			// Log error but don't throw - version tracking is not critical.
			$this->logger->error(
				message: '[ConfigurationService] Failed to set configured app version',
				context: $this->logContext(extra: ['appId' => $appId, 'version' => $version, 'error' => $e->getMessage()])
			);
		}
	}//end setConfiguredAppVersion()

	/**
	 * Store an app's configured version under its `<appId>_config_version` app config key, and log it.
	 *
	 * @param string $appId   The app ID.
	 * @param string $version The version to store.
	 *
	 * @return void
	 */
	private function storeConfiguredAppVersion(string $appId, string $version): void {
		$this->appConfig->setValueString(
			app: 'openregister',
			key: $appId . '_config_version',
			value: $version
		);

		$this->logger->info(
			message: '[ConfigurationService] Configured app version updated',
			context: $this->logContext(extra: ['appId' => $appId, 'version' => $version])
		);
	}//end storeConfiguredAppVersion()

	/**
	 * Search GitHub for OpenRegister configurations
	 *
	 * Delegates to GitHubHandler.
	 *
	 * @param string $search Search terms
	 * @param int $page Page number
	 * @param int $perPage Results per page
	 *
	 * @throws Exception If search fails
	 *
	 * @return array Search results with total count, results array, page, and per_page.
	 *
	 * @spec exclude Facade plumbing: thin delegation to GitHubHandler::searchConfigurations, no standalone behavioral contract.
	 */
	#[\Override]
	public function searchGitHub(string $search = '', int $page = 1, int $perPage = 30): array {
		return $this->githubHandler->searchConfigurations(search: $search, page: new RepositorySearchPage(page: $page, perPage: $perPage));
	}//end searchGitHub()

	/**
	 * Search GitLab for OpenRegister configurations
	 *
	 * Delegates to GitLabHandler.
	 *
	 * @param string $search Search terms
	 * @param int $page Page number
	 * @param int $perPage Results per page
	 *
	 * @throws Exception If search fails
	 *
	 * @return array Search results with total count, results array, page, and per_page.
	 *
	 * @spec exclude Facade plumbing: thin delegation to GitLabHandler::searchConfigurations, no standalone behavioral contract.
	 */
	#[\Override]
	public function searchGitLab(string $search = '', int $page = 1, int $perPage = 30): array {
		return $this->gitlabHandler->searchConfigurations(search: $search, page: $page, perPage: $perPage);
	}//end searchGitLab()

	/**
	 * Get GitHubHandler for direct access
	 *
	 * @return GitHubHandler The GitHub handler
	 */
	#[\Override]
	public function getGitHubHandler(): GitHubHandler {
		return $this->githubHandler;
	}//end getGitHubHandler()

	/**
	 * Get GitLabHandler for direct access
	 *
	 * @return GitLabHandler The GitLab handler
	 */
	#[\Override]
	public function getGitLabHandler(): GitLabHandler {
		return $this->gitlabHandler;
	}//end getGitLabHandler()

	/**
	 * Get CacheHandler for direct access
	 *
	 * @return CacheHandler The cache handler
	 */
	#[\Override]
	public function getCacheHandler(): CacheHandler {
		return $this->cacheHandler;
	}//end getCacheHandler()

	/**
	 * Import a remote configuration, whole or narrowed to a selection.
	 *
	 * The preview's import endpoint passes what the administrator picked; the
	 * hourly ConfigurationCheckJob passes an empty selection, which means the
	 * whole remote document (seed data included). The document is fetched
	 * fresh, narrowed with ImportSelection, and handed to the importer, which
	 * keeps its per-entity version gates (`force` stays false).
	 *
	 * The configuration then tracks every register, schema and object the
	 * import returned, next to what it already tracked. Only a whole import
	 * moves `localVersion` to the remote version: after a partial one the rest
	 * of the update must stay on offer.
	 *
	 * @param Configuration $configuration Configuration to import
	 * @param array $selection Selected `registers`/`schemas` slugs and `register:schema:slug` object keys; empty = all
	 *
	 * @return array Import results, keyed as importFromJson() returns them
	 *
	 * @throws Exception When the remote document cannot be fetched or the import fails
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-selective-configuration-import-and-auto-update-must-import-what-they-name
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ImportSelection is a stateless helper over its arguments; there is nothing to inject.
	 */
	#[\Override]
	public function importConfigurationWithSelection(Configuration $configuration, array $selection): array {
		$remoteData = $this->fetchRemoteDocument(configuration: $configuration);
		$whole = ImportSelection::isEmpty(selection: $selection);
		$data = $this->selectedPart(remoteData: $remoteData, selection: $selection);
		if ($data === null) {
			return ['registers' => [], 'schemas' => [], 'objects' => []];
		}

		$result = $this->importSelectedPart(configuration: $configuration, data: $data);
		if ($whole === true) {
			$this->storeRemoteVersion(configuration: $configuration, remoteData: $remoteData);
		}

		$this->trackImported(configuration: $configuration, result: $result);
		$this->logImported(configuration: $configuration, context: (['whole' => $whole] + $this->importCounts(result: $result)));
		return $result;
	}//end importConfigurationWithSelection()

	/**
	 * Record the remote document's version as the configuration's local version, when it names one.
	 *
	 * @param Configuration $configuration Configuration that was imported
	 * @param array         $remoteData    The remote document the import read
	 *
	 * @return void
	 */
	private function storeRemoteVersion(Configuration $configuration, array $remoteData): void {
		$remoteVersion = $this->versionOf(document: $remoteData);
		if ($remoteVersion !== null) {
			$configuration->setLocalVersion((string)$remoteVersion);
		}
	}//end storeRemoteVersion()

	/**
	 * Import a configuration document under the configuration's app, with the schemas whose local edits were kept.
	 *
	 * The document is imported as its own version, else the configuration's. A selection keeps the remote
	 * document's `version` and `info`, so that is the remote document's version for a partial import too.
	 *
	 * @param Configuration $configuration The configuration.
	 * @param array         $data          The document to import.
	 *
	 * @return array Import results, keyed as importFromJson() returns them, plus `keptLocal`.
	 *
	 * @throws Exception When the import fails.
	 */
	private function importSelectedPart(Configuration $configuration, array $data): array {
		$this->getImportHandler()->takeKeptLocalReport();
		$result = $this->importFromJson(
			data: $data,
			configuration: $configuration,
			owner: $configuration->getApp(),
			appId: $configuration->getApp(),
			version: ($this->versionOf(document: $data) ?? $configuration->getVersion()),
			force: false
		);
		$result['keptLocal'] = ['schemas' => $this->getImportHandler()->takeKeptLocalReport()];

		return $result;
	}//end importSelectedPart()

	/**
	 * Fetch a configuration's remote document, or throw when it cannot be fetched.
	 *
	 * @param Configuration $configuration The configuration.
	 *
	 * @return array The remote document.
	 *
	 * @throws Exception When the remote document cannot be fetched.
	 */
	private function fetchRemoteDocument(Configuration $configuration): array {
		$remoteData = $this->fetchRemoteConfiguration(configuration: $configuration);
		if ($remoteData instanceof JSONResponse) {
			$error = $remoteData->getData()['error'] ?? 'unknown error';
			throw new Exception('Failed to fetch remote configuration: ' . $error);
		}

		return $remoteData;
	}//end fetchRemoteDocument()

	/**
	 * The part of a remote document a selection names: all of it for an empty selection.
	 *
	 * @param array $remoteData The remote document.
	 * @param array $selection  The selection; empty = all.
	 *
	 * @return array|null The document to import, or null when the selection names nothing in it.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ImportSelection is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function selectedPart(array $remoteData, array $selection): ?array {
		if (ImportSelection::isEmpty(selection: $selection) === true) {
			return $remoteData;
		}

		$data = ImportSelection::filter(document: $remoteData, selection: $selection);
		if (ImportSelection::hasContent(filtered: $data) === false) {
			return null;
		}

		return $data;
	}//end selectedPart()

	/**
	 * Track every register, schema and object an import returned on the configuration, and save it.
	 *
	 * @param Configuration $configuration The configuration.
	 * @param array         $result        The import results.
	 *
	 * @return void
	 */
	private function trackImported(Configuration $configuration, array $result): void {
		$configuration->setRegisters($this->mergeIds(existing: $configuration->getRegisters(), entities: $result['registers'] ?? []));
		$configuration->setSchemas($this->mergeIds(existing: $configuration->getSchemas(), entities: $result['schemas'] ?? []));
		$configuration->setObjects($this->mergeIds(existing: $configuration->getObjects(), entities: $result['objects'] ?? []));
		$this->configurationMapper->update($configuration);
	}//end trackImported()

	/**
	 * Log that a configuration was imported.
	 *
	 * @param Configuration        $configuration The configuration.
	 * @param array<string, mixed> $context       What was imported: `whole` and the counts per kind.
	 *
	 * @return void
	 */
	private function logImported(Configuration $configuration, array $context): void {
		$this->logger->info(
			message: '[ConfigurationService] Imported configuration ' . $configuration->getId(),
			context: (['file' => __FILE__, 'line' => __LINE__] + $context)
		);
	}//end logImported()

	/**
	 * How many registers, schemas and objects an import returned.
	 *
	 * @param array $result The import results.
	 *
	 * @return array{registers: int, schemas: int, objects: int} The counts.
	 */
	private function importCounts(array $result): array {
		return [
			'registers' => count($result['registers'] ?? []),
			'schemas' => count($result['schemas'] ?? []),
			'objects' => count($result['objects'] ?? []),
		];
	}//end importCounts()

	/**
	 * Add the ids of imported entities to a tracked id list, without duplicates.
	 *
	 * @param array|null $existing Ids already tracked.
	 * @param array $entities Entities the import returned.
	 *
	 * @return array<int, int>
	 */
	private function mergeIds(array|null $existing, array $entities): array {
		$ids = array_values($existing ?? []);
		foreach ($entities as $entity) {
			if (($entity instanceof Entity) === false) {
				continue;
			}

			$id = $entity->getId();
			if ($id !== null && in_array($id, $ids, true) === false) {
				$ids[] = $id;
			}
		}

		return $ids;
	}//end mergeIds()
}//end class
