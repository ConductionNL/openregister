<?php

/**
 * OpenRegister SemanticProviderViewer
 *
 * What the semantic provider catalogue knows about its caller: the provider
 * list cached for them, and whether an app is enabled for them or installed.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUserSession;
use Throwable;

/**
 * The caller's cached provider list and the state of an app for them.
 *
 * The list is RBAC-scoped, so it is cached per user. Without a distributed
 * cache nothing is cached and the catalogue builds the list every time.
 *
 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
 */
final class SemanticProviderViewer {

	/**
	 * The cache, or null when none could be created.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Constructor.
	 *
	 * @param IAppManager   $appManager   Decides whether a provider's app is usable.
	 * @param IUserSession  $userSession  Keys the cache by user (the schema list is RBAC-scoped).
	 * @param ICacheFactory $cacheFactory Creates the distributed cache.
	 *
	 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly IUserSession $userSession,
		ICacheFactory $cacheFactory,
	) {
		try {
			$this->cache = $cacheFactory->createDistributed(SemanticProviderCatalogue::CACHE_PREFIX);
		} catch (Throwable) {
			$this->cache = null;
		}
	}//end __construct()

	/**
	 * Whether there is a cache at all.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
	 */
	public function caches(): bool {
		return $this->cache !== null;
	}//end caches()

	/**
	 * The list cached for the caller, or null when none is.
	 *
	 * @return array<mixed>|null
	 *
	 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
	 */
	public function cached(): ?array {
		$cached = $this->cache?->get($this->cacheKey());
		if (is_array($cached) === true) {
			return $cached;
		}

		return null;
	}//end cached()

	/**
	 * Cache the list for the caller.
	 *
	 * @param list<array<string, mixed>> $rows The list.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
	 */
	public function remember(array $rows): void {
		$this->cache?->set($this->cacheKey(), $rows, SemanticProviderCatalogue::TTL);
	}//end remember()

	/**
	 * Drop every cached list, for all users.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
	 */
	public function forget(): void {
		$this->cache?->clear();
	}//end forget()

	/**
	 * Whether an app is enabled for the caller.
	 *
	 * @param string $appId The app id.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
	 */
	public function appEnabled(string $appId): bool {
		return $this->appManager->isEnabledForUser($appId) === true;
	}//end appEnabled()

	/**
	 * Whether an app is installed.
	 *
	 * @param string $appId The app id.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
	 */
	public function appInstalled(string $appId): bool {
		return $this->appManager->isInstalled($appId) === true;
	}//end appInstalled()

	/**
	 * The cache key for the caller.
	 *
	 * @return string
	 */
	private function cacheKey(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return 'providers:';
		}

		return 'providers:'.$user->getUID();
	}//end cacheKey()
}//end class
