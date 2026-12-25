<?php

/**
 * OpenRegister Settings Service
 *
 * This file contains the service class for handling settings in the OpenRegister application.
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
 * @link https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Service;

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\DeckPlacement;
use OCA\OpenRegister\Kernel\Contracts\MassValidationRequest;
use OCA\OpenRegister\Service\ConfigurationDeployment\SettingsDomainMap;
use OCA\OpenRegister\Service\Settings\SettingsOperationHandlers;
use OCA\OpenRegister\Service\Settings\SettingsStoreHandlers;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Service for handling settings-related operations.
 *
 * This service is responsible ONLY for storing and retrieving application settings.
 * It does NOT contain business logic for testing or using the configured services.
 *
 * RESPONSIBILITIES:
 * - Store and retrieve settings from Nextcloud's IAppConfig
 * - Provide default values for unconfigured settings
 * - Manage settings for: RBAC, Multitenancy, Retention, LLM, Files, Objects
 * - Get available options (groups, users, tenants) for settings UI
 * - Rebase operations (apply default owners/tenants to existing objects)
 * - Cache management statistics and operations
 *
 * WHAT THIS SERVICE DOES NOT DO:
 * - Test LLM connections (use VectorEmbeddingService or ChatService)
 * - Generate embeddings (use VectorEmbeddingService)
 * - Execute chat operations (use ChatService)
 * - Perform searches (use appropriate search services)
 *
 * SETTINGS CATEGORIES:
 * - Version: Application name and version information
 * - RBAC: Role-based access control configuration
 * - Multitenancy: Tenant isolation and default tenant settings
 * - Retention: Data retention policies for objects, logs, and trails
 * - LLM: Language model provider configuration (OpenAI, Fireworks, Ollama)
 * - Files: File processing and vectorization settings
 * - Objects: Object vectorization and metadata settings
 * - Organisation: Default organisation and auto-creation settings
 *
 * ARCHITECTURE PATTERN:
 * - Controllers validate input and delegate to this service for storage
 * - Business logic services (ChatService, VectorEmbeddingService) read from this service
 * - Testing logic is delegated to the appropriate business logic service
 * - This service only handles persistence, not business logic
 *
 * INTEGRATION POINTS:
 * - IAppConfig: Nextcloud's app configuration storage
 * - IConfig: Nextcloud's system configuration
 * - ChatService: Reads LLM settings for chat operations
 * - VectorEmbeddingService: Reads LLM settings for embeddings
 * - Controllers: Delegate settings CRUD operations to this service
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
 * @link https://www.OpenRegister.nl
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Settings facade requires comprehensive configuration methods
 * @SuppressWarnings(PHPMD.TooManyMethods)           Many methods required for all setting categories
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)     Public API facade requires many public entry points
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Complex settings coordination across multiple handlers
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Requires coordination with many specialized settings handlers
 * @SuppressWarnings(PHPMD.ExcessivePublicCount)     Public API facade requires many public entry points
 * @SuppressWarnings(PHPMD.TooManyFields)            Settings service coordinates many specialized handlers
 * @SuppressWarnings(PHPMD.LongVariable)             Descriptive variable names improve code readability
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 */
class SettingsService implements SettingsServiceInterface, AppSettingsInterface {

	/**
	 * Configuration service
	 *
	 * @var IConfig
	 */
	private IConfig $config;

	/**
	 * Database connection (lazy-loaded when needed)
	 *
	 * @var IDBConnection|null
	 */
	private ?IDBConnection $db = null;

	/**
	 * The per-domain settings stores: LLM, file, object retention and configuration.
	 *
	 * @var SettingsStoreHandlers
	 */
	private readonly SettingsStoreHandlers $stores;

	/**
	 * The validation, search backend and cache handlers, and the draft gate every
	 * update method asks before it writes (no gate writes through).
	 *
	 * @var SettingsOperationHandlers
	 */
	private readonly SettingsOperationHandlers $operations;

	/**
	 * Logger
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * REMOVED: Object mapper (unused, caused circular dependency)
	 *
	 * @var MagicMapperInterface|null
	 */
	// Private ?MagicMapper $objectMapper;.

	/**
	 * This property holds the name of the application, which is used for identification and configuration purposes.
	 *
	 * @var string $appName The name of the app.
	 */
	private string $appName = AppIdentity::APP_ID;

	/**
	 * Byte multiplier per memory limit suffix (g, m, k); a limit without one is in bytes.
	 *
	 * @var array<string, int>
	 */
	private const MEMORY_SUFFIX_MULTIPLIERS = [
		'g' => 1024 * 1024 * 1024,
		'm' => 1024 * 1024,
		'k' => 1024,
	];

	/**
	 * Select list counting a magic table's objects and summing their sizes.
	 *
	 * The _size column is VARCHAR, so it is cast to BIGINT for aggregation (PostgreSQL compatible).
	 *
	 * @var string
	 */
	private const MAGIC_TABLE_TOTALS_SELECT = "SELECT COUNT(*) as cnt, COALESCE(SUM( CASE WHEN _size IS NOT NULL AND _size != '' "
		. "THEN CAST(_size AS BIGINT) ELSE 0 END ), 0) as total_size";

	/**
	 * Tables counted in the database statistics, by result column.
	 *
	 * @var array<string, string>
	 */
	private const DATABASE_STATS_COUNTED_TABLES = [
		'total_audit_trails' => 'openregister_audit_trails',
		'total_search_trails' => 'openregister_search_trails',
		'total_configurations' => 'openregister_configurations',
		'total_organisations' => 'openregister_organisations',
		'total_registers' => 'openregister_registers',
		'total_schemas' => 'openregister_schemas',
	];

	/**
	 * Warning keys in the database statistics and the result column each reads.
	 *
	 * @var array<string, string>
	 */
	private const DATABASE_STATS_WARNINGS = [
		'auditTrailsWithoutExpiry' => 'audit_trails_without_expiry',
		'searchTrailsWithoutExpiry' => 'search_trails_without_expiry',
		'expiredAuditTrails' => 'expired_audit_trails',
		'expiredSearchTrails' => 'expired_search_trails',
	];

	/**
	 * Total keys in the database statistics (after the object totals) and the result column each reads.
	 *
	 * @var array<string, string>
	 */
	private const DATABASE_STATS_TOTALS = [
		'totalAuditTrails' => 'total_audit_trails',
		'totalSearchTrails' => 'total_search_trails',
		'totalConfigurations' => 'total_configurations',
		'totalOrganisations' => 'total_organisations',
		'totalRegisters' => 'total_registers',
		'totalSchemas' => 'total_schemas',
		'totalSources' => 'total_sources',
		'totalWebhookLogs' => 'total_webhook_logs',
	];

	/**
	 * Warning keys reported as 0 when the database statistics cannot be loaded.
	 *
	 * @var list<string>
	 */
	private const EMPTY_STATS_WARNINGS = [
		'objectsWithoutOwner',
		'objectsWithoutOrganisation',
		'auditTrailsWithoutExpiry',
		'searchTrailsWithoutExpiry',
		'expiredAuditTrails',
		'expiredSearchTrails',
		'expiredObjects',
	];

	/**
	 * Total keys reported as 0 when the database statistics cannot be loaded.
	 *
	 * @var list<string>
	 */
	private const EMPTY_STATS_TOTALS = [
		'totalObjects',
		'totalBlobObjects',
		'totalMagicObjects',
		'totalSize',
		'totalBlobSize',
		'totalMagicSize',
		'totalAuditTrails',
		'totalSearchTrails',
		'totalConfigurations',
		'totalOrganisations',
		'totalRegisters',
		'totalSchemas',
		'totalSources',
		'totalWebhookLogs',
		'deletedObjects',
	];

	/**
	 * Container for lazy loading services to break circular dependencies
	 *
	 * @var ContainerInterface|null
	 */
	private ?ContainerInterface $container = null;

	/**
	 * Constructor for SettingsService
	 *
	 * @param IConfig                        $config     Configuration service
	 * @param LoggerInterface                $logger     Logger
	 * @param IDBConnection                  $db         Database connection
	 * @param ContainerInterface|null        $container  Container for lazy loading (optional)
	 * @param SettingsStoreHandlers|null     $stores     The per-domain settings stores (LLM, file, retention, configuration)
	 * @param SettingsOperationHandlers|null $operations The validation, search backend and cache handlers and the draft gate
	 *
	 * @return void
	 */
	public function __construct(
		IConfig $config,
		LoggerInterface $logger,
		IDBConnection $db,
		?ContainerInterface $container=null,
		?SettingsStoreHandlers $stores=null,
		?SettingsOperationHandlers $operations=null,
	) {
		$this->config = $config;
		$this->logger = $logger;
		// REMOVED: objectEntityMapper assignment (unused, caused circular dependency).
		$this->db        = $db;
		$this->container = $container;

		$this->stores     = ($stores ?? new SettingsStoreHandlers());
		$this->operations = ($operations ?? new SettingsOperationHandlers());
	}//end __construct()

	/**
	 * Ask the draft gate whether this write is staged instead of applied.
	 *
	 * Null means write through: what an instance with drafting off gets, and what
	 * an instance with no gate wired gets as well.
	 *
	 * @param string $domain The settings domain being written.
	 * @param array  $data   The data handed to the facade.
	 *
	 * @return array|null The pending write, or null to write through.
	 *
	 * @spec openspec/specs/settings-management/spec.md
	 */
	private function drafted(string $domain, array $data): ?array {
		return $this->operations->draftGate?->draftIfEnabled(domain: $domain, payload: $data);
	}//end drafted()

	// ============================================
	// DELEGATION METHODS TO HANDLERS
	// ============================================
	// SearchBackendHandler methods (1)

	/**
	 * Get search backend configuration
	 *
	 * @return array Search backend configuration
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-2
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	#[\Override]
	public function getSearchBackendConfig(): array {
		return $this->operations->searchBackend->getSearchBackendConfig();
	}//end getSearchBackendConfig()

	// LlmSettingsHandler methods (2).

	/**
	 * Get LLM settings only
	 *
	 * @return array LLM settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	#[\Override]
	public function getLLMSettingsOnly(): array {
		return $this->stores->llm->getLLMSettingsOnly();
	}//end getLLMSettingsOnly()

	/**
	 * Update LLM settings only
	 *
	 * @param array $data LLM settings data
	 *
	 * @return array Updated LLM settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 * @spec openspec/specs/settings-management/spec.md
	 */
	#[\Override]
	public function updateLLMSettingsOnly(array $data): array {
		$pending = $this->drafted(domain: SettingsDomainMap::DOMAIN_LLM, data: $data);
		if ($pending !== null) {
			return $pending;
		}

		return $this->stores->llm->updateLLMSettingsOnly($data);
	}//end updateLLMSettingsOnly()

	// FileSettingsHandler methods (3).

	/**
	 * Get file settings only
	 *
	 * @return array File settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	#[\Override]
	public function getFileSettingsOnly(): array {
		return $this->stores->file->getFileSettingsOnly();
	}//end getFileSettingsOnly()

	/**
	 * Update file settings only
	 *
	 * @param array $data File settings data
	 *
	 * @return array Updated file settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 * @spec openspec/specs/settings-management/spec.md
	 */
	#[\Override]
	public function updateFileSettingsOnly(array $data): array {
		$pending = $this->drafted(domain: SettingsDomainMap::DOMAIN_FILE, data: $data);
		if ($pending !== null) {
			return $pending;
		}

		return $this->stores->file->updateFileSettingsOnly($data);
	}//end updateFileSettingsOnly()

	/**
	 * The stored OpenAnonymiser password, for the outgoing request only.
	 *
	 * @return string The password, or an empty string when none is set.
	 *
	 * @spec exclude credential plumbing for the external OpenAnonymiser transport
	 */
	#[\Override]
	public function getOpenAnonymiserPassword(): string {
		return $this->stores->file->getOpenAnonymiserPassword();
	}//end getOpenAnonymiserPassword()

	// ObjectRetentionHandler methods (4).

	/**
	 * Get object settings only
	 *
	 * @return array Object settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	#[\Override]
	public function getObjectSettingsOnly(): array {
		return $this->stores->retention->getObjectSettingsOnly();
	}//end getObjectSettingsOnly()

	/**
	 * Update object settings only
	 *
	 * @param array $data Object settings data
	 *
	 * @return array Updated object settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 * @spec openspec/specs/settings-management/spec.md
	 */
	#[\Override]
	public function updateObjectSettingsOnly(array $data): array {
		$pending = $this->drafted(domain: SettingsDomainMap::DOMAIN_OBJECT, data: $data);
		if ($pending !== null) {
			return $pending;
		}

		return $this->stores->retention->updateObjectSettingsOnly($data);
	}//end updateObjectSettingsOnly()

	/**
	 * Get retention settings only
	 *
	 * @return array Retention settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	#[\Override]
	public function getRetentionSettingsOnly(): array {
		return $this->stores->retention->getRetentionSettingsOnly();
	}//end getRetentionSettingsOnly()

	/**
	 * Update retention settings only
	 *
	 * @param array $data Retention settings data
	 *
	 * @return array Updated retention settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 * @spec openspec/specs/settings-management/spec.md
	 */
	#[\Override]
	public function updateRetentionSettingsOnly(array $data): array {
		$pending = $this->drafted(domain: SettingsDomainMap::DOMAIN_RETENTION, data: $data);
		if ($pending !== null) {
			return $pending;
		}

		return $this->stores->retention->updateRetentionSettingsOnly($data);
	}//end updateRetentionSettingsOnly()

	/**
	 * Get archival settings only
	 *
	 * @return array Archival settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	#[\Override]
	public function getArchivalSettingsOnly(): array {
		return $this->stores->retention->getArchivalSettingsOnly();
	}//end getArchivalSettingsOnly()

	/**
	 * Update archival settings only
	 *
	 * @param array $data Archival settings data
	 *
	 * @return array Updated archival settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 * @spec openspec/specs/settings-management/spec.md
	 */
	#[\Override]
	public function updateArchivalSettingsOnly(array $data): array {
		$pending = $this->drafted(domain: SettingsDomainMap::DOMAIN_ARCHIVAL, data: $data);
		if ($pending !== null) {
			return $pending;
		}

		return $this->stores->retention->updateArchivalSettingsOnly($data);
	}//end updateArchivalSettingsOnly()

	// CacheSettingsHandler methods (3 main ones).

	/**
	 * Get cache statistics
	 *
	 * @return array Cache statistics
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-3
	 */
	#[\Override]
	public function getCacheStats(): array {
		return $this->operations->cache->getCacheStats();
	}//end getCacheStats()

	/**
	 * Clear cache
	 *
	 * @param string|null $cacheType Type of cache to clear
	 *
	 * @return array Clear cache result
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-3
	 */
	#[\Override]
	public function clearCache(?string $cacheType = null): array {
		return $this->operations->cache->clearCache($cacheType ?? 'all');
	}//end clearCache()

	/**
	 * Warmup names cache
	 *
	 * @return array Warmup result
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-3
	 */
	#[\Override]
	public function warmupNamesCache(): array {
		return $this->operations->cache->warmupNamesCache();
	}//end warmupNamesCache()

	// ConfigurationSettingsHandler methods (15 main ones).

	/**
	 * Get settings
	 *
	 * @return array Settings configuration
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	#[\Override]
	public function getSettings(): array {
		return $this->stores->configuration->getSettings();
	}//end getSettings()

	/**
	 * Update settings
	 *
	 * @param array $data Settings data
	 *
	 * @return array Updated settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 * @spec openspec/specs/settings-management/spec.md
	 */
	#[\Override]
	public function updateSettings(array $data): array {
		$pending = $this->drafted(domain: SettingsDomainMap::DOMAIN_SETTINGS, data: $data);
		if ($pending !== null) {
			return $pending;
		}

		return $this->stores->configuration->updateSettings($data);
	}//end updateSettings()

	/**
	 * Check if multi-tenancy is enabled
	 *
	 * @return bool True if enabled
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-2
	 */
	#[\Override]
	public function isMultiTenancyEnabled(): bool {
		return $this->stores->configuration->isMultiTenancyEnabled();
	}//end isMultiTenancyEnabled()

	/**
	 * Get RBAC settings only
	 *
	 * @return array RBAC settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	#[\Override]
	public function getRbacSettingsOnly(): array {
		return $this->stores->configuration->getRbacSettingsOnly();
	}//end getRbacSettingsOnly()

	/**
	 * Update RBAC settings only
	 *
	 * @param array $data RBAC settings data
	 *
	 * @return array Updated RBAC settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 * @spec openspec/specs/settings-management/spec.md
	 */
	#[\Override]
	public function updateRbacSettingsOnly(array $data): array {
		$pending = $this->drafted(domain: SettingsDomainMap::DOMAIN_RBAC, data: $data);
		if ($pending !== null) {
			return $pending;
		}

		return $this->stores->configuration->updateRbacSettingsOnly($data);
	}//end updateRbacSettingsOnly()

	/**
	 * Get organisation settings only
	 *
	 * @return (mixed|null|true)[][] Organisation settings
	 *
	 * @psalm-return array{organisation: array{default_organisation: mixed|null,
	 *               auto_create_default_organisation: mixed|true}}
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	#[\Override]
	public function getOrganisationSettingsOnly(): array {
		return $this->stores->configuration->getOrganisationSettingsOnly();
	}//end getOrganisationSettingsOnly()

	/**
	 * Update organisation settings only
	 *
	 * @param array $data Organisation settings data
	 *
	 * @return array<string, mixed> Updated organisation settings, or the pending
	 *                              write when drafting is on.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 * @spec openspec/specs/settings-management/spec.md
	 */
	#[\Override]
	public function updateOrganisationSettingsOnly(array $data): array {
		$pending = $this->drafted(domain: SettingsDomainMap::DOMAIN_ORGANISATION, data: $data);
		if ($pending !== null) {
			return $pending;
		}

		return $this->stores->configuration->updateOrganisationSettingsOnly($data);
	}//end updateOrganisationSettingsOnly()

	/**
	 * Get default organisation UUID
	 *
	 * @return string|null Organisation UUID
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-2
	 */
	#[\Override]
	public function getDefaultOrganisationUuid(): ?string {
		return $this->stores->configuration->getDefaultOrganisationUuid();
	}//end getDefaultOrganisationUuid()

	/**
	 * Set default organisation UUID
	 *
	 * @param string|null $uuid Organisation UUID
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-2
	 */
	#[\Override]
	public function setDefaultOrganisationUuid(?string $uuid): void {
		$this->stores->configuration->setDefaultOrganisationUuid($uuid);
	}//end setDefaultOrganisationUuid()

	/**
	 * Get tenant ID
	 *
	 * @return string|null Tenant ID
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-2
	 */
	#[\Override]
	public function getTenantId(): ?string {
		return $this->stores->configuration->getTenantId();
	}//end getTenantId()

	/**
	 * Get organisation ID
	 *
	 * @return string|null Organisation ID
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-2
	 */
	#[\Override]
	public function getOrganisationId(): ?string {
		return $this->stores->configuration->getOrganisationId();
	}//end getOrganisationId()

	/**
	 * Get multitenancy settings only
	 *
	 * @return array[] Multitenancy settings
	 *
	 * @psalm-return array{multitenancy: array{enabled: false|mixed,
	 *     defaultUserTenant: ''|mixed, defaultObjectTenant: ''|mixed,
	 *     adminOverride: mixed|true}, availableTenants: array}
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 */
	#[\Override]
	public function getMultitenancySettingsOnly(): array {
		return $this->stores->configuration->getMultitenancySettingsOnly();
	}//end getMultitenancySettingsOnly()

	/**
	 * Update multitenancy settings only
	 *
	 * @param array $data Multitenancy settings data
	 *
	 * @return array Updated multitenancy settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-1
	 * @spec openspec/specs/settings-management/spec.md
	 */
	#[\Override]
	public function updateMultitenancySettingsOnly(array $data): array {
		$pending = $this->drafted(domain: SettingsDomainMap::DOMAIN_MULTITENANCY, data: $data);
		if ($pending !== null) {
			return $pending;
		}

		return $this->stores->configuration->updateMultitenancySettingsOnly($data);
	}//end updateMultitenancySettingsOnly()

	/**
	 * Get version info only
	 *
	 * @return array Version information
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-5
	 */
	#[\Override]
	public function getVersionInfoOnly(): array {
		return $this->stores->configuration->getVersionInfoOnly();
	}//end getVersionInfoOnly()

	/**
	 * Get cached database information
	 *
	 * Returns the cached database info including type, version, and extensions.
	 * Returns null if no cached data is available.
	 *
	 * @return array|null Database information or null if not cached
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-5
	 */
	#[\Override]
	public function getDatabaseInfo(): ?array {
		$cachedInfo = $this->config->getAppValue('openregister', 'databaseInfo', '');
		if (empty($cachedInfo) === true) {
			return null;
		}

		$data = json_decode($cachedInfo, true);
		if ($data === null || isset($data['database']) === false) {
			return null;
		}

		return $data['database'];
	}//end getDatabaseInfo()

	/**
	 * Check if a specific PostgreSQL extension is installed
	 *
	 * @param string $extensionName The name of the extension to check (e.g., 'vector', 'pg_trgm')
	 *
	 * @return bool True if the extension is installed, false otherwise
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-5
	 */
	#[\Override]
	public function hasPostgresExtension(string $extensionName): bool {
		$dbInfo = $this->getDatabaseInfo();
		if ($dbInfo === null || ($dbInfo['type'] ?? '') !== 'PostgreSQL') {
			return false;
		}

		$extensions = $dbInfo['extensions'] ?? [];
		foreach ($extensions as $ext) {
			if (($ext['name'] ?? '') === $extensionName) {
				return true;
			}
		}

		return false;
	}//end hasPostgresExtension()

	/**
	 * Get list of installed PostgreSQL extensions
	 *
	 * @return array List of extension names, empty array if not PostgreSQL or no extensions
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-5
	 */
	#[\Override]
	public function getPostgresExtensions(): array {
		$dbInfo = $this->getDatabaseInfo();
		if ($dbInfo === null || ($dbInfo['type'] ?? '') !== 'PostgreSQL') {
			return [];
		}

		return $dbInfo['extensions'] ?? [];
	}//end getPostgresExtensions()

	/**
	 * Validate all objects in the system
	 *
	 * Triggers validation logic for all objects without re-saving them.
	 * This is a lighter-weight operation compared to massValidate.
	 *
	 * @return array Validation results
	 *
	 * @throws Exception If validation operation fails.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
	 */
	#[\Override]
	public function validateAllObjects(): array {
		return $this->operations->validation->validateAllObjects();
	}//end validateAllObjects()

	/**
	 * Mass validate objects by re-saving them to trigger business logic
	 *
	 * Re-saves all objects in the system to ensure all business logic
	 * is triggered and objects are properly processed according to current rules.
	 *
	 * @param MassValidationRequest $request How many objects, the batch size, the mode and whether errors are collected.
	 *
	 * @return array Mass validation results
	 *
	 * @throws Exception If mass validation operation fails.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
	 */
	#[\Override]
	public function massValidate(MassValidationRequest $request): array {
		$this->assertValidMassValidation(request: $request);

		$run = new MassValidationRun(
			objectMapper: $this->container->get(MagicMapperInterface::class),
			settings: $this,
			logger: $this->logger,
			container: $this->container
		);
		return $run->run(config: $this->massValidationConfig(request: $request));
	}//end massValidate()

	/**
	 * The run configuration of a mass validation request.
	 *
	 * @param MassValidationRequest $request The validated request.
	 *
	 * @return array{mode: string, max_objects: int, batch_size: int, collect_errors: bool}
	 */
	private function massValidationConfig(MassValidationRequest $request): array {
		return [
			'mode' => $request->mode,
			'max_objects' => $request->maxObjects,
			'batch_size' => $request->batchSize,
			'collect_errors' => $request->collectErrors,
		];
	}//end massValidationConfig()

	/**
	 * Reject a mass validation request whose mode or batch size is out of range.
	 *
	 * @param MassValidationRequest $request The request to check.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the mode is not serial or parallel, or the batch size is not 1 to 5000.
	 */
	private function assertValidMassValidation(MassValidationRequest $request): void {
		if (in_array($request->mode, ['serial', 'parallel'], true) === false) {
			throw new InvalidArgumentException('Invalid mode parameter. Must be "serial" or "parallel"');
		}

		if ($request->batchSize < 1 || $request->batchSize > 5000) {
			throw new InvalidArgumentException('Invalid batch size. Must be between 1 and 5000');
		}
	}//end assertValidMassValidation()

	/**
	 * Format bytes into human readable format
	 *
	 * @param int $bytes Number of bytes.
	 * @param int $precision Decimal precision.
	 *
	 * @return string Formatted string.
	 *
	 * @spec exclude Pure byte-to-human-readable formatting helper; no orchestration or persisted state.
	 */
	#[\Override]
	public function formatBytes(int $bytes, int $precision = 2): string {
		$units = ['B', 'KB', 'MB', 'GB', 'TB'];
		$unitCount = count($units);

		$unitIndex = 0;
		$size      = (float) $bytes;
		for (; $size > 1024.0 && $unitIndex < $unitCount - 1; $unitIndex++) {
			$size /= 1024.0;
		}

		// Ensure $unitIndex is within bounds (0-4) for the $units array.
		$unitIndex = min($unitIndex, $unitCount - 1);

		return (string) round($size, $precision) . ' ' . $units[$unitIndex];
	}//end formatBytes()

	/**
	 * Convert memory limit string to bytes.
	 *
	 * @param string $memoryLimit Memory limit string (e.g., '128M', '1G').
	 *
	 * @return int Memory limit in bytes.
	 *
	 * @spec exclude Pure memory-limit-string-to-bytes parsing helper; no orchestration or persisted state.
	 */
	#[\Override]
	public function convertToBytes(string $memoryLimit): int {
		$memoryLimit = trim($memoryLimit);
		$last = strtolower($memoryLimit[strlen($memoryLimit) - 1]);

		return (int)$memoryLimit * (self::MEMORY_SUFFIX_MULTIPLIERS[$last] ?? 1);
	}//end convertToBytes()

	/**
	 * Mask sensitive token for display.
	 *
	 * Shows first 4 and last 4 characters, masks the middle.
	 *
	 * @param string $token The token to mask.
	 *
	 * @return string The masked token.
	 *
	 * @spec exclude Pure display helper masking the middle of a token; no orchestration or persisted state.
	 */
	#[\Override]
	public function maskToken(string $token): string {
		if (strlen($token) <= 8) {
			return str_repeat('*', strlen($token));
		}

		$start = substr($token, 0, 4);
		$end = substr($token, -4);
		$middle = str_repeat('*', min(20, strlen($token) - 8));

		return $start . $middle . $end;
	}//end maskToken()

	/**
	 * Get comprehensive statistics.
	 *
	 * Returns combined statistics from various components.
	 *
	 * @return array Comprehensive statistics
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Statistics aggregation requires comprehensive data collection
	 */

	/**
	 * Get statistics for the settings dashboard.
	 *
	 * This method provides counts and warnings for objects, logs, and other entities
	 * in the OpenRegister system. It uses optimized SQL queries to fetch all counts
	 * in a single database roundtrip for better performance.
	 *
	 * @return array<string, mixed> Statistics array with warnings and totals, or `error` and `message` when the counts failed
	 *
	 * @psalm-return array{
	 *     timestamp: int,
	 *     date: string,
	 *     warnings: array{
	 *         objectsWithoutOwner: int,
	 *         objectsWithoutOrganisation: int,
	 *         auditTrailsWithoutExpiry: int,
	 *         searchTrailsWithoutExpiry: int,
	 *         expiredAuditTrails: int,
	 *         expiredSearchTrails: int,
	 *         expiredObjects: int
	 *     },
	 *     totals: array{
	 *         totalObjects: int,
	 *         totalAuditTrails: int,
	 *         totalSearchTrails: int,
	 *         totalConfigurations: int,
	 *         totalOrganisations: int,
	 *         totalRegisters: int,
	 *         totalSchemas: int,
	 *         totalSources: int,
	 *         totalWebhookLogs: int,
	 *         deletedObjects: int
	 *     },
	 *     cache?: array<string, mixed>,
	 *     system: array{
	 *         php_version: string,
	 *         memory_limit: string,
	 *         max_execution_time: string
	 *     }
	 * }|array{error: string, message: string}
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-5
	 */
	#[\Override]
	public function getStats(): array {
		try {
			return $this->collectStats();
		} catch (\Exception $e) {
			$this->logger->error(
				message: '[SettingsService] Failed to retrieve stats',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return ['error' => 'Failed to retrieve stats', 'message' => $e->getMessage()];
		}//end try
	}//end getStats()

	/**
	 * The statistics getStats() reports: time, database warnings and totals, cache and system.
	 *
	 * @return array<string, mixed>
	 */
	private function collectStats(): array {
		$stats = [
			'timestamp' => time(),
			'date' => date('Y-m-d H:i:s'),
		];

		$dbStats = $this->databaseStatsOrEmpty();
		return $stats + [
			'warnings' => $dbStats['warnings'],
			'totals' => $dbStats['totals'],
			'cache' => $this->cacheStatsOrError(),
			'system' => $this->systemStats(),
		];
	}//end collectStats()

	/**
	 * The PHP version and the memory and execution time limits of this process.
	 *
	 * @return array{php_version: string, memory_limit: string|false, max_execution_time: string|false}
	 */
	private function systemStats(): array {
		return [
			'php_version' => PHP_VERSION,
			'memory_limit' => ini_get('memory_limit'),
			'max_execution_time' => ini_get('max_execution_time'),
		];
	}//end systemStats()

	/**
	 * The database statistics, or all-zero warnings and totals when the database query fails.
	 *
	 * @return array{warnings: array<string, int>, totals: array<string, int>}
	 */
	private function databaseStatsOrEmpty(): array {
		try {
			return $this->getDatabaseStats();
		} catch (\Exception $e) {
			$this->logger->error(
				message: '[SettingsService] Failed to load database statistics',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return [
				'warnings' => array_fill_keys(self::EMPTY_STATS_WARNINGS, 0),
				'totals' => array_fill_keys(self::EMPTY_STATS_TOTALS, 0),
			];
		}
	}//end databaseStatsOrEmpty()

	/**
	 * The cache statistics, or the error message when they cannot be read.
	 *
	 * @return array<string, mixed>
	 */
	private function cacheStatsOrError(): array {
		try {
			return $this->getCacheStats();
		} catch (\Exception $e) {
			return ['error' => $e->getMessage()];
		}
	}//end cacheStatsOrError()

	/**
	 * Get database statistics using optimized SQL queries.
	 *
	 * This method executes a single optimized query to fetch all counts and warnings
	 * from the database in one roundtrip for better performance.
	 *
	 * @return array<string, array<string, int>> Database statistics with warnings and totals
	 */
	private function getDatabaseStats(): array {
		$qb = $this->db->getQueryBuilder();

		$this->logger->info(
			message: '[SettingsService] getDatabaseStats() called',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		$magicTotals = $this->sumMagicTables();
		$row = $this->db->executeQuery($this->databaseCountsQuery(qb: $qb))->fetch();
		if ($row === false) {
			throw new RuntimeException('Failed to fetch database statistics');
		}

		return $this->statsFromRow(magicTotals: $magicTotals, row: $row);
	}//end getDatabaseStats()

	/**
	 * The warnings and totals of the database statistics, from the object totals and the counts row.
	 *
	 * @param array{count: int, size: int} $magicTotals Object count and total size over the magic tables.
	 * @param array<string, mixed>|null    $row         The fetched counts row.
	 *
	 * @return array{warnings: array<string, int>, totals: array<string, int>}
	 */
	private function statsFromRow(array $magicTotals, ?array $row): array {
		return [
			'warnings' => $this->countsFromRow(row: $row, columns: self::DATABASE_STATS_WARNINGS),
			'totals' => ['totalObjects' => $magicTotals['count'], 'totalSize' => $magicTotals['size']]
				+ $this->countsFromRow(row: $row, columns: self::DATABASE_STATS_TOTALS),
		];
	}//end statsFromRow()

	/**
	 * Read integer counts from a statistics row, 0 for a missing column.
	 *
	 * @param array<string, mixed>|null $row     The fetched row.
	 * @param array<string, string>     $columns Result key => row column.
	 *
	 * @return array<string, int> The counts by result key.
	 */
	private function countsFromRow(?array $row, array $columns): array {
		$counts = [];
		foreach ($columns as $key => $column) {
			$counts[$key] = (int)($row[$column] ?? 0);
		}

		return $counts;
	}//end countsFromRow()

	/**
	 * Count the live objects and sum their sizes over all magic tables (openregister_table_*).
	 *
	 * A table that cannot be queried is skipped; when the tables cannot be listed the totals stay 0.
	 *
	 * @return array{count: int, size: int} Object count and total size.
	 */
	private function sumMagicTables(): array {
		$totals = ['count' => 0, 'size' => 0];
		try {
			foreach ($this->listMagicTables() as $fullTableName) {
				$totals = $this->addTotals(totals: $totals, add: $this->sumMagicTable(fullTableName: $fullTableName));
			}
		} catch (\Exception $e) {
			$this->logger->warning(
				message: '[SettingsService] Failed to count magic mapper objects',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
		}

		return $totals;
	}//end sumMagicTables()

	/**
	 * Add one table's object count and size to the running totals.
	 *
	 * @param array{count: int, size: int} $totals The running totals.
	 * @param array{count: int, size: int} $add    The totals of one table.
	 *
	 * @return array{count: int, size: int} The new totals.
	 */
	private function addTotals(array $totals, array $add): array {
		return ['count' => $totals['count'] + $add['count'], 'size' => $totals['size'] + $add['size']];
	}//end addTotals()

	/**
	 * The names of all magic tables, read from the platform's catalogue.
	 *
	 * @return array<string> Full table names.
	 */
	private function listMagicTables(): array {
		$platform = $this->db->getDatabasePlatform();
		$tablesQuery = "SELECT table_name as tablename FROM information_schema.tables
                   WHERE table_schema = DATABASE()
                   AND table_name LIKE '*PREFIX*openregister_table_%'";
		if (stripos($platform::class, 'PostgreSQL') !== false) {
			$tablesQuery = "SELECT tablename FROM pg_tables
                   WHERE schemaname = 'public'
                   AND tablename LIKE '*PREFIX*openregister_table_%'";
		}

		return $this->db->executeQuery($tablesQuery)->fetchAll(\PDO::FETCH_COLUMN);
	}//end listMagicTables()

	/**
	 * Count the live objects in one magic table and sum their sizes; 0 when the table fails.
	 *
	 * @param string $fullTableName The table name, prefix included.
	 *
	 * @return array{count: int, size: int} Object count and total size.
	 */
	private function sumMagicTable(string $fullTableName): array {
		try {
			$result = $this->db->executeQuery(self::MAGIC_TABLE_TOTALS_SELECT . " FROM {$fullTableName} WHERE _deleted IS NULL")->fetch();

			return ['count' => (int)$result['cnt'], 'size' => (int)$result['total_size']];
		} catch (\Exception $e) {
			$this->logger->debug(
				message: '[SettingsService] Failed to query magic mapper table',
				context: ['file' => __FILE__, 'line' => __LINE__, 'table' => $fullTableName, 'error' => $e->getMessage()]
			);
			return ['count' => 0, 'size' => 0];
		}
	}//end sumMagicTable()

	/**
	 * One query with a subquery per count and warning in the database statistics.
	 *
	 * The sources count is 0 when the openconnector_sources table does not exist.
	 *
	 * @param IQueryBuilder $qb Query builder used for table names.
	 *
	 * @return string The SQL.
	 */
	private function databaseCountsQuery(IQueryBuilder $qb): string {
		$auditTable = $qb->getTableName('openregister_audit_trails');
		$searchTable = $qb->getTableName('openregister_search_trails');

		$counts = [];
		foreach (self::DATABASE_STATS_COUNTED_TABLES as $alias => $table) {
			$counts[$alias] = "(SELECT COUNT(*) FROM {$qb->getTableName($table)})";
		}

		$counts['total_sources'] = '0';
		if ($this->sourcesTableExists(qb: $qb) === true) {
			$counts['total_sources'] = "(SELECT COUNT(*) FROM {$qb->getTableName('openconnector_sources')})";
		}

		$counts['total_webhook_logs'] = "(SELECT COUNT(*) FROM {$qb->getTableName('openregister_webhook_logs')})";
		$counts += $this->trailExpiryCounts(auditTable: $auditTable, searchTable: $searchTable);

		return $this->selectOf(counts: $counts);
	}//end databaseCountsQuery()

	/**
	 * A SELECT of one subquery per column alias.
	 *
	 * @param array<string, string> $counts Column alias => subquery.
	 *
	 * @return string The SQL.
	 */
	private function selectOf(array $counts): string {
		$columns = [];
		foreach ($counts as $alias => $subquery) {
			$columns[] = "{$subquery} as {$alias}";
		}

		return "SELECT\n            " . implode(",\n            ", $columns);
	}//end selectOf()

	/**
	 * The subqueries counting audit and search trails without an expiry date and with one in the past.
	 *
	 * @param string|null $auditTable  The audit trail table, prefix included.
	 * @param string|null $searchTable The search trail table, prefix included.
	 *
	 * @return array<string, string> Column alias => subquery.
	 */
	private function trailExpiryCounts(?string $auditTable, ?string $searchTable): array {
		return [
			'audit_trails_without_expiry' => "(SELECT COUNT(*) FROM {$auditTable} WHERE expires IS NULL)",
			'search_trails_without_expiry' => "(SELECT COUNT(*) FROM {$searchTable} WHERE expires IS NULL)",
			'expired_audit_trails' => "(SELECT COUNT(*) FROM {$auditTable} WHERE expires IS NOT NULL AND expires < NOW())",
			'expired_search_trails' => "(SELECT COUNT(*) FROM {$searchTable} WHERE expires IS NOT NULL AND expires < NOW())",
		];
	}//end trailExpiryCounts()

	/**
	 * Whether the openconnector_sources table exists; it does only with OpenConnector installed.
	 *
	 * @param IQueryBuilder $qb Query builder used for the table name.
	 *
	 * @return bool True when the table answers a query.
	 */
	private function sourcesTableExists(IQueryBuilder $qb): bool {
		try {
			$this->db->executeQuery("SELECT 1 FROM {$qb->getTableName('openconnector_sources')} LIMIT 1");
			return true;
		} catch (\Exception $e) {
			$this->logger->debug(
				message: '[SettingsService] openconnector_sources table does not exist - OpenConnector app not installed',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return false;
		}
	}//end sourcesTableExists()

	/**
	 * Rebase configuration from source.
	 *
	 * Resets configuration to default or imports from source.
	 * This is typically used for configuration management.
	 *
	 * @param array $options Rebase options
	 *
	 * @return ((string|true)[][]|bool|int|string)[] Rebase result
	 *
	 * @psalm-return array{success: bool, error?: 'Rebase failed', message: string,
	 *     rebased?: array{cache?: array{success: true,
	 *     message: 'Cache cleared and ready for rebuild'}},
	 *     timestamp?: int<1, max>}
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-5
	 */
	#[\Override]
	public function rebase(array $options = []): array {
		try {
			return $this->rebaseOrThrow(options: $options);
		} catch (\Exception $e) {
			$this->logger->error(
				message: '[SettingsService] Rebase failed',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);

			return ['success' => false, 'error' => 'Rebase failed', 'message' => $e->getMessage()];
		}//end try
	}//end rebase()

	/**
	 * Rebase the requested components and report success; exceptions reach rebase().
	 *
	 * @param array $options Rebase options; 'components' defaults to ['all'].
	 *
	 * @return array{success: true, message: string, rebased: array, timestamp: int}
	 */
	private function rebaseOrThrow(array $options): array {
		$this->logger->info(
			message: '[SettingsService] Rebase requested',
			context: ['file' => __FILE__, 'line' => __LINE__, 'options' => $options]
		);

		return [
			'success' => true,
			'message' => 'Configuration rebase completed',
			'rebased' => $this->rebaseComponents(components: $options['components'] ?? ['all']),
			'timestamp' => time(),
		];
	}//end rebaseOrThrow()

	/**
	 * Rebase the requested components ('all' or 'cache') and report what was rebased.
	 *
	 * @param array<int, string> $components The components to rebase.
	 *
	 * @return array{cache?: array{success: true, message: 'Cache cleared and ready for rebuild'}}
	 */
	private function rebaseComponents(array $components): array {
		if (in_array('all', $components, true) === false && in_array('cache', $components, true) === false) {
			return [];
		}

		$this->clearCache();
		return [
			'cache' => [
				'success' => true,
				'message' => 'Cache cleared and ready for rebuild',
			],
		];
	}//end rebaseComponents()

	// ============================================
	// INTEGRATION DEFAULTS (Deck — schema-level sticky board+stack).
	// ============================================
	// Persists the {boardId, stackId} pair the first time a user creates
	// a Deck card for a given schema slug, so subsequent create-card
	// affordances on objects of that schema pre-select the same target.
	// See openspec/changes/integration-deck/design.md AD-1.

	/**
	 * Build the IAppConfig storage key for the sticky Deck default.
	 *
	 * @param string $schemaSlug Schema slug or numeric id (caller's choice — only used as opaque key suffix).
	 *
	 * @return string The config key, e.g. `integration.deck.default.case`.
	 */
	private function buildDeckDefaultKey(string $schemaSlug): string {
		return 'integration.deck.default.' . $schemaSlug;
	}//end buildDeckDefaultKey()

	/**
	 * Get the persisted Deck default board+stack for a schema (or null).
	 *
	 * @param string $schemaSlug Schema slug or numeric id used to scope the default.
	 *
	 * @return array{boardId:int,stackId:int}|null Default pair, or null when none has been recorded yet.
	 *
	 * @spec openspec/specs/integration-deck/spec.md
	 */
	#[\Override]
	public function getDeckDefault(string $schemaSlug): ?array {
		$decoded = json_decode($this->config->getAppValue($this->appName, $this->buildDeckDefaultKey(schemaSlug: $schemaSlug), ''), true);
		if (is_array($decoded) === false || isset($decoded['boardId'], $decoded['stackId']) === false) {
			return null;
		}

		return [
			'boardId' => (int)$decoded['boardId'],
			'stackId' => (int)$decoded['stackId'],
		];
	}//end getDeckDefault()

	/**
	 * Persist the Deck default board+stack for a schema. Overwrites any prior value.
	 *
	 * @param string        $schemaSlug Schema slug or numeric id used to scope the default.
	 * @param DeckPlacement $placement  The NC Deck board id and the stack id on that board.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-deck/spec.md
	 */
	#[\Override]
	public function setDeckDefault(string $schemaSlug, DeckPlacement $placement): void {
		$payload = json_encode(['boardId' => $placement->boardId, 'stackId' => $placement->stackId]);
		if ($payload === false) {
			return;
		}

		$this->config->setAppValue($this->appName, $this->buildDeckDefaultKey(schemaSlug: $schemaSlug), $payload);
	}//end setDeckDefault()

	/*
	 * `clearDeckDefault()` was removed. Its docblock claimed it was
	 * "exercised only by uninstall paths"; there is no such path — no repair
	 * step, no occ command, no route and no UI ever called it, and Nextcloud
	 * drops the whole `openregister` appconfig namespace on uninstall anyway,
	 * so the case it named was already covered by the platform.
	 *
	 * The gap it left behind is real and is NOT closed here: `deckLinks#
	 * setDefault` refuses boardId/stackId of 0, so once a sticky Deck default
	 * is set for a schema there is no API or UI to unset it. Closing that
	 * needs a new route plus an authorization decision on a schema-scoped
	 * setting, which is a different change from this one.
	 */

}//end class
