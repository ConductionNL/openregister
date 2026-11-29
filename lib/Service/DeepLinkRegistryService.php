<?php

/**
 * OpenRegister DeepLinkRegistryService
 *
 * Registry service for deep link registrations from consuming apps.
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
 *
 * @spec openspec/specs/deep-link-registry/spec.md#requirement-deep-link-registry-shall-resolve-urls-for-unified-search-results
 * @spec openspec/specs/deep-link-registry/spec.md#requirement-notification-deep-links-shall-use-the-deep-link-registry
 * @spec openspec/specs/deep-link-registry/spec.md
 * @spec openspec/specs/deep-link-registry/spec.md
 * @spec openspec/specs/deep-link-registry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Dto\DeepLinkRegistration;
use OCA\OpenRegister\Event\DeepLinkRegistrationEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Registry service for deep link registrations from consuming apps.
 *
 * Consuming apps (Procest, Pipelinq, etc.) register URL templates per
 * (register, schema) pair. The search provider uses this to link results
 * to the owning app instead of OpenRegister's generic object view.
 *
 * Registrations are in-memory only (static array) and populated fresh
 * on each request via app boot cycles.
 */
class DeepLinkRegistryService implements DeepLinkRegistryServiceInterface, AppDeepLinksInterface {

	/**
	 * In-memory registry keyed by "registerSlug::schemaSlug".
	 *
	 * @var array<string, DeepLinkRegistration>
	 */
	private static array $registrations = [];

	/*
	 * There are no $registerSlugMap / $schemaSlugMap properties: the forward
	 * slug→ID direction was declared and reset but never populated or read, so
	 * both were permanently null. Only the reverse ID→slug maps below are used
	 * (by ensureIdMaps() and resolveDeepLink()).
	 */

	/**
	 * Cached reverse map: ID→slug for registers.
	 *
	 * @var array<int, string>|null
	 */
	private static ?array $registerIdMap = null;

	/**
	 * Cached reverse map: ID→slug for schemas.
	 *
	 * @var array<int, string>|null
	 */
	private static ?array $schemaIdMap = null;

	/**
	 * Whether this process already asked the apps for their deep links.
	 *
	 * @var boolean
	 */
	private static bool $appsAsked = false;

	/**
	 * Constructor for DeepLinkRegistryService.
	 *
	 * Uses ContainerInterface instead of direct mapper injection to avoid
	 * circular DI resolution during app bootstrap (RegisterMapper ↔ MagicMapper).
	 *
	 * @param ContainerInterface $container The DI container for lazy mapper resolution
	 * @param LoggerInterface $logger The logger
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Add a deep link registration for its (register, schema) combination.
	 *
	 * The first registration for a combination wins; a later one is ignored.
	 * A registration without an icon gets `icon-{appId}`.
	 *
	 * @param DeepLinkRegistration $registration The app, slugs, URL template, icon and label.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md
	 */
	public function add(DeepLinkRegistration $registration): void {
		$this->store(registration: $this->withEffectiveIcon(registration: $registration));
	}//end add()

	/**
	 * The registration, with `icon-{appId}` as its icon when it names none.
	 *
	 * @param DeepLinkRegistration $registration The registration as the app gave it.
	 *
	 * @return DeepLinkRegistration The registration to store.
	 *
	 * @spec openspec/changes/flow-task-search-provider/specs/unified-search-provider/spec.md#requirement-a-flow-task-search-result-names-the-task-and-opens-it
	 */
	private function withEffectiveIcon(DeepLinkRegistration $registration): DeepLinkRegistration {
		if ($registration->icon !== '') {
			return $registration;
		}

		$withIcon = new DeepLinkRegistration(
			appId: $registration->appId,
			registerSlug: $registration->registerSlug,
			schemaSlug: $registration->schemaSlug,
			urlTemplate: $registration->urlTemplate,
			icon: $this->effectiveIcon(appId: $registration->appId, icon: ''),
			displayName: $registration->displayName,
			taskUrlTemplate: $registration->taskUrlTemplate
		);

		return $withIcon->withFileUrlTemplate(fileUrlTemplate: $registration->fileUrlTemplate());
	}//end withEffectiveIcon()

	/**
	 * Keep a registration unless its (register, schema) pair is claimed already: first registration wins.
	 *
	 * @param DeepLinkRegistration $registration The registration, with its effective icon.
	 *
	 * @return void
	 */
	private function store(DeepLinkRegistration $registration): void {
		$key = $registration->registerSlug . '::' . $registration->schemaSlug;

		if (isset(self::$registrations[$key]) === true) {
			$this->logDuplicate(registration: $registration, key: $key);
			return;
		}

		self::$registrations[$key] = $registration;

		$this->logRegistered(registration: $registration, key: $key);
	}//end store()

	/**
	 * Log a registration ignored because another app already claimed its register and schema.
	 *
	 * @param DeepLinkRegistration $registration The ignored registration.
	 * @param string               $key          Its register::schema key.
	 *
	 * @return void
	 */
	private function logDuplicate(DeepLinkRegistration $registration, string $key): void {
		$this->logger->debug(
			'[DeepLinkRegistry] Ignoring duplicate registration for {key} from {appId} (already claimed by {existing})',
			[
				'key' => $key,
				'appId' => $registration->appId,
				'existing' => self::$registrations[$key]->appId,
			]
		);
	}//end logDuplicate()

	/**
	 * Log a stored registration.
	 *
	 * @param DeepLinkRegistration $registration The registration.
	 * @param string               $key          Its register::schema key.
	 *
	 * @return void
	 */
	private function logRegistered(DeepLinkRegistration $registration, string $key): void {
		$this->logger->debug(
			'[DeepLinkRegistry] Registered deep link for {key} → {appId} ({template})',
			[
				'key' => $key,
				'appId' => $registration->appId,
				'template' => $registration->urlTemplate,
			]
		);
	}//end logRegistered()

	/**
	 * The icon of a registration: the given one, or "icon-{appId}" when none is given.
	 *
	 * @param string $appId The consuming app ID.
	 * @param string $icon  The icon given, or ''.
	 *
	 * @return string
	 */
	private function effectiveIcon(string $appId, string $icon): string {
		if ($icon !== '') {
			return $icon;
		}

		return 'icon-' . $appId;
	}//end effectiveIcon()

	/**
	 * Resolve a deep link registration by register and schema integer IDs.
	 *
	 * @param int $registerId The register database ID
	 * @param int $schemaId The schema database ID
	 *
	 * @return DeepLinkRegistration|null The registration, or null if none exists
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-deep-link-registry-shall-resolve-urls-for-unified-search-results
	 * @spec openspec/specs/deep-link-registry/spec.md
	 */
	public function resolve(int $registerId, int $schemaId): ?DeepLinkRegistration {
		if (empty(self::$registrations) === true) {
			$this->requestRegistrations();
		}

		if (empty(self::$registrations) === true) {
			return null;
		}

		$key = $this->registrationKey(registerId: $registerId, schemaId: $schemaId);
		if ($key === null) {
			return null;
		}

		return self::$registrations[$key] ?? null;
	}//end resolve()

	/**
	 * The `{registerSlug}::{schemaSlug}` key of a register/schema id pair, or null when a slug is unknown.
	 *
	 * @param int $registerId The register database ID.
	 * @param int $schemaId   The schema database ID.
	 *
	 * @return string|null
	 */
	private function registrationKey(int $registerId, int $schemaId): ?string {
		$this->ensureIdMaps();

		$registerSlug = self::$registerIdMap[$registerId] ?? null;
		$schemaSlug = self::$schemaIdMap[$schemaId] ?? null;

		if ($registerSlug === null || $schemaSlug === null) {
			return null;
		}

		return $registerSlug . '::' . $schemaSlug;
	}//end registrationKey()

	/**
	 * Resolve a URL for a search result, falling back to null if no registration exists.
	 *
	 * @param int $registerId The register database ID
	 * @param int $schemaId The schema database ID
	 * @param array $objectData The object data from search results
	 * @param array $contactContext Optional contact context for placeholder resolution
	 *                              Supports: contactId, contactEmail, contactName
	 *
	 * @return string|null The resolved URL, or null to use default
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-deep-link-registry-shall-resolve-urls-for-unified-search-results
	 * @spec openspec/specs/deep-link-registry/spec.md
	 */
	public function resolveUrl(int $registerId, int $schemaId, array $objectData, array $contactContext = []): ?string {
		$registration = $this->resolve(registerId: $registerId, schemaId: $schemaId);
		return $registration?->resolveUrl(objectData: $objectData, contactContext: $contactContext);
	}//end resolveUrl()

	/**
	 * The owning app's own route for a task about an object of this register and schema.
	 *
	 * Null when no app claimed the pair or the app that did registered no task route;
	 * the caller then links OpenRegister's task page.
	 *
	 * @param int                  $registerId The subject's register id.
	 * @param int                  $schemaId   The subject's schema id.
	 * @param array<string, mixed> $taskData   The task row (uuid, objectUuid, registerId, schemaId).
	 *
	 * @return string|null The URL, or null.
	 *
	 * @spec openspec/changes/flow-task-search-provider/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	public function resolveTaskUrl(int $registerId, int $schemaId, array $taskData): ?string {
		$registration = $this->resolve(registerId: $registerId, schemaId: $schemaId);
		return $registration?->resolveTaskUrl(taskData: $taskData);
	}//end resolveTaskUrl()

	/**
	 * The owning app's own route for a file attached to an object of this register and schema.
	 *
	 * Null when no app claimed the pair or the app that did registered no file route;
	 * the caller then links the object the file is attached to.
	 *
	 * @param int                  $registerId The object's register id.
	 * @param int                  $schemaId   The object's schema id.
	 * @param array<string, mixed> $fileData   The file hit (fileId, objectUuid, register, schema).
	 *
	 * @return string|null The URL, or null.
	 *
	 * @spec openspec/changes/file-hits-open-in-their-app/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	public function resolveFileUrl(int $registerId, int $schemaId, array $fileData): ?string {
		$registration = $this->resolve(registerId: $registerId, schemaId: $schemaId);
		return $registration?->resolveFileUrl(fileData: $fileData);
	}//end resolveFileUrl()

	/**
	 * Get the icon for a registered deep link, or null if no registration.
	 *
	 * @param int $registerId The register database ID
	 * @param int $schemaId The schema database ID
	 *
	 * @return string|null The icon identifier, or null
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-deep-link-registry-shall-resolve-urls-for-unified-search-results
	 * @spec openspec/specs/deep-link-registry/spec.md
	 */
	public function resolveIcon(int $registerId, int $schemaId): ?string {
		$registration = $this->resolve(registerId: $registerId, schemaId: $schemaId);
		return $registration?->icon;
	}//end resolveIcon()

	/**
	 * Resolve the display name for a registered (register, schema) pair.
	 *
	 * Returns the registration's explicit `displayName` when set, falling
	 * back to its `appId` for a claimed pair, and `null` for an unclaimed
	 * pair. Used by the unified search provider to label results per owning
	 * app.
	 *
	 * @param int $registerId The register database ID
	 * @param int $schemaId The schema database ID
	 *
	 * @return string|null The display name, the app id, or null if unclaimed
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md
	 */
	public function resolveDisplayName(int $registerId, int $schemaId): ?string {
		$registration = $this->resolve(registerId: $registerId, schemaId: $schemaId);
		if ($registration === null) {
			return null;
		}

		if ($registration->displayName !== null && $registration->displayName !== '') {
			return $registration->displayName;
		}

		return $registration->appId;
	}//end resolveDisplayName()

	/**
	 * Every registration, one per claimed (register, schema) combination.
	 *
	 * Like resolve(), a process that never booted OpenRegister asks the apps
	 * for their registrations first.
	 *
	 * @return array<int,DeepLinkRegistration> The registrations, in the order they were added.
	 *
	 * @spec openspec/changes/platform-comments-entity/tasks.md#task-1.1
	 */
	public function registrations(): array {
		if (empty(self::$registrations) === true) {
			$this->requestRegistrations();
		}

		return array_values(self::$registrations);

	}//end registrations()

	/**
	 * The app that claimed a register and schema.
	 *
	 * @param int $registerId The register's id.
	 * @param int $schemaId   The schema's id.
	 *
	 * @return string|null The claiming app's id, or null when no app claimed the pair.
	 *
	 * @spec openspec/changes/platform-comments-entity/tasks.md#task-1.2
	 */
	public function resolveAppId(int $registerId, int $schemaId): ?string {
		return $this->resolve(registerId: $registerId, schemaId: $schemaId)?->appId;

	}//end resolveAppId()

	/**
	 * Ask the apps for their deep links, once per process.
	 *
	 * The first read of an empty registry (resolve(), registrations(),
	 * hasRegistrations()) calls this, so the apps are asked only in a process
	 * that needs a deep link, in a request and a background job alike.
	 *
	 * @param IEventDispatcher|null $dispatcher The dispatcher, or null to take it from the container.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/notification-links-in-releases-and-case-insensitive-order/specs/deep-link-registry/spec.md#requirement-the-registry-must-fill-itself-in-a-process-that-never-booted-openregister
	 */
	public function requestRegistrations(?IEventDispatcher $dispatcher = null): void {
		if (self::$appsAsked === true) {
			return;
		}

		self::$appsAsked = true;

		$this->dispatchRegistrationEvent(dispatcher: $dispatcher);
	}//end requestRegistrations()

	/**
	 * Ask the apps for their deep links; a failure is logged, not thrown.
	 *
	 * @param IEventDispatcher|null $dispatcher The dispatcher, or null to take the container's.
	 *
	 * @return void
	 */
	private function dispatchRegistrationEvent(?IEventDispatcher $dispatcher): void {
		try {
			$dispatcher ??= $this->containerDispatcher();
			if ($dispatcher === null) {
				return;
			}

			$dispatcher->dispatchTyped(new DeepLinkRegistrationEvent(registry: $this));
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[DeepLinkRegistry] Asking the apps for their deep links failed: {error}',
				['error' => $e->getMessage()]
			);
		}
	}//end dispatchRegistrationEvent()

	/**
	 * The event dispatcher from the app container, or null when it serves something else.
	 *
	 * @return IEventDispatcher|null
	 */
	private function containerDispatcher(): ?IEventDispatcher {
		$candidate = $this->container->get(IEventDispatcher::class);
		if ($candidate instanceof IEventDispatcher === false) {
			return null;
		}

		return $candidate;
	}//end containerDispatcher()

	/**
	 * Lazily build the ID↔slug maps from database.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-notification-deep-links-shall-use-the-deep-link-registry
	 */
	private function ensureIdMaps(): void {
		if (self::$registerIdMap !== null) {
			return;
		}

		self::$registerIdMap = [];
		self::$schemaIdMap = [];

		$this->fillSlugMap(map: self::$registerIdMap, plural: 'registers');
		$this->fillSlugMap(map: self::$schemaIdMap, plural: 'schemas');
	}//end ensureIdMaps()

	/**
	 * Fill an ID→slug map with every register or schema that has a slug, read without RBAC or multitenancy.
	 *
	 * A failed read is logged as a warning; the rows read before it stay in the map.
	 *
	 * @param array<int, string> $map    The map, filled in place.
	 * @param string             $plural 'registers' or 'schemas'.
	 *
	 * @return void
	 */
	private function fillSlugMap(array &$map, string $plural): void {
		try {
			foreach ($this->rowsOf(plural: $plural) as $entity) {
				$this->addSlug(map: $map, entity: $entity);
			}
		} catch (\Exception $e) {
			$this->logger->warning(
				'[DeepLinkRegistry] Failed to load ' . $plural . ' for slug resolution: {error}',
				['error' => $e->getMessage()]
			);
		}
	}//end fillSlugMap()

	/**
	 * Every register, or every schema, without RBAC or multitenancy.
	 *
	 * @param string $plural 'registers' or 'schemas'.
	 *
	 * @return array<int, Register|Schema>
	 */
	private function rowsOf(string $plural): array {
		if ($plural === 'registers') {
			return $this->container->get(RegisterMapperInterface::class)->findAll(
				_rbac: false,
				_multitenancy: false
			);
		}

		return $this->container->get(SchemaMapperInterface::class)->findAll(
			_rbac: false,
			_multitenancy: false
		);
	}//end rowsOf()

	/**
	 * Add a register or schema to an ID→slug map when it has a non-empty slug.
	 *
	 * @param array<int, string> $map    The map, extended in place.
	 * @param Register|Schema    $entity The row.
	 *
	 * @return void
	 */
	private function addSlug(array &$map, Register|Schema $entity): void {
		$slug = $entity->getSlug();
		$id = $entity->getId();
		if ($slug !== null && $slug !== '') {
			$map[$id] = $slug;
		}
	}//end addSlug()

	/**
	 * Check whether any registrations exist.
	 *
	 * @return bool True if at least one deep link is registered
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-notification-deep-links-shall-use-the-deep-link-registry
	 */
	public function hasRegistrations(): bool {
		if (empty(self::$registrations) === true) {
			$this->requestRegistrations();
		}

		return empty(self::$registrations) === false;
	}//end hasRegistrations()

	/**
	 * Reset all registrations. Used for testing only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-notification-deep-links-shall-use-the-deep-link-registry
	 */
	public static function reset(): void {
		self::$registrations = [];
		self::$registerIdMap = null;
		self::$schemaIdMap = null;
		self::$appsAsked = false;
	}//end reset()
}//end class
