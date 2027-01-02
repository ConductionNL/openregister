<?php

/**
 * OpenRegister Organisation Service
 *
 * This file contains the service class for managing organisations and multi-tenancy.
 * Handles user-organisation relationships, session management, and organisational context.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\SystemUserId;
use DateTime;
use Exception;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Exception\OrganisationSlugConflictException;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Kernel\Contracts\DefaultOrganisationInterface;
use OCA\OpenRegister\Service\Organisation\NewOrganisation;
use OCA\OpenRegister\Service\Organisation\OrganisationPlatformServices;
use OCA\OpenRegister\Service\Organisation\OrganisationUserServices;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightsInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroup;
use OCP\IUser;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

/**
 * OrganisationService
 *
 * Manages multi-tenancy through organisations, handling user-organisation relationships,
 * session management for active organisation, and ensuring proper organisational context.
 *
 * @package OCA\OpenRegister\Service
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Organisation management requires comprehensive multi-tenancy methods
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Complex multi-tenancy and permission logic
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Requires multiple Nextcloud services for user and group management
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */
class OrganisationService implements OrganisationServiceInterface, DefaultOrganisationInterface, TenancyInterface {
	/**
	 * App name for user configuration storage
	 */
	private const APP_NAME = 'openregister';

	/**
	 * Configuration key for active organisation UUID
	 */
	private const CONFIG_ACTIVE_ORGANISATION = 'active_organisation';

	/**
	 * Session key for storing user's organisations array (cache only)
	 */
	private const SESSION_USER_ORGANISATIONS = 'openregister_user_organisations';

	/**
	 * Session key for storing active organisation (cache only)
	 */
	private const SESSION_ACTIVE_ORGANISATION = 'openregister_active_organisation';

	/**
	 * Session key for storing active organisation cache timestamp
	 */
	private const SESSION_ACTIVE_ORGANISATION_TIMESTAMP = 'openregister_active_organisation_timestamp';

	/**
	 * Cache timeout for organisations in seconds (15 minutes)
	 */
	private const CACHE_TIMEOUT = 900;

	/**
	 * Seconds the in-process memo of a user's active organisation is kept.
	 */
	private const MEMO_SECONDS = 30;

	/**
	 * The group that holds every RBAC permission of a new organisation.
	 */
	private const ADMIN_GROUP_ID = 'admin';

	/**
	 * The entity types whose CRUD lists an organisation's authorization holds.
	 */
	private const RBAC_ENTITY_TYPES = ['register', 'schema', 'object', 'view', 'agent', 'configuration', 'application'];

	/**
	 * The CRUD actions of one entity type's authorization.
	 */
	private const RBAC_ACTIONS = ['create', 'read', 'update', 'delete'];

	/**
	 * The names the default organisation is created under, in order; their slugs are reserved.
	 *
	 * @var list<string>
	 */
	private const DEFAULT_ORGANISATION_NAMES = ['Default Organisation', 'Default Organisation (system)'];

	/**
	 * The organisation setter for each plain cached field, in the order they are restored.
	 *
	 * @var array<string, string>
	 */
	private const CACHED_ORGANISATION_SETTERS = [
		'id'          => 'setId',
		'uuid'        => 'setUuid',
		'name'        => 'setName',
		'description' => 'setDescription',
		'owner'       => 'setOwner',
		'users'       => 'setUsers',
	];

	/**
	 * Configuration key for the system identifier used as `_owner` when a write
	 * happens with no active user session (cron jobs, background workers, etc.).
	 *
	 * @see self::getSystemUserId()
	 */
	public const CONFIG_SYSTEM_USER_ID = SystemUserId::CONFIG_KEY;

	/**
	 * Configuration key for the comma-separated list of Nextcloud groups that
	 * are allowed to read system-owned rows in addition to the `admin` group.
	 *
	 * @see self::getSystemReaderGroups()
	 */
	public const CONFIG_SYSTEM_READER_GROUPS = 'systemReaderGroups';

	/**
	 * Default system identifier persisted as `_owner` when no user session is
	 * active. The double-underscore prefix is rejected by Nextcloud's user-ID
	 * validator, guaranteeing this identifier cannot collide with a real user.
	 */
	public const SYSTEM_USER_ID_DEFAULT = SystemUserId::DEFAULT_ID;

	/**
	 * Static cache for default organisation (shared across all instances)
	 *
	 * @var Organisation|null
	 */
	private static ?Organisation $defaultOrgCache = null;

	/**
	 * Timestamp when default organisation was cached
	 *
	 * @var integer|null
	 */
	private static ?int $defaultOrgCacheTs = null;

	/**
	 * Request-level in-memory cache for user organisations (avoids repeated DB queries within same request)
	 *
	 * @var array<string, Organisation[]>
	 */
	private static array $userOrgsCache = [];

	/**
	 * Organisations named by an organisation context, by uuid (null = not found).
	 *
	 * @var array<string, Organisation|null>
	 */
	private array $contextOrganisations = [];

	/**
	 * The active organisation per user, for the rest of this request.
	 *
	 * Callers ask getActiveOrganisation() many times per request (tenant filters,
	 * permission checks, attribution); without this each call read two session
	 * keys and rebuilt the organisation from them, parsing its timestamps.
	 * Kept coherent with the session cache: set where it is set, dropped where
	 * it is cleared. An entry expires after MEMO_SECONDS, so a long-running
	 * worker still sees another process change the organisation.
	 *
	 * @var array<string, array{0: Organisation, 1: int}>
	 */
	private array $activeOrganisations = [];

	/**
	 * OrganisationService constructor
	 *
	 * @param OrganisationMapperInterface   $organisationMapper Organisation database mapper
	 * @param OrganisationUserServices      $users              User session, session cache, groups and users
	 * @param OrganisationPlatformServices  $platform           Configuration, settings service and logger
	 */
	public function __construct(
		private OrganisationMapperInterface $organisationMapper,
		private OrganisationUserServices $users,
		private OrganisationPlatformServices $platform,
	) {
	}//end __construct()

	/**
	 * Ensure default organisation exists, create if needed
	 * Uses static application-level caching for performance optimization
	 *
	 * @return Organisation The default organisation
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function ensureDefaultOrganisation(): Organisation {
		// Check static cache first (shared across all instances).
		$cached = $this->freshDefaultOrganisationFromCache();
		if ($cached !== null) {
			return $cached;
		}

		// Cache miss or expired - fetch from database.
		$defaultOrg = $this->fetchDefaultOrganisationFromDatabase();

		// Cache the result.
		$this->cacheDefaultOrganisation(organisation: $defaultOrg);

		return $defaultOrg;
	}//end ensureDefaultOrganisation()

	/**
	 * The default organisation from the static cache, while that entry has not expired.
	 *
	 * @return Organisation|null The cached default organisation, or null on a miss or expiry.
	 */
	private function freshDefaultOrganisationFromCache(): ?Organisation {
		if (self::$defaultOrgCache === null || self::$defaultOrgCacheTs === null) {
			return null;
		}

		$age = time() - self::$defaultOrgCacheTs;
		if ($age >= self::CACHE_TIMEOUT) {
			return null;
		}

		$this->platform->logger->debug(
			message: '[OrganisationService] Retrieved default organisation from static cache',
			context: ['file' => __FILE__, 'line' => __LINE__, 'cacheAge' => $age]
		);
		return self::$defaultOrgCache;
	}//end freshDefaultOrganisationFromCache()

	/**
	 * Get Organisation settings only
	 *
	 * @return (mixed|null|true)[][] Organisation configuration
	 *
	 * @throws \RuntimeException If Organisation settings retrieval fails
	 *
	 * @psalm-return array{organisation: array{default_organisation: mixed|null,
	 *               auto_create_default_organisation: mixed|true}}
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function getOrganisationSettingsOnly(): array {
		try {
			$organisationConfig = $this->platform->appConfig->getValueString('openregister', 'organisation', '');
			return [
				'organisation' => self::organisationSettings(organisationConfig: $organisationConfig),
			];
		} catch (Exception $e) {
			throw new RuntimeException('Failed to retrieve Organisation settings: ' . $e->getMessage());
		}//end try
	}//end getOrganisationSettingsOnly()

	/**
	 * The default organisation and auto-create switch from the stored JSON, with their defaults.
	 *
	 * @param string $organisationConfig The stored JSON, or empty.
	 *
	 * @return array{default_organisation: mixed, auto_create_default_organisation: mixed}
	 */
	private static function organisationSettings(string $organisationConfig): array {
		if (empty($organisationConfig) === true) {
			return ['default_organisation' => null, 'auto_create_default_organisation' => true];
		}

		$storedData = json_decode($organisationConfig, true);
		return [
			'default_organisation' => $storedData['default_organisation'] ?? null,
			'auto_create_default_organisation' => $storedData['auto_create_default_organisation'] ?? true,
		];
	}//end organisationSettings()

	/**
	 * Get default organisation UUID from settings
	 *
	 * @return string|null Default organisation UUID or null if not set
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function getDefaultOrganisationUuid(): ?string {
		try {
			return $this->appConfigDefaultOrganisationUuid();
		} catch (Exception $e) {
			$this->platform->logger->warning(
				message: '[OrganisationService] Failed to get default organisation UUID: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}
	}//end getDefaultOrganisationUuid()

	/**
	 * The configured default organisation: the direct config key (newer format), else the nested organisation config (legacy).
	 *
	 * @return string|null The uuid, or null when none is configured.
	 */
	private function appConfigDefaultOrganisationUuid(): ?string {
		$defaultOrg = $this->platform->appConfig->getValueString('openregister', 'defaultOrganisation', '');
		if (empty($defaultOrg) === false) {
			return $defaultOrg;
		}

		$settings = $this->getOrganisationSettingsOnly();
		return $settings['organisation']['default_organisation'] ?? null;
	}//end appConfigDefaultOrganisationUuid()

	/**
	 * Fetch default organisation from database (cache miss fallback)
	 *
	 * @return Organisation The default organisation
	 */
	private function fetchDefaultOrganisationFromDatabase(): Organisation {
		$defaultOrgUuid = $this->configuredDefaultOrganisationUuid();

		try {
			// No UUID in settings: create a new default organisation.
			if ($defaultOrgUuid === null) {
				return $this->provisionDefaultOrganisation();
			}

			return $this->findOrReplaceDefaultOrganisation(uuid: $defaultOrgUuid);
		} catch (Exception $e) {
			$this->logDefaultOrganisationFailure(exception: $e);
			throw $e;
		}
	}//end fetchDefaultOrganisationFromDatabase()

	/**
	 * The default organisation UUID, from the settings service when there is one.
	 *
	 * @return string|null The configured UUID, or null when none is configured.
	 */
	private function configuredDefaultOrganisationUuid(): ?string {
		// Try to get default organisation UUID from settings.
		$defaultOrgUuid = $this->getDefaultOrganisationUuid();
		if ($this->platform->settingsService !== null) {
			$defaultOrgUuid = $this->platform->settingsService->getDefaultOrganisationUuid();
		}

		return $defaultOrgUuid;
	}//end configuredDefaultOrganisationUuid()

	/**
	 * The configured default organisation, or a new one when its UUID no longer exists.
	 *
	 * An existing organisation is returned as it is: its admin setup was done at creation time.
	 *
	 * @param string $uuid The configured default organisation UUID.
	 *
	 * @return Organisation The default organisation.
	 */
	private function findOrReplaceDefaultOrganisation(string $uuid): Organisation {
		try {
			return $this->organisationMapper->findByUuid($uuid);
		} catch (DoesNotExistException $e) {
			// UUID in settings doesn't exist, create new default.
			return $this->provisionDefaultOrganisation();
		}
	}//end findOrReplaceDefaultOrganisation()

	/**
	 * Create a new default organisation, record it as the default and give the admins their rights.
	 *
	 * @return Organisation The new, saved default organisation.
	 */
	private function provisionDefaultOrganisation(): Organisation {
		$defaultOrg = $this->createDefaultOrganisation();

		// Store in settings.
		if ($this->platform->settingsService !== null) {
			$this->platform->settingsService->setDefaultOrganisationUuid($defaultOrg->getUuid());
		}

		$this->setDefaultOrganisationId(uuid: $defaultOrg->getUuid());

		return $this->grantAdminsOnNewDefaultOrganisation(defaultOrg: $defaultOrg);
	}//end provisionDefaultOrganisation()

	/**
	 * Add every admin user and the admin group's RBAC rights to a just-created default organisation.
	 *
	 * @param Organisation $defaultOrg The just-created default organisation.
	 *
	 * @return Organisation The updated organisation.
	 */
	private function grantAdminsOnNewDefaultOrganisation(Organisation $defaultOrg): Organisation {
		foreach ($this->getAdminGroupUsers() as $adminUserId) {
			if ($defaultOrg->hasUser($adminUserId) === false) {
				$defaultOrg->addUser($adminUserId);
			}
		}

		$authorization = $defaultOrg->getAuthorization();
		if ($this->hasAdminGroupInAuthorization(authorization: $authorization) === false) {
			$defaultOrg = $this->addAdminGroupToAuthorization(organisation: $defaultOrg);
		}

		return $this->organisationMapper->update($defaultOrg);
	}//end grantAdminsOnNewDefaultOrganisation()

	/**
	 * Log a failure to fetch or create the default organisation.
	 *
	 * @param Exception $exception The failure.
	 *
	 * @return void
	 */
	private function logDefaultOrganisationFailure(Exception $exception): void {
		$this->platform->logger->error(
			message: '[OrganisationService] Failed to fetch or create default organisation',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'error' => $exception->getMessage(),
				'trace' => $exception->getTraceAsString(),
			]
		);
	}//end logDefaultOrganisationFailure()

	/**
	 * Create the default organisation, or use the one already holding its slug
	 *
	 * The organisation holding the slug is returned as it is, and only when no
	 * user other than an administrator owns it. An organisation a user created
	 * under that slug is passed over for the next reserved name.
	 *
	 * @return Organisation The default organisation
	 *
	 * @throws Exception When every reserved slug is held by an organisation a user owns.
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md#requirement-organisationservice-must-resolve-per-user-organisation-membership-and-active-context
	 */
	private function createDefaultOrganisation(): Organisation {
		foreach (self::DEFAULT_ORGANISATION_NAMES as $name) {
			$organisation = $this->defaultOrganisationNamed(name: $name);
			if ($organisation !== null) {
				return $organisation;
			}
		}

		throw new Exception('The default organisation could not be created: its reserved names are held by user organisations.');
	}//end createDefaultOrganisation()

	/**
	 * The default organisation under one reserved name: created, or the system-held one that already has its slug.
	 *
	 * @param string $name The reserved name.
	 *
	 * @return Organisation|null The organisation, or null when a user organisation holds the slug.
	 */
	private function defaultOrganisationNamed(string $name): ?Organisation {
		try {
			return $this->createOrganisation(
				details: new NewOrganisation(name: $name, description: 'Auto-generated default organisation'),
				addCurrentUser: false
			);
		} catch (OrganisationSlugConflictException $e) {
			return $this->systemHeldSlugHolder(conflict: $e);
		}
	}//end defaultOrganisationNamed()

	/**
	 * The organisation holding a conflicting reserved slug, when the system holds it (so it may be adopted).
	 *
	 * @param OrganisationSlugConflictException $conflict The slug conflict.
	 *
	 * @return Organisation|null The system-held organisation, or null when a user owns it.
	 */
	private function systemHeldSlugHolder(OrganisationSlugConflictException $conflict): ?Organisation {
		$holder = $this->organisationMapper->findBySlug($conflict->getSlug());
		if ($this->isSystemHeld(organisation: $holder) === true) {
			return $holder;
		}

		$this->platform->logger->warning(
			message: '[OrganisationService] Did not adopt a user-owned organisation as the default',
			context: ['file' => __FILE__, 'line' => __LINE__, 'slug' => $conflict->getSlug(), 'organisationUuid' => $holder->getUuid()]
		);
		return null;
	}//end systemHeldSlugHolder()

	/**
	 * Whether an organisation has no owner, or an administrator owns it.
	 *
	 * @param Organisation $organisation The organisation.
	 *
	 * @return bool
	 */
	private function isSystemHeld(Organisation $organisation): bool {
		$owner = (string)($organisation->getOwner() ?? '');

		return $owner === '' || $this->users->groupManager->isAdmin($owner) === true;
	}//end isSystemHeld()

	/**
	 * Cache default organisation in static memory for performance
	 *
	 * @param Organisation $organisation The default organisation to cache
	 *
	 * @return void
	 */
	private function cacheDefaultOrganisation(Organisation $organisation): void {
		self::$defaultOrgCache = $organisation;
		self::$defaultOrgCacheTs = time();

		$this->platform->logger->debug(
			message: '[OrganisationService] Cached default organisation in static memory',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'organisationUuid' => $organisation->getUuid(),
				'organisationName' => $organisation->getName(),
			]
		);
	}//end cacheDefaultOrganisation()

	/**
	 * Get the current user
	 *
	 * @return IUser|null The current user or null if not logged in
	 */
	private function getCurrentUser(): ?IUser {
		return $this->users->userSession->getUser();
	}//end getCurrentUser()

	/**
	 * Get organisations for the current user
	 *
	 * @param bool $_useCache Whether to use session cache (temporarily disabled)
	 *
	 * @return Organisation[]
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Cache parameter reserved for future implementation
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Boolean flag controls caching behavior
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function getUserOrganisations(bool $_useCache = true): array {
		$user = $this->getCurrentUser();
		if ($user === null) {
			return [];
		}

		$userId = $user->getUID();

		// Check request-level in-memory cache (no serialization issues).
		if ($_useCache === true && isset(self::$userOrgsCache[$userId]) === true) {
			return self::$userOrgsCache[$userId];
		}

		return $this->loadUserOrganisations(userId: $userId);
	}//end getUserOrganisations()

	/**
	 * Read a user's organisations, put a user without any in the default one, and cache the answer for the request.
	 *
	 * @param string $userId The user.
	 *
	 * @return array<Organisation> The user's organisations.
	 */
	private function loadUserOrganisations(string $userId): array {
		$organisations = $this->organisationMapper->findByUserId($userId);

		// If user has no organisations, add them to default.
		if ($organisations === []) {
			$organisations = [$this->addUserToDefaultOrganisation(userId: $userId)];
		}

		self::$userOrgsCache[$userId] = $organisations;

		return $organisations;
	}//end loadUserOrganisations()

	/**
	 * Add a user without organisations to the default organisation.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return Organisation The default organisation, with the user as member.
	 */
	private function addUserToDefaultOrganisation(string $userId): Organisation {
		$defaultOrg = $this->ensureDefaultOrganisation();
		$defaultOrg->addUser($userId);
		$this->organisationMapper->update($defaultOrg);
		return $defaultOrg;
	}//end addUserToDefaultOrganisation()

	/**
	 * Get the active organisation for the current user
	 * Uses session caching to avoid repeated database calls for RBAC performance
	 *
	 * @param array|null $preloadedOrgs Pre-loaded organisations to avoid extra queries.
	 *
	 * @return Organisation|null The active organisation or null.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function getActiveOrganisation(?array $preloadedOrgs = null): ?Organisation {
		// Code acting for an organisation answers with that organisation,
		// whoever holds the session.
		$contextUuid = (new OrganisationContext())->current();
		if ($contextUuid !== null) {
			return $this->findContextOrganisation(uuid: $contextUuid);
		}

		$user = $this->getCurrentUser();
		if ($user === null) {
			return null;
		}

		return $this->activeOrganisationOfUser(userId: $user->getUID(), preloadedOrgs: $preloadedOrgs);
	}//end getActiveOrganisation()

	/**
	 * A user's active organisation: from the session cache while it is fresh, else from the database.
	 *
	 * @param string     $userId        The user.
	 * @param array|null $preloadedOrgs Pre-loaded organisations to avoid extra queries.
	 *
	 * @return Organisation|null The active organisation or null.
	 */
	private function activeOrganisationOfUser(string $userId, ?array $preloadedOrgs): ?Organisation {
		$memo = $this->freshMemo(userId: $userId);
		if ($memo !== null) {
			return $memo[0];
		}

		// Check session cache first for performance.
		$cached = $this->freshCachedActiveOrganisation(userId: $userId);
		if ($cached !== null) {
			$this->activeOrganisations[$userId] = [$cached, time()];
			return $cached;
		}

		// Cache miss or expired - fetch from database.
		return $this->loadActiveOrganisation(userId: $userId, preloadedOrgs: $preloadedOrgs);
	}//end activeOrganisationOfUser()

	/**
	 * A user's active organisation from the database, cached in the session when there is one.
	 *
	 * @param string     $userId        The user.
	 * @param array|null $preloadedOrgs Pre-loaded organisations to avoid extra queries.
	 *
	 * @return Organisation|null The active organisation or null.
	 */
	private function loadActiveOrganisation(string $userId, ?array $preloadedOrgs): ?Organisation {
		$organisation = $this->fetchActiveOrganisationFromDatabase(userId: $userId, preloadedOrgs: $preloadedOrgs);

		// Cache the result if we have an organisation.
		if ($organisation !== null) {
			$this->cacheActiveOrganisation(organisation: $organisation, userId: $userId);
		}

		return $organisation;
	}//end loadActiveOrganisation()

	/**
	 * The request memo of a user's active organisation, while it is younger than MEMO_SECONDS.
	 *
	 * @param string $userId The user.
	 *
	 * @return array{0: Organisation|null, 1: int}|null The memo (organisation, time), or null when absent or stale.
	 */
	private function freshMemo(string $userId): ?array {
		$memo = $this->activeOrganisations[$userId] ?? null;
		if ($memo === null || (time() - $memo[1]) >= self::MEMO_SECONDS) {
			return null;
		}

		return $memo;
	}//end freshMemo()

	/**
	 * The user's active organisation from the session cache, when it is there and not expired.
	 *
	 * @param string $userId The user.
	 *
	 * @return Organisation|null The reconstructed organisation, or null on a miss or an expired entry.
	 */
	private function freshCachedActiveOrganisation(string $userId): ?Organisation {
		$cachedOrganisation = $this->users->session->get(self::SESSION_ACTIVE_ORGANISATION . '_' . $userId);
		$cacheTimestamp = $this->users->session->get(self::SESSION_ACTIVE_ORGANISATION_TIMESTAMP . '_' . $userId);
		if ($cachedOrganisation === null || $cacheTimestamp === null) {
			return null;
		}

		$age = time() - $cacheTimestamp;
		if ($age >= self::CACHE_TIMEOUT) {
			return null;
		}

		// Reconstruct organisation from cached data.
		return $this->reconstructOrganisationFromCache(cachedData: $cachedOrganisation);
	}//end freshCachedActiveOrganisation()

	/**
	 * The organisation an organisation context acts for.
	 *
	 * Memoised per request by uuid. A merged-away organisation answers with the
	 * organisation it was merged into. One that does not exist or is not active
	 * answers null, so the organisation filter admits nothing.
	 *
	 * @param string $uuid The organisation uuid the context names.
	 *
	 * @return Organisation|null The organisation, or null when it does not exist.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function findContextOrganisation(string $uuid): ?Organisation {
		if (array_key_exists($uuid, $this->contextOrganisations) === true) {
			return $this->contextOrganisations[$uuid];
		}

		$this->contextOrganisations[$uuid] = self::activeOrNull(organisation: $this->findMergedByUuid(uuid: $uuid));

		return $this->contextOrganisations[$uuid];
	}//end findContextOrganisation()

	/**
	 * Find an organisation by uuid, following a merge to its survivor; null when it does not exist.
	 *
	 * @param string $uuid The organisation uuid.
	 *
	 * @return Organisation|null The organisation, or null.
	 */
	private function findMergedByUuid(string $uuid): ?Organisation {
		try {
			return $this->followMerge(organisation: $this->organisationMapper->findByUuid($uuid));
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end findMergedByUuid()

	/**
	 * The organisation when it is active, else null.
	 *
	 * @param Organisation|null $organisation The organisation, or null.
	 *
	 * @return Organisation|null
	 */
	private static function activeOrNull(?Organisation $organisation): ?Organisation {
		if ($organisation === null || $organisation->isActive() === false) {
			return null;
		}

		return $organisation;
	}//end activeOrNull()

	/**
	 * Set the active organisation for the current user
	 *
	 * @param string $organisationUuid The organisation UUID to set as active
	 *
	 * @return true True if successfully set, false otherwise
	 *
	 * @throws Exception If user doesn't belong to the organisation
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function setActiveOrganisation(string $organisationUuid): bool {
		$userId = $this->signedInUser()->getUID();
		$organisation = $this->memberOrganisation(organisationUuid: $organisationUuid, userId: $userId);

		// Set in user configuration (persistent across sessions).
		$this->storeActiveOrganisationUuid(userId: $userId, organisationUuid: $organisationUuid);
		$this->refreshActiveOrganisationCaches(userId: $userId, organisation: $organisation);

		$this->platform->logger->debug(
			message: '[OrganisationService] Set active organisation in user config',
			context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId]
				+ ['organisationUuid' => $organisationUuid, 'organisationName' => $organisation->getName()]
		);

		return true;
	}//end setActiveOrganisation()

	/**
	 * The signed-in user.
	 *
	 * @return IUser The user.
	 *
	 * @throws Exception When nobody is signed in.
	 */
	private function signedInUser(): IUser {
		$user = $this->getCurrentUser();
		if ($user === null) {
			throw new Exception('No user logged in');
		}

		return $user;
	}//end signedInUser()

	/**
	 * Store the active organisation UUID in the user's configuration (persistent across sessions).
	 *
	 * @param string $userId           The user ID.
	 * @param string $organisationUuid The organisation UUID to store.
	 *
	 * @return void
	 */
	private function storeActiveOrganisationUuid(string $userId, string $organisationUuid): void {
		$this->platform->config->setUserValue($userId, self::APP_NAME, self::CONFIG_ACTIVE_ORGANISATION, $organisationUuid);
	}//end storeActiveOrganisationUuid()

	/**
	 * Drop the user's cached organisations and active organisation, then cache the new active one.
	 *
	 * @param string       $userId       The user ID.
	 * @param Organisation $organisation The organisation that just became active.
	 *
	 * @return void
	 */
	private function refreshActiveOrganisationCaches(string $userId, Organisation $organisation): void {
		$this->users->session->remove(self::SESSION_USER_ORGANISATIONS . '_' . $userId);
		$this->clearActiveOrganisationCache(userId: $userId);
		$this->cacheActiveOrganisation(organisation: $organisation, userId: $userId);
	}//end refreshActiveOrganisationCaches()

	/**
	 * The organisation with that UUID, verified to have the user as a member.
	 *
	 * @param string $organisationUuid The organisation UUID.
	 * @param string $userId           The user ID.
	 *
	 * @return Organisation
	 *
	 * @throws Exception When the organisation does not exist or the user is not a member.
	 */
	private function memberOrganisation(string $organisationUuid, string $userId): Organisation {
		try {
			$organisation = $this->organisationMapper->findByUuid($organisationUuid);
		} catch (DoesNotExistException $e) {
			throw new Exception('Organisation not found');
		}

		if ($organisation->hasUser($userId) === false) {
			throw new Exception('User does not belong to this organisation');
		}

		return $organisation;
	}//end memberOrganisation()

	/**
	 * Add a user to an organisation
	 *
	 * @param string $organisationUuid The organisation UUID
	 * @param string|null $targetUserId Optional user ID to add. If null, current user is added.
	 *
	 * @return true True if successfully added
	 *
	 * @throws Exception If organisation not found, user not logged in, or target user does not exist
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function joinOrganisation(string $organisationUuid, ?string $targetUserId = null): bool {
		// Get current user (for authentication).
		$currentUser = $this->signedInUser();

		// Determine which user to add.
		// If targetUserId is provided, use it; otherwise use current user.
		$userId = $targetUserId ?? $currentUser->getUID();

		// Validate that target user exists if different from current user.
		if ($targetUserId !== null && $targetUserId !== $currentUser->getUID()) {
			$this->assertUserExists(userId: $targetUserId);
		}

		$this->addMembership(organisationUuid: $organisationUuid, userId: $userId);

		return true;
	}//end joinOrganisation()

	/**
	 * Refuse a user id that names no Nextcloud user.
	 *
	 * @param string $userId The user id.
	 *
	 * @return void
	 *
	 * @throws Exception When the user does not exist.
	 */
	private function assertUserExists(string $userId): void {
		if ($this->users->userManager->get($userId) === null) {
			throw new Exception('Target user not found');
		}
	}//end assertUserExists()

	/**
	 * Add a user to an organisation and drop their cached organisation list.
	 *
	 * @param string $organisationUuid The organisation.
	 * @param string $userId           The user to add.
	 *
	 * @return void
	 *
	 * @throws Exception When the organisation does not exist.
	 */
	private function addMembership(string $organisationUuid, string $userId): void {
		try {
			$this->organisationMapper->addUserToOrganisation(organisationUuid: $organisationUuid, userId: $userId);

			// Clear cached organisations to force refresh for the affected user.
			$this->forgetCachedUserOrganisations(userId: $userId);
		} catch (DoesNotExistException $e) {
			throw new Exception('Organisation not found');
		}
	}//end addMembership()

	/**
	 * Drop a user's cached organisation list from the session.
	 *
	 * @param string $userId The user.
	 *
	 * @return void
	 */
	private function forgetCachedUserOrganisations(string $userId): void {
		$cacheKey = self::SESSION_USER_ORGANISATIONS . '_' . $userId;
		$this->users->session->remove($cacheKey);
	}//end forgetCachedUserOrganisations()

	/**
	 * Remove current user or specified user from an organisation
	 *
	 * @param string $organisationUuid The organisation UUID
	 * @param string|null $targetUserId Optional user ID to remove. If null, current user is removed.
	 *
	 * @return true True if successfully removed
	 *
	 * @throws Exception If organisation not found, user not logged in, or trying to leave last organisation
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function leaveOrganisation(string $organisationUuid, ?string $targetUserId = null): bool {
		$currentUser = $this->signedInUser();

		// Determine which user to remove.
		// If targetUserId is provided, use it; otherwise use current user.
		$userId = $targetUserId ?? $currentUser->getUID();

		// If removing current user, check if it's their last organisation.
		if ($userId === $currentUser->getUID()) {
			$this->assertNotLastOrganisation();
		}

		$this->assertNotLastMember(organisationUuid: $organisationUuid, userId: $userId);

		$this->removeMembership(organisationUuid: $organisationUuid, userId: $userId);

		return true;
	}//end leaveOrganisation()

	/**
	 * Refuse a non-administrator removing the only member of an organisation.
	 *
	 * An organisation with no members cannot be reached by anyone but an administrator, so its
	 * objects would turn invisible to everyone else. An administrator may still empty it.
	 *
	 * @param string $organisationUuid The organisation.
	 * @param string $userId           The member about to be removed.
	 *
	 * @return void
	 *
	 * @throws Exception When the member is the organisation's only one and the caller is no administrator.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
	 */
	private function assertNotLastMember(string $organisationUuid, string $userId): void {
		if ($this->callerIsAdmin() === true) {
			return;
		}

		try {
			$members = $this->organisationMapper->findByUuid($organisationUuid)->getUserIds();
		} catch (DoesNotExistException) {
			throw new Exception('Organisation not found');
		}

		if ($members === [$userId]) {
			throw new Exception('Cannot remove the last member of an organisation');
		}
	}//end assertNotLastMember()

	/**
	 * Prevent the current user from leaving all organisations.
	 *
	 * @return void
	 *
	 * @throws Exception When the user belongs to one organisation or none.
	 */
	private function assertNotLastOrganisation(): void {
		// Don't use cache.
		$userOrgs = $this->getUserOrganisations(_useCache: false);
		if (count($userOrgs) <= 1) {
			throw new Exception('Cannot leave last organisation');
		}
	}//end assertNotLastOrganisation()

	/**
	 * Remove a user from an organisation, move them off it when it was active, and drop their cached list.
	 *
	 * @param string $organisationUuid The organisation.
	 * @param string $userId           The user to remove.
	 *
	 * @return void
	 *
	 * @throws Exception When the organisation does not exist.
	 */
	private function removeMembership(string $organisationUuid, string $userId): void {
		try {
			$this->organisationMapper->removeUserFromOrganisation(organisationUuid: $organisationUuid, userId: $userId);
			$this->resetActiveOrganisationIfLeft(organisationUuid: $organisationUuid, userId: $userId);

			// Clear cached organisations to force refresh.
			$this->forgetCachedUserOrganisations(userId: $userId);
		} catch (DoesNotExistException $e) {
			throw new Exception('Organisation not found');
		}
	}//end removeMembership()

	/**
	 * When the organisation left was the active one, clear it and let the oldest remaining one take over.
	 *
	 * @param string $organisationUuid The organisation left.
	 * @param string $userId           The user who left.
	 *
	 * @return void
	 */
	private function resetActiveOrganisationIfLeft(string $organisationUuid, string $userId): void {
		$activeOrg = $this->getActiveOrganisation();
		if ($activeOrg === null || $activeOrg->getUuid() !== $organisationUuid) {
			return;
		}

		// Clear active organisation cache and config.
		$this->clearActiveOrganisationCache(userId: $userId);
		$this->platform->config->deleteUserValue($userId, self::APP_NAME, self::CONFIG_ACTIVE_ORGANISATION);

		// Set another organisation as active (this will auto-set the oldest remaining org).
		$this->getActiveOrganisation();
	}//end resetActiveOrganisationIfLeft()

	/**
	 * Refuse a caller other than an administrator a slug kept for the default organisation.
	 *
	 * Answered as the slug conflict it would become once the default exists.
	 *
	 * @param string|null $slug      The slug of the organisation being created.
	 * @param bool        $forCaller Whether the signed-in caller creates it, rather than the system.
	 *
	 * @return void
	 *
	 * @throws OrganisationSlugConflictException When the slug is reserved.
	 */
	private function refuseReservedSlug(?string $slug, bool $forCaller): void {
		$reserved = array_map(fn (string $name): string => $this->generateSlug(name: $name), self::DEFAULT_ORGANISATION_NAMES);
		if ($forCaller === false || in_array($slug, $reserved, true) === false) {
			return;
		}

		if ($this->callerIsAdmin() === true) {
			return;
		}

		throw new OrganisationSlugConflictException(slug: (string)$slug);
	}//end refuseReservedSlug()

	/**
	 * Whether the signed-in caller is an administrator.
	 *
	 * @return bool
	 */
	private function callerIsAdmin(): bool {
		$user = $this->getCurrentUser();
		return $user !== null && $this->users->groupManager->isAdmin($user->getUID()) === true;
	}//end callerIsAdmin()

	/**
	 * Generate a URL-friendly slug from a name
	 *
	 * @param string $name The name to slugify
	 *
	 * @return string The generated slug
	 */
	private function generateSlug(string $name): string {
		// Convert to lowercase.
		$slug = strtolower($name);

		// Replace spaces and special characters with hyphens.
		$slug = preg_replace('/[^a-z0-9]+/', '-', $slug);

		// Remove leading/trailing hyphens.
		$slug = trim($slug, '-');

		// Limit length to 100 characters.
		$slug = substr($slug, 0, 100);

		return $slug;
	}//end generateSlug()

	/**
	 * Create a new organisation
	 *
	 * @param NewOrganisation $details        The name, description and optional UUID.
	 * @param bool            $addCurrentUser Whether to add current user as owner and member
	 *
	 * @return Organisation The created organisation
	 *
	 * @throws OrganisationSlugConflictException If another organisation holds the slug the name gives
	 * @throws Exception                         If user not logged in or organisation creation fails
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)         Uuid::isValid is standard Symfony UID pattern
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)  Boolean flag controls whether to add current user to organisation
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function createOrganisation(NewOrganisation $details, bool $addCurrentUser = true): Organisation {
		$user = $this->getCurrentUser();

		$organisation = $this->draftOrganisation(details: $details, forCaller: $addCurrentUser);

		$userId = $user?->getUID();
		$creatorId = $this->creatorOf(userId: $userId, addCurrentUser: $addCurrentUser);

		$saved = $this->saveWithMembers(organisation: $organisation, creatorId: $creatorId);
		$this->claimDefaultWhenUnset(created: $saved, creatorId: $userId);
		$this->forgetCachedOrganisations(userId: $creatorId);

		$this->platform->logger->info(
			message: '[OrganisationService] Created new organisation',
			context: ['file' => __FILE__, 'line' => __LINE__, 'organisationUuid' => $saved->getUuid(), 'name' => $details->name, 'owner' => $userId]
				+ $this->creationLogExtras(details: $details)
		);

		return $saved;
	}//end createOrganisation()

	/**
	 * The trailing log fields of a newly created organisation: the admin users added and whether a UUID was given.
	 *
	 * @param NewOrganisation $details What the caller asked for.
	 *
	 * @return array{adminUsersAdded: string[], uuidProvided: bool}
	 */
	private function creationLogExtras(NewOrganisation $details): array {
		return ['adminUsersAdded' => $this->getAdminGroupUsers(), 'uuidProvided' => $details->uuid !== ''];
	}//end creationLogExtras()

	/**
	 * The creator recorded on a new organisation: the current user when they join it, otherwise nobody.
	 *
	 * @param string|null $userId         The current user's ID, if any.
	 * @param bool        $addCurrentUser Whether the current user joins the new organisation.
	 *
	 * @return string|null The creator's user ID, or null.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors createOrganisation's flag
	 */
	private function creatorOf(?string $userId, bool $addCurrentUser): ?string {
		if ($addCurrentUser === true) {
			return $userId;
		}

		return null;
	}//end creatorOf()

	/**
	 * Make the creator owner and member, add the admin users and the admin group's permissions, and save.
	 *
	 * @param Organisation $organisation The unsaved organisation.
	 * @param string|null  $creatorId    The creating user to add as owner and member, or null for none.
	 *
	 * @return Organisation The saved organisation.
	 */
	private function saveWithMembers(Organisation $organisation, ?string $creatorId): Organisation {
		if ($creatorId !== null) {
			$organisation->setOwner($creatorId);
			$organisation->setUsers([$creatorId]);
		}

		// Add all admin group users to the organisation.
		$organisation = $this->addAdminUsersToOrganisation(organisation: $organisation);

		// Add admin group to RBAC authorization with full permissions.
		$organisation = $this->addAdminGroupToAuthorization(organisation: $organisation);

		return $this->organisationMapper->save($organisation);
	}//end saveWithMembers()

	/**
	 * Clear a user's cached organisations and active organisation, to force a refresh.
	 *
	 * @param string|null $userId The user, or null for nobody.
	 *
	 * @return void
	 */
	private function forgetCachedOrganisations(?string $userId): void {
		if ($userId === null) {
			return;
		}

		$this->users->session->remove(self::SESSION_USER_ORGANISATIONS . '_' . $userId);
		$this->clearActiveOrganisationCache(userId: $userId);
	}//end forgetCachedOrganisations()

	/**
	 * An unsaved organisation holding the name, description, slug and UUID of the details
	 *
	 * @param NewOrganisation $details   The name, description and optional UUID.
	 * @param bool            $forCaller Whether a caller (not the system) creates it
	 *
	 * @return Organisation The unsaved organisation
	 *
	 * @throws OrganisationSlugConflictException If the slug the name gives is reserved
	 * @throws Exception                         If the UUID is given and not valid
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)        Uuid::isValid is standard Symfony UID pattern
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag says who creates it, as refuseReservedSlug takes it
	 */
	private function draftOrganisation(NewOrganisation $details, bool $forCaller): Organisation {
		$uuid = $details->uuid;

		// Validate UUID if provided.
		if ($uuid !== '' && Uuid::isValid($uuid) === false) {
			throw new Exception('Invalid UUID format. UUID must be a 32-character hexadecimal string.');
		}

		$organisation = new Organisation();
		$organisation->setName($details->name);
		$organisation->setDescription($details->description);

		// Auto-generate slug from name if not provided.
		$organisation->setSlug($this->generateSlug(name: $details->name));
		$this->refuseReservedSlug(slug: $organisation->getSlug(), forCaller: $forCaller);

		// Set UUID if provided.
		if ($uuid !== '') {
			$organisation->setUuid($uuid);
		}

		return $organisation;
	}//end draftOrganisation()

	/**
	 * Make a just-created organisation the default when no default is set yet
	 *
	 * With no default organisation set, one created by an admin or by the
	 * system becomes the default. Records without an organisation land in
	 * the default, so a regular user's organisation never becomes it.
	 *
	 * @param Organisation $created   The saved organisation
	 * @param string|null  $creatorId The creating user's id, or null for the system
	 *
	 * @return void
	 */
	private function claimDefaultWhenUnset(Organisation $created, ?string $creatorId): void {
		if ($this->platform->appConfig->getValueString('openregister', 'defaultOrganisation', '') !== '') {
			return;
		}

		if ($creatorId !== null && $this->users->groupManager->isAdmin($creatorId) === false) {
			return;
		}

		$this->platform->appConfig->setValueString('openregister', 'defaultOrganisation', $created->getUuid());
	}//end claimDefaultWhenUnset()

	/**
	 * The organisation with a uuid (the Core tenancy port).
	 *
	 * @param string $uuid The organisation uuid.
	 *
	 * @return Organisation
	 *
	 * @throws DoesNotExistException When no organisation has the uuid.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function organisation(string $uuid): Organisation {
		return $this->organisationMapper->findByUuid(uuid: $uuid);
	}//end organisation()

	/**
	 * The organisation with a slug (the Core tenancy port).
	 *
	 * @param string $slug The organisation slug.
	 *
	 * @return Organisation
	 *
	 * @throws DoesNotExistException When no organisation has the slug.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function organisationBySlug(string $slug): Organisation {
		return $this->organisationMapper->findBySlug(slug: $slug);
	}//end organisationBySlug()

	/**
	 * The uuids of an organisation's parents, direct parent first (the Core tenancy port).
	 *
	 * @param string $organisationUuid The organisation.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function parentChain(string $organisationUuid): array {
		return $this->organisationMapper->findParentChain(organisationUuid: $organisationUuid);
	}//end parentChain()

	/**
	 * The uuid of the active organisation, read as getActiveOrganisation() reads it (the Core tenancy port).
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function activeOrganisationUuid(): ?string {
		return $this->getActiveOrganisation()?->getUuid();
	}//end activeOrganisationUuid()

	/**
	 * The name of every organisation by its uuid, in name order (the Core tenancy port).
	 *
	 * @return array<string, string|null>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function organisationNames(): array {
		$names = [];
		foreach ($this->organisationMapper->findAllWithUserCount() as $organisation) {
			$names[$organisation->getUuid()] = $organisation->getName();
		}

		return $names;
	}//end organisationNames()

	/**
	 * Check if current user has access to an organisation
	 *
	 * @param string $organisationUuid The organisation UUID to check
	 *
	 * @return bool True if user has access
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function hasAccessToOrganisation(string $organisationUuid): bool {
		$user = $this->getCurrentUser();
		if ($user === null) {
			return false;
		}

		return $this->userHasAccessToOrganisation(organisationUuid: $organisationUuid, userId: $user->getUID());
	}//end hasAccessToOrganisation()

	/**
	 * Check whether a named user has access to an organisation.
	 *
	 * The rule {@see hasAccessToOrganisation()} applies to the session user, which
	 * delegates here: a Nextcloud administrator reaches every organisation, anyone
	 * else only an organisation that lists them as a member. It reads no session.
	 *
	 * @param string $organisationUuid The organisation UUID to check.
	 * @param string $userId           The user to check. An empty id never has access.
	 *
	 * @return bool True when the user is an administrator or a member of the organisation.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-background-acting-user-resolution
	 */
	#[\Override]
	public function userHasAccessToOrganisation(string $organisationUuid, string $userId): bool {
		$organisation = $this->organisationFor(organisationUuid: $organisationUuid, userId: $userId);
		if ($organisation === null) {
			return false;
		}

		if ($this->users->groupManager->isAdmin($userId) === true) {
			return true;
		}

		return $organisation->hasUser($userId);
	}//end userHasAccessToOrganisation()

	/**
	 * Check whether a named user is on an organisation's own member list.
	 *
	 * Unlike {@see userHasAccessToOrganisation()}, a Nextcloud administrator gets no
	 * blanket pass: the credential broker uses this for a sessionless call acting for
	 * a background task's user, where an administrator's task must not spend every
	 * organisation's key.
	 *
	 * @param string $organisationUuid The organisation UUID to check.
	 * @param string $userId           The user to check. An empty id is never a member.
	 *
	 * @return bool True only when the organisation lists the user as a member.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-background-acting-user-resolution
	 */
	#[\Override]
	public function isMemberOfOrganisation(string $organisationUuid, string $userId): bool {
		return $this->organisationFor(organisationUuid: $organisationUuid, userId: $userId)?->hasUser($userId) === true;
	}//end isMemberOfOrganisation()

	/**
	 * The organisations a user may manage shared resources for.
	 *
	 * The same authority as {@see isOrganisationAdmin()}: a Nextcloud administrator
	 * manages every organisation, anyone else the organisations they own. The create
	 * endpoint still re-checks {@see isOrganisationAdmin()} for the organisation a
	 * client sends.
	 *
	 * @param string $userId The user.
	 *
	 * @return array<int, Organisation> The organisations.
	 *
	 * @psalm-return array<int, Organisation>
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-organisation-credential-names-and-lets-the-admin-choose-its-organisation
	 */
	#[\Override]
	public function getManageableOrganisations(string $userId): array {
		if ($userId === '') {
			return [];
		}

		if ($this->users->groupManager->isAdmin($userId) === true) {
			return $this->organisationMapper->findAll(limit: 1000);
		}

		return $this->organisationMapper->findAll(limit: 1000, filters: ['owner' => $userId]);
	}//end getManageableOrganisations()

	/**
	 * The organisation to check a named user against, or null when there is nothing to check.
	 *
	 * @param string $organisationUuid The organisation UUID.
	 * @param string $userId           The user; an empty id yields null.
	 *
	 * @return Organisation|null The organisation, or null for an empty id or an unknown organisation.
	 */
	private function organisationFor(string $organisationUuid, string $userId): ?Organisation {
		if ($userId === '' || $organisationUuid === '') {
			return null;
		}

		try {
			return $this->organisationMapper->findByUuid($organisationUuid);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end organisationFor()

	/**
	 * Whether a user administers an organisation (may manage its shared resources).
	 *
	 * Owner-level authority: a Nextcloud administrator, or the organisation's
	 * `owner`. This is the gate for creating, updating, or deleting an
	 * organisation-scoped credential (credential-broker-organisation-scope D4).
	 *
	 * follow-up: OpenRegister exposes only owner-level organisation authority
	 * today (the `owner` field). When finer organisation roles land (an
	 * administrators list / an authorization "admin" group), widen this check to
	 * honour them — see the change's Follow-ups.
	 *
	 * @param string $organisationUuid The organisation UUID.
	 * @param string|null $userId The user id to test, or null for the current session user.
	 *
	 * @return bool True when the user is an org owner or a Nextcloud admin.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	#[\Override]
	public function isOrganisationAdmin(string $organisationUuid, ?string $userId = null): bool {
		$userId = $this->givenOrCurrentUserId(userId: $userId);
		if ($userId === null || $userId === '') {
			return false;
		}

		if ($this->users->groupManager->isAdmin($userId) === true) {
			return true;
		}

		return $this->ownsOrganisation(organisationUuid: $organisationUuid, userId: $userId);
	}//end isOrganisationAdmin()

	/**
	 * The given user id, or the signed-in user's id when none is given.
	 *
	 * @param string|null $userId The given user id.
	 *
	 * @return string|null The uid, or null when none is given and nobody is signed in.
	 */
	private function givenOrCurrentUserId(?string $userId): ?string {
		if ($userId !== null) {
			return $userId;
		}

		$user = $this->getCurrentUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end givenOrCurrentUserId()

	/**
	 * Whether a user is the owner of an organisation; an organisation that does not exist has none.
	 *
	 * @param string $organisationUuid The organisation.
	 * @param string $userId           The user.
	 *
	 * @return bool True when the user owns it.
	 */
	private function ownsOrganisation(string $organisationUuid, string $userId): bool {
		try {
			$organisation = $this->organisationMapper->findByUuid($organisationUuid);
		} catch (DoesNotExistException $e) {
			return false;
		}

		return $organisation->getOwner() === $userId;
	}//end ownsOrganisation()

	/**
	 * Get user organisation statistics
	 *
	 * @return array Statistics with total count, active organisation, and results list.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function getUserOrganisationStats(): array {
		$user = $this->getCurrentUser();
		if ($user === null) {
			return ['total' => 0, 'active' => null, 'results' => []];
		}

		$organisations = $this->getUserOrganisations();
		$activeOrg = $this->getActiveOrganisation(preloadedOrgs: $organisations);

		$results = array_map(
			static function (Organisation $org) {
				return $org->jsonSerialize();
			},
			$organisations
		);

		return ['total' => count($organisations), 'active' => $activeOrg?->jsonSerialize(), 'results' => $results];
	}//end getUserOrganisationStats()

	/**
	 * Clear default organisation cache (public method for external use)
	 *
	 * @return void
	 *
	 * @spec exclude Trivial static default-org cache reset; no business logic.
	 */
	#[\Override]
	public function clearDefaultOrganisationCache(): void {
		self::$defaultOrgCache = null;
		self::$defaultOrgCacheTs = null;

		$this->platform->logger->debug(
			message: '[OrganisationService] Cleared default organisation static cache',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end clearDefaultOrganisationCache()

	/**
	 * Clear all organisation cache for current user
	 *
	 * @param bool $clearPersistent Whether to also clear persistent active organisation setting
	 *
	 * @return bool True if cache cleared
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Boolean flag controls whether to clear persistent settings
	 *
	 * @spec exclude Cache-invalidation helper (request/session/static caches + optional persistent setting); no business logic.
	 */
	#[\Override]
	public function clearCache(bool $clearPersistent = false): bool {
		$user = $this->getCurrentUser();
		if ($user === null) {
			return false;
		}

		$userId = $user->getUID();

		// Clear request-level in-memory cache.
		unset(self::$userOrgsCache[$userId]);

		// Clear session-based cache for organisations and active organisation.
		$this->users->session->remove(self::SESSION_USER_ORGANISATIONS . '_' . $userId);
		$this->clearActiveOrganisationCache(userId: $userId);

		// Clear static default organisation cache as well.
		$this->clearDefaultOrganisationCache();

		// Clear persistent configuration if requested.
		if ($clearPersistent === true) {
			$this->platform->config->deleteUserValue($userId, self::APP_NAME, self::CONFIG_ACTIVE_ORGANISATION);
		}

		return true;
	}//end clearCache()

	/**
	 * Get all users in the admin group
	 *
	 * @return string[] Array of user IDs in the admin group
	 *
	 * @psalm-return array<string>
	 */
	private function getAdminGroupUsers(): array {
		$adminGroup = $this->adminGroup();
		if ($adminGroup === null) {
			return [];
		}

		return array_map(
			static function ($user) {
				return $user->getUID();
			},
			$adminGroup->getUsers()
		);
	}//end getAdminGroupUsers()

	/**
	 * The admin group, or null (logged as a warning) when the instance has none.
	 *
	 * @return IGroup|null The admin group.
	 */
	private function adminGroup(): ?IGroup {
		$adminGroup = $this->users->groupManager->get('admin');
		if ($adminGroup === null) {
			$this->platform->logger->warning(
				message: '[OrganisationService] Admin group not found',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}

		return $adminGroup;
	}//end adminGroup()

	/**
	 * Add all admin group users to an organisation
	 *
	 * @param Organisation $organisation The organisation to add admin users to
	 *
	 * @return Organisation The updated organisation
	 */
	private function addAdminUsersToOrganisation(Organisation $organisation): Organisation {
		$adminUsers = $this->getAdminGroupUsers();
		foreach ($adminUsers as $adminUserId) {
			$organisation->addUser($adminUserId);
		}

		$this->forgetDefaultCacheAndLogAdmins(organisation: $organisation, adminUsers: $adminUsers);

		return $organisation;
	}//end addAdminUsersToOrganisation()

	/**
	 * Clear the default organisation cache when this is the default, and log the admins added.
	 *
	 * @param Organisation $organisation The organisation the admins joined.
	 * @param string[]     $adminUsers   The admin user ids added.
	 *
	 * @return void
	 */
	private function forgetDefaultCacheAndLogAdmins(Organisation $organisation, array $adminUsers): void {
		$isDefaultOrg = $this->forgetDefaultCacheWhenDefault(organisation: $organisation);
		$this->platform->logger->info(
			message: '[OrganisationService] Added admin users to organisation',
			context: ['file' => __FILE__, 'line' => __LINE__] + self::organisationFields(organisation: $organisation) + [
				'adminUsersAdded' => $adminUsers,
				'isDefault' => $isDefaultOrg,
				'clearedCache' => $isDefaultOrg,
			]
		);
	}//end forgetDefaultCacheAndLogAdmins()

	/**
	 * Clear the default organisation cache when the given organisation is the configured default.
	 *
	 * @param Organisation $organisation The organisation that was modified.
	 *
	 * @return bool Whether it is the default organisation (and the cache was cleared).
	 */
	private function forgetDefaultCacheWhenDefault(Organisation $organisation): bool {
		$defaultOrgId = $this->platform->appConfig->getValueString('openregister', 'defaultOrganisation', '');
		if ($organisation->getUuid() !== $defaultOrgId) {
			return false;
		}

		$this->clearDefaultOrganisationCache();
		return true;
	}//end forgetDefaultCacheWhenDefault()

	/**
	 * Add admin group to organisation authorization with full permissions
	 *
	 * @param Organisation $organisation The organisation to add admin group permissions to
	 *
	 * @return Organisation The updated organisation
	 */
	private function addAdminGroupToAuthorization(Organisation $organisation): Organisation {
		$organisation->setAuthorization($this->withAdminGroupEverywhere(authorization: $organisation->getAuthorization()));

		$this->platform->logger->info(
			message: '[OrganisationService] Added admin group to organisation RBAC authorization',
			context: ['file' => __FILE__, 'line' => __LINE__]
				+ self::organisationFields(organisation: $organisation)
				+ ['adminGroupId' => self::ADMIN_GROUP_ID]
		);

		return $organisation;
	}//end addAdminGroupToAuthorization()

	/**
	 * The authorization with the admin group in every CRUD list of every entity type and in every special permission.
	 *
	 * @param array<string, mixed> $authorization The organisation's authorization.
	 *
	 * @return array<string, mixed> The authorization including the admin group.
	 */
	private function withAdminGroupEverywhere(array $authorization): array {
		foreach ($this->permissionListPaths(authorization: $authorization) as [$key, $action]) {
			if ($action === null) {
				$authorization[$key] = $this->withAdminGroup(groups: $authorization[$key]);
				continue;
			}

			$authorization[$key][$action] = $this->withAdminGroup(groups: $authorization[$key][$action]);
		}

		return $authorization;
	}//end withAdminGroupEverywhere()

	/**
	 * Check if admin group is already in authorization configuration
	 *
	 * @param array $authorization The authorization configuration to check
	 *
	 * @return bool True if admin group is found in any permission
	 */
	private function hasAdminGroupInAuthorization(array $authorization): bool {
		foreach ($this->permissionListPaths(authorization: $authorization) as [$key, $action]) {
			$groups = $authorization[$key];
			if ($action !== null) {
				$groups = $authorization[$key][$action];
			}

			if (in_array(self::ADMIN_GROUP_ID, $groups, true) === true) {
				return true;
			}
		}

		return false;
	}//end hasAdminGroupInAuthorization()

	/**
	 * The group lists of an authorization configuration that hold group ids
	 *
	 * Every CRUD action list of every RBAC entity type that is an array, then
	 * every special permission that is an array, in that order. A path is
	 * [entityType, action] for a CRUD list and [permission, null] for a
	 * special permission.
	 *
	 * @param array $authorization The authorization configuration
	 *
	 * @return array<int, array{0: string, 1: string|null}> The paths of the group lists
	 */
	private function permissionListPaths(array $authorization): array {
		$paths = [];
		foreach (self::RBAC_ENTITY_TYPES as $entityType) {
			foreach ($this->actionListsOf(entityAuthorization: $authorization[$entityType] ?? null) as $action) {
				$paths[] = [$entityType, $action];
			}
		}

		foreach (OrganisationSpecialRightsInterface::OPEN_BY_DEFAULT as $permission) {
			if (is_array($authorization[$permission] ?? null) === true) {
				$paths[] = [$permission, null];
			}
		}

		return $paths;
	}//end permissionListPaths()

	/**
	 * The CRUD actions of one entity type's authorization that hold a group list
	 *
	 * @param mixed $entityAuthorization The entity type's authorization, or null when absent
	 *
	 * @return array<int, string> The actions, in CRUD order
	 */
	private function actionListsOf(mixed $entityAuthorization): array {
		if (is_array($entityAuthorization) === false) {
			return [];
		}

		return array_values(
			array_filter(
				self::RBAC_ACTIONS,
				static fn (string $action): bool => is_array($entityAuthorization[$action] ?? null)
			)
		);
	}//end actionListsOf()

	/**
	 * A group list with the admin group appended when it is not in it yet
	 *
	 * @param array $groups The group ids
	 *
	 * @return array The group ids, holding the admin group once
	 */
	private function withAdminGroup(array $groups): array {
		if (in_array(self::ADMIN_GROUP_ID, $groups, true) === false) {
			$groups[] = self::ADMIN_GROUP_ID;
		}

		return $groups;
	}//end withAdminGroup()

	/**
	 * Resolve an organisation through its merge chain
	 *
	 * A merge is recorded on the row that was merged AWAY, so a UUID held
	 * anywhere outside the mapper — a user's stored active organisation, a
	 * membership list, a federation peer's reference — can name an organisation
	 * that no longer owns anything. The resolver is bounded and cycle-guarded
	 * and never fails open; if the survivor cannot be loaded this returns the
	 * organisation it was handed, which is a real row.
	 *
	 * @param Organisation $organisation The (possibly merged-away) organisation.
	 *
	 * @return Organisation The surviving organisation, or the input if unresolvable.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/tasks.md#3-merge-resolution
	 */
	private function followMerge(Organisation $organisation): Organisation {
		// The overwhelming majority of rows were never merged, and those need no
		// walk at all: the flag lives on the row that was merged AWAY.
		if ($organisation->isMerged() === false) {
			return $organisation;
		}

		$uuid = (string) $organisation->getUuid();
		if ($uuid === '') {
			return $organisation;
		}

		try {
			return $this->organisationMapper->findByUuidFollowingMerge(uuid: $uuid);
		} catch (Exception $e) {
			// An unresolvable survivor is a data defect, not a reason to hand
			// the caller nothing: the row we already have is real.
			$this->logUnresolvedMerge(uuid: $uuid, error: $e);
			return $organisation;
		}
	}//end followMerge()

	/**
	 * Log a merged-away organisation whose survivor could not be loaded.
	 *
	 * @param string    $uuid  The merged-away organisation's UUID.
	 * @param Exception $error Why the survivor could not be loaded.
	 *
	 * @return void
	 */
	private function logUnresolvedMerge(string $uuid, Exception $error): void {
		$this->platform->logger->warning(
			message: '[OrganisationService] Could not resolve merge target; keeping the organisation as stored',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'organisationUuid' => $uuid,
				'error' => $error->getMessage(),
			]
		);
	}//end logUnresolvedMerge()

	/**
	 * Write a followed merge back into the user's stored active organisation
	 *
	 * Following the merge on every read is correct but leaves the dead UUID in
	 * config forever, so every later read pays the walk. Persisting the survivor
	 * once makes the walk a one-off per user per merge.
	 *
	 * @param string                          $userId The user whose setting is being corrected.
	 * @param array{from: string, to: string} $merge  The UUID currently in user config (`from`) and the
	 *                                                UUID of the organisation the merge resolved to (`to`).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/tasks.md#3-merge-resolution
	 */
	private function persistFollowedMerge(string $userId, array $merge): void {
		$storedUuid   = $merge['from'];
		$survivorUuid = $merge['to'];
		if ($survivorUuid === '' || $survivorUuid === $storedUuid) {
			return;
		}

		$this->storeActiveOrganisationUuid(userId: $userId, organisationUuid: $survivorUuid);

		$this->platform->logger->info(
			message: '[OrganisationService] Active organisation followed a merge',
			context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId, 'from' => $storedUuid, 'to' => $survivorUuid]
		);
	}//end persistFollowedMerge()

	/**
	 * Fetch active organisation from database (cache miss fallback)
	 *
	 * The stored active organisation wins while the user is still a member; otherwise the
	 * oldest of the user's organisations becomes active, and a user without organisations
	 * joins the default organisation.
	 *
	 * @param string $userId The user ID to fetch active organisation for.
	 * @param array|null $preloadedOrgs Pre-loaded organisations to avoid extra queries.
	 *
	 * @return Organisation|null The active organisation or null
	 */
	private function fetchActiveOrganisationFromDatabase(string $userId, ?array $preloadedOrgs = null): ?Organisation {
		$stored = $this->findStoredActiveOrganisation(userId: $userId);
		if ($stored !== null) {
			return $stored;
		}

		$organisations = $preloadedOrgs ?? $this->getUserOrganisations();
		if (empty($organisations) === false) {
			return $this->activateOldestOrganisation(userId: $userId, organisations: $organisations);
		}

		return $this->activateDefaultOrganisation(userId: $userId);
	}//end fetchActiveOrganisationFromDatabase()

	/**
	 * The active organisation stored in user config, when it exists and the user is a member.
	 *
	 * A stored organisation that is gone, or that the user is no longer a member of, is
	 * cleared from config and cache.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return Organisation|null The stored active organisation, or null.
	 */
	private function findStoredActiveOrganisation(string $userId): ?Organisation {
		$activeUuid = $this->platform->config->getUserValue($userId, self::APP_NAME, self::CONFIG_ACTIVE_ORGANISATION, '');
		if ($activeUuid === '') {
			return null;
		}

		$reason = $this->storedMembershipOrReason(userId: $userId, activeUuid: $activeUuid);
		if ($reason instanceof Organisation === true) {
			return $reason;
		}

		$this->dropStoredActiveOrganisation(reason: $reason, context: ['userId' => $userId, 'organisationUuid' => $activeUuid]);
		return null;
	}//end findStoredActiveOrganisation()

	/**
	 * Clear a stored active organisation the user may no longer use, and log why.
	 *
	 * @param string                                          $reason  Why it is cleared, as the log names it.
	 * @param array{userId: string, organisationUuid: string} $context The user and the stored organisation.
	 *
	 * @return void
	 */
	private function dropStoredActiveOrganisation(string $reason, array $context): void {
		$this->forgetStoredActiveOrganisation(userId: $context['userId']);
		$this->platform->logger->debug(
			message: "[OrganisationService] Cleared {$reason} active organisation",
			context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $context['userId'], 'organisationUuid' => $context['organisationUuid']]
		);
	}//end dropStoredActiveOrganisation()

	/**
	 * Clear a stored active organisation the user may no longer use, from config and cache.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return void
	 */
	private function forgetStoredActiveOrganisation(string $userId): void {
		$this->platform->config->deleteUserValue($userId, self::APP_NAME, self::CONFIG_ACTIVE_ORGANISATION);
		$this->clearActiveOrganisationCache(userId: $userId);
	}//end forgetStoredActiveOrganisation()

	/**
	 * The stored organisation, followed through merges, when the user is a member of it; otherwise why not.
	 *
	 * @param string $userId     The user ID.
	 * @param string $activeUuid The UUID stored in user config.
	 *
	 * @return Organisation|string The organisation, or 'invalid' (not a member) or 'non-existent'.
	 */
	private function storedMembershipOrReason(string $userId, string $activeUuid): Organisation|string {
		try {
			// Follow the merge chain BEFORE the UUID is used as a scope. A
			// merged-away organisation no longer owns its data, so using the
			// stored UUID literally would run every scoped query for this
			// user under a tenant boundary that no longer applies.
			$organisation = $this->followMerge(organisation: $this->organisationMapper->findByUuid($activeUuid));
		} catch (DoesNotExistException $e) {
			return 'non-existent';
		}

		// Membership of the SURVIVOR: a user the merge did not carry over
		// falls through to their own organisation list, which fails closed.
		if ($organisation->hasUser($userId) === false) {
			return 'invalid';
		}

		$this->persistFollowedMerge(userId: $userId, merge: ['from' => $activeUuid, 'to' => (string) $organisation->getUuid()]);
		return $organisation;
	}//end storedMembershipOrReason()

	/**
	 * Make the oldest of the user's organisations active and store it in user config.
	 *
	 * @param string         $userId        The user ID.
	 * @param Organisation[] $organisations The user's organisations, not empty.
	 *
	 * @return Organisation The organisation made active.
	 */
	private function activateOldestOrganisation(string $userId, array $organisations): Organisation {
		usort(
			$organisations,
			function ($a, $b) {
				return $a->getCreated() <=> $b->getCreated();
			}
		);

		// The user's membership list can still name a merged-away
		// organisation, so the auto-pick resolves too — otherwise the very
		// first login after a merge writes the dead UUID back into config.
		$oldestOrg = $this->followMerge(organisation: $organisations[0]);
		$this->storeActiveOrganisationUuid(userId: $userId, organisationUuid: $oldestOrg->getUuid());

		$this->platform->logger->info(
			message: '[OrganisationService] Auto-set active organisation to oldest',
			context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId] + self::organisationFields(organisation: $oldestOrg)
		);

		return $oldestOrg;
	}//end activateOldestOrganisation()

	/**
	 * Make the default organisation active for a user without organisations, adding the user to it.
	 *
	 * This ensures all users always have at least one organisation.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return Organisation|null The default organisation, or null when it could not be set.
	 */
	private function activateDefaultOrganisation(string $userId): ?Organisation {
		try {
			return $this->joinAndActivateDefaultOrganisation(userId: $userId);
		} catch (Exception $e) {
			$this->platform->logger->error(
				message: '[OrganisationService] Failed to set default organisation for user',
				context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId, 'error' => $e->getMessage()]
			);
			return null;
		}//end try
	}//end activateDefaultOrganisation()

	/**
	 * Make the default organisation the user's active one, joining it first.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return Organisation The default organisation.
	 *
	 * @throws Exception When the default organisation cannot be ensured or joined.
	 */
	private function joinAndActivateDefaultOrganisation(string $userId): Organisation {
		$defaultOrg = $this->ensureDefaultOrganisation();
		$this->joinDefaultOrganisation(defaultOrg: $defaultOrg, userId: $userId);
		$this->storeActiveOrganisationUuid(userId: $userId, organisationUuid: $defaultOrg->getUuid());
		$this->platform->logger->info(
			message: '[OrganisationService] Auto-set active organisation to default',
			context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId] + self::organisationFields(organisation: $defaultOrg)
		);

		return $defaultOrg;
	}//end joinAndActivateDefaultOrganisation()

	/**
	 * Add the user to the default organisation when not yet a member.
	 *
	 * @param Organisation $defaultOrg The default organisation.
	 * @param string       $userId     The user ID.
	 *
	 * @return void
	 */
	private function joinDefaultOrganisation(Organisation $defaultOrg, string $userId): void {
		if ($defaultOrg->hasUser($userId) === true) {
			return;
		}

		$defaultOrg->setUsers(array_merge($defaultOrg->getUsers() ?? [], [$userId]));
		$this->organisationMapper->update($defaultOrg);
		$this->platform->logger->info(
			message: '[OrganisationService] Added user to default organisation',
			context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId] + self::organisationFields(organisation: $defaultOrg)
		);
	}//end joinDefaultOrganisation()

	/**
	 * The organisation's UUID and name, as log context.
	 *
	 * @param Organisation $organisation The organisation.
	 *
	 * @return array{organisationUuid: string|null, organisationName: string|null}
	 */
	private static function organisationFields(Organisation $organisation): array {
		return ['organisationUuid' => $organisation->getUuid(), 'organisationName' => $organisation->getName()];
	}//end organisationFields()

	/**
	 * Cache active organisation in session for performance
	 *
	 * @param Organisation $organisation The organisation to cache
	 * @param string $userId The user ID to cache for
	 *
	 * @return void
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	private function cacheActiveOrganisation(Organisation $organisation, string $userId): void {
		$this->activeOrganisations[$userId] = [$organisation, time()];

		// Only a session that is the user's own login carries the copy. A request
		// that acts for a user without logging in (an API consumer's token) has a
		// session nobody reads again; writing to it made Nextcloud store a new
		// session on every such request.
		if ($this->sessionIsLoginOf(userId: $userId) === false) {
			return;
		}

		$this->users->session->set(self::SESSION_ACTIVE_ORGANISATION . '_' . $userId, $this->sessionCopy(organisation: $organisation));
		$this->users->session->set(self::SESSION_ACTIVE_ORGANISATION_TIMESTAMP . '_' . $userId, time());

		$this->platform->logger->debug(
			message: '[OrganisationService] Cached active organisation in session',
			context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId] + self::organisationFields(organisation: $organisation)
		);
	}//end cacheActiveOrganisation()

	/**
	 * Whether the session is the given user's own login (Nextcloud keeps the user id in it).
	 *
	 * @param string $userId The user.
	 *
	 * @return bool True when the session belongs to that user's login.
	 */
	private function sessionIsLoginOf(string $userId): bool {
		try {
			return $this->users->session->get('user_id') === $userId;
		} catch (\Throwable $e) {
			return false;
		}
	}//end sessionIsLoginOf()

	/**
	 * The session copy of an organisation: plain values, timestamps as ISO strings.
	 *
	 * @param Organisation $organisation The organisation.
	 *
	 * @return array<string, mixed> The copy.
	 */
	private function sessionCopy(Organisation $organisation): array {
		return [
			'id' => $organisation->getId(),
			'uuid' => $organisation->getUuid(),
			'name' => $organisation->getName(),
			'description' => $organisation->getDescription(),
			'owner' => $organisation->getOwner(),
			'users' => $organisation->getUsers(),
			'created' => $this->formatCreatedDate(organisation: $organisation),
			'updated' => $this->formatUpdatedDate(organisation: $organisation),
		];
	}//end sessionCopy()

	/**
	 * Reconstruct Organisation object from cached data
	 *
	 * @param array $cachedData The cached organisation data
	 *
	 * @return Organisation The reconstructed organisation object
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	private function reconstructOrganisationFromCache(array $cachedData): Organisation {
		$organisation = new Organisation();

		// Set all properties from cached data.
		foreach (self::CACHED_ORGANISATION_SETTERS as $key => $setter) {
			if (($cachedData[$key] ?? null) !== null) {
				$organisation->$setter($cachedData[$key]);
			}
		}

		$this->restoreCachedTimestamps(organisation: $organisation, cachedData: $cachedData);

		return $organisation;
	}//end reconstructOrganisationFromCache()

	/**
	 * Set the created and updated timestamps of a reconstructed organisation.
	 *
	 * @param Organisation $organisation The organisation being reconstructed.
	 * @param array        $cachedData   The cached organisation data.
	 *
	 * @return void
	 */
	private function restoreCachedTimestamps(Organisation $organisation, array $cachedData): void {
		$created = $this->cachedDateTime(value: $cachedData['created'] ?? null);
		if ($created !== null) {
			$organisation->setCreated($created);
		}

		$updated = $this->cachedDateTime(value: $cachedData['updated'] ?? null);
		if ($updated !== null) {
			$organisation->setUpdated($updated);
		}
	}//end restoreCachedTimestamps()

	/**
	 * A cached timestamp as a DateTime: a string is parsed, a DateTime kept, anything else dropped.
	 *
	 * @param mixed $value The cached value.
	 *
	 * @return DateTime|null The timestamp, or null when there is none to set.
	 */
	private function cachedDateTime(mixed $value): ?DateTime {
		// Convert string back to DateTime if needed.
		if (is_string($value) === true) {
			return new DateTime($value);
		}

		if ($value instanceof DateTime) {
			return $value;
		}

		return null;
	}//end cachedDateTime()

	/**
	 * Clear active organisation cache for a specific user
	 *
	 * @param string $userId The user ID to clear cache for
	 *
	 * @return void
	 */
	private function clearActiveOrganisationCache(string $userId): void {
		$cacheKey = self::SESSION_ACTIVE_ORGANISATION . '_' . $userId;
		$timestampKey = self::SESSION_ACTIVE_ORGANISATION_TIMESTAMP . '_' . $userId;

		unset($this->activeOrganisations[$userId]);
		$this->users->session->remove($cacheKey);
		$this->users->session->remove($timestampKey);

		$this->platform->logger->debug(
			message: '[OrganisationService] Cleared active organisation cache',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'userId' => $userId,
			]
		);
	}//end clearActiveOrganisationCache()

	/**
	 * Get the organisation UUID to use for creating new entities
	 * Uses the active organisation or falls back to default
	 *
	 * @return null|string The organisation UUID to use
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function getOrganisationForNewEntity(): ?string {
		// One debug line, recording the OUTCOME and which branch produced it.
		// This runs on every object save, and used to emit four info lines to
		// answer a single question — "called", "found", "no active org",
		// "got default". Entry traces like those describe the code rather than
		// the system: they say a function was entered, which the next line
		// already implies, and at info they crowd out the events an operator is
		// actually scanning for.
		$activeOrg = $this->getActiveOrganisation();

		if ($activeOrg !== null) {
			return $this->assignedTo(uuid: $activeOrg->getUuid(), outcome: 'New entity assigned to active organisation ');
		}

		return $this->assignedTo(
			uuid: $this->ensureDefaultOrganisation()->getUuid(),
			outcome: 'No active organisation; new entity assigned to default '
		);
	}//end getOrganisationForNewEntity()

	/**
	 * Log, at debug, which organisation a new entity was given, and return it.
	 *
	 * @param string $uuid    The organisation's uuid.
	 * @param string $outcome The outcome, the uuid follows it.
	 *
	 * @return string The uuid.
	 */
	private function assignedTo(string $uuid, string $outcome): string {
		$this->platform->logger->debug(
			message: '[OrganisationService] ' . $outcome . $uuid,
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return $uuid;
	}//end assignedTo()

	/**
	 * Get the default organisation UUID from config
	 *
	 * @return null|string The UUID of the default organisation, or null if not set
	 *
	 * @spec exclude Trivial app-config getter for the defaultOrganisation key; no business logic.
	 */
	#[\Override]
	public function getDefaultOrganisationId(): ?string {
		$defaultOrgId = $this->platform->appConfig->getValueString('openregister', 'defaultOrganisation', '');
		if ($defaultOrgId !== '') {
			return $defaultOrgId;
		}

		return null;
	}//end getDefaultOrganisationId()

	/**
	 * Get the system identifier used as `_owner` for writes without an active
	 * user session (cron jobs, background workers, internal service calls).
	 *
	 * Reads `openregister.systemUserId` from app-config; falls back to
	 * {@see self::SYSTEM_USER_ID_DEFAULT} when the key is unset or empty.
	 *
	 * The default identifier (`__system__`) cannot collide with a real user
	 * because Nextcloud's user-ID validator rejects identifiers starting with
	 * a double-underscore.
	 *
	 * @return string The system identifier (never empty).
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function getSystemUserId(): string {
		$configured = $this->platform->appConfig->getValueString(
			self::APP_NAME,
			self::CONFIG_SYSTEM_USER_ID,
			''
		);

		if ($configured !== '') {
			return $configured;
		}

		return self::SYSTEM_USER_ID_DEFAULT;
	}//end getSystemUserId()

	/**
	 * Get the Nextcloud groups (beyond `admin`) that are allowed to read
	 * system-owned rows.
	 *
	 * Reads `openregister.systemReaderGroups` from app-config as a
	 * comma-separated string, trims each entry, and drops empties. Returns
	 * an empty array when the key is unset.
	 *
	 * @return string[] Normalised list of group IDs (may be empty).
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function getSystemReaderGroups(): array {
		$configured = $this->platform->appConfig->getValueString(self::APP_NAME, self::CONFIG_SYSTEM_READER_GROUPS, '');
		if ($configured === '') {
			return [];
		}

		$trimmed = array_map('trim', explode(',', $configured));
		return array_values(
			array_filter(
				$trimmed,
				static function (string $group): bool {
					return $group !== '';
				}
			)
		);
	}//end getSystemReaderGroups()

	/**
	 * Format created date for JSON serialization
	 *
	 * @param Organisation $organisation Organisation object
	 *
	 * @return string|null Formatted date or null
	 */
	private function formatCreatedDate(Organisation $organisation): ?string {
		$created = $organisation->getCreated();
		if ($created !== null) {
			return $created->format('Y-m-d H:i:s');
		}

		return null;
	}//end formatCreatedDate()

	/**
	 * Format updated date for JSON serialization
	 *
	 * @param Organisation $organisation Organisation object
	 *
	 * @return string|null Formatted date or null
	 */
	private function formatUpdatedDate(Organisation $organisation): ?string {
		$updated = $organisation->getUpdated();
		if ($updated !== null) {
			return $updated->format('Y-m-d H:i:s');
		}

		return null;
	}//end formatUpdatedDate()

	/**
	 * Set the default organisation UUID in config
	 *
	 * @param string $uuid The UUID of the organisation to set as default
	 *
	 * @return void
	 *
	 * @spec exclude Trivial app-config setter + cache bust; no business logic.
	 */
	#[\Override]
	public function setDefaultOrganisationId(string $uuid): void {
		$this->platform->appConfig->setValueString('openregister', 'defaultOrganisation', $uuid);
		$this->clearDefaultOrganisationCache();
	}//end setDefaultOrganisationId()

	/**
	 * Get UUIDs of active organisation and all its parent organisations
	 *
	 * This method returns an array of organisation UUIDs that the current user
	 * can access based on their active organisation and the parent hierarchy.
	 * Children can view resources from their parents, recursively up the hierarchy.
	 *
	 * Example hierarchy:
	 * - VNG (root)
	 * - Amsterdam (parent: VNG)
	 * - Noord (parent: Amsterdam)
	 *
	 * When Noord is active, returns: [Noord-UUID, Amsterdam-UUID, VNG-UUID]
	 *
	 * This is used by MultiTenancyTrait for filtering queries to include parent resources.
	 *
	 * @return (mixed|null|string)[]
	 *
	 * @psalm-return list{0?: null|string,...}
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function getUserActiveOrganisations(): array {
		$activeOrg = $this->getActiveOrganisation();

		if ($activeOrg === null) {
			$this->platform->logger->debug(
				message: '[OrganisationService] No active organisation found for user',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}

		return $this->withParentChain(activeOrg: $activeOrg);
	}//end getUserActiveOrganisations()

	/**
	 * The active organisation's UUID followed by every parent's, nearest first.
	 *
	 * @param Organisation $activeOrg The active organisation.
	 *
	 * @return list<string|null>
	 */
	private function withParentChain(Organisation $activeOrg): array {
		// Get all parent organisations recursively.
		$parents = $this->organisationMapper->findParentChain($activeOrg->getUuid());

		// Start with the active organisation UUID, then the parent UUIDs.
		$orgUuids = array_merge([$activeOrg->getUuid()], $parents);

		$this->platform->logger->debug(
			message: '[OrganisationService] Retrieved active organisations (including parents)',
			context: ['file' => __FILE__, 'line' => __LINE__] + self::parentChainContext(activeOrg: $activeOrg, orgUuids: $orgUuids)
		);

		return $orgUuids;
	}//end withParentChain()

	/**
	 * The log context of a parent chain read: the active organisation first in $orgUuids, then its parents.
	 *
	 * @param Organisation      $activeOrg The active organisation.
	 * @param array<int,string> $orgUuids  The active organisation's uuid followed by its parents' uuids.
	 *
	 * @return array<string, mixed> The context.
	 */
	private static function parentChainContext(Organisation $activeOrg, array $orgUuids): array {
		return [
			'activeOrg' => $activeOrg->getUuid(),
			'activeOrgName' => $activeOrg->getName(),
			'parents' => array_slice($orgUuids, 1),
			'totalOrganisations' => count($orgUuids),
			'allUuids' => $orgUuids,
		];
	}//end parentChainContext()
}//end class
