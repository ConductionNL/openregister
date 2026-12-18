<?php

/**
 * OpenRegister AppHost — Generic Deep-Link Registration Listener
 *
 * Engine-owned generalisation of the per-app `DeepLinkRegistrationListener`.
 * Instead of hardcoding deep-link patterns in PHP, it reads them declaratively
 * from the leaf app's `src/manifest.json` `deepLinks` block and registers each
 * with OpenRegister's unified-search provider on the
 * {@see DeepLinkRegistrationEvent}.
 *
 * Expected manifest shape (all entries optional; missing block = no-op):
 *   "deepLinks": [
 *     {
 *       "registerSlug": "petstore",
 *       "schemaSlug":   "pet",
 *       "urlTemplate":  "/apps/petstore/#/pets/{uuid}",
 *       "icon":         "",            // optional
 *       "displayName":  "Pet"          // optional
 *     }
 *   ]
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\AppHost\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Listener;

use OCA\OpenRegister\Dto\DeepLinkRegistration;
use OCA\OpenRegister\Event\DeepLinkRegistrationEvent;
use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Registers a leaf app's manifest-declared deep links with OpenRegister.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.5
 */
class GenericDeepLinkRegistrationListener implements IEventListener {
	/**
	 * How long a manifest's deep-link list stays in the local cache. The key
	 * carries the manifest's mtime and size, so an updated app never reads a
	 * stale list; the TTL only bounds what an uninstalled app leaves behind.
	 */
	private const CACHE_TTL = 86400;

	/**
	 * Constructor.
	 *
	 * @param string            $appId        The leaf app id whose manifest is read.
	 * @param IAppManager       $appManager   App path resolution.
	 * @param LoggerInterface   $logger       PSR logger.
	 * @param ICacheFactory|null $cacheFactory Local cache for the manifest's deep-link list; null uses the server's.
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.5
	 */
	public function __construct(
		protected readonly string $appId,
		protected readonly IAppManager $appManager,
		protected readonly LoggerInterface $logger,
		protected readonly ?ICacheFactory $cacheFactory = null,
	) {
	}//end __construct()

	/**
	 * Handle the deep-link registration event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.5
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof DeepLinkRegistrationEvent === false) {
			return;
		}

		foreach ($this->loadDeepLinks() as $link) {
			if (self::isComplete(link: $link) === true) {
				$event->getRegistry()->add(registration: $this->registrationFor(link: $link));
			}
		}
	}//end handle()

	/**
	 * Whether a manifest entry names a register slug, a schema slug and a URL
	 * template; an entry without one of them registers nothing.
	 *
	 * @param array<string, mixed> $link One `deepLinks` entry of the manifest.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	private static function isComplete(array $link): bool {
		foreach (['registerSlug', 'schemaSlug', 'urlTemplate'] as $required) {
			if (($link[$required] ?? '') === '') {
				return false;
			}
		}

		return true;
	}//end isComplete()

	/**
	 * The registration a complete manifest entry asks for.
	 *
	 * @param array<string, mixed> $link One complete `deepLinks` entry of the manifest.
	 *
	 * @return DeepLinkRegistration
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	private function registrationFor(array $link): DeepLinkRegistration {
		$displayName = ($link['displayName'] ?? null);
		if (is_string($displayName) === false) {
			$displayName = null;
		}

		$registration = new DeepLinkRegistration(
			appId: $this->appId,
			registerSlug: (string)$link['registerSlug'],
			schemaSlug: (string)$link['schemaSlug'],
			urlTemplate: (string)$link['urlTemplate'],
			icon: (string)($link['icon'] ?? ''),
			displayName: $displayName
		);

		return $registration->withFileUrlTemplate(fileUrlTemplate: self::optionalText(link: $link, key: 'fileUrlTemplate'));
	}//end registrationFor()

	/**
	 * Load the `deepLinks` array from the leaf app's manifest. Overridable hook.
	 *
	 * Always returns an array; a missing/unreadable manifest or block yields
	 * an empty list (no deep links registered), never a fatal. A missing
	 * manifest is logged as a warning.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 *
	 * @spec openspec/changes/notification-links-in-releases-and-case-insensitive-order/specs/deep-link-registry/spec.md#requirement-the-registry-must-fill-itself-in-a-process-that-never-booted-openregister
	 */
	protected function loadDeepLinks(): array {
		// The registry asks on EVERY page render (the platform capability is
		// inlined into each page), and a leaf manifest is the app's whole page
		// tree: 0.4-0.9 MB for the larger fleet apps, ~1.7 ms of json_decode
		// each. Only the deepLinks list is needed, so that is what is cached,
		// keyed on the manifest's path, mtime and size.
		$manifestPath = $this->manifestPath();
		if ($manifestPath === null) {
			return [];
		}

		$cache = $this->cache();
		if ($cache === null) {
			return ($this->readDeepLinks(manifestPath: $manifestPath) ?? []);
		}

		return $this->cachedOrRead(cache: $cache, manifestPath: $manifestPath);
	}//end loadDeepLinks()

	/**
	 * The cached deep-link list of a manifest, or the manifest read and cached.
	 * Without a cache key (the manifest vanished) it is read uncached; an
	 * unreadable manifest is not cached, so its warning is logged again.
	 *
	 * @param ICache $cache        The local cache.
	 * @param string $manifestPath The readable manifest path.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/notification-links-in-releases-and-case-insensitive-order/specs/deep-link-registry/spec.md#requirement-the-registry-must-fill-itself-in-a-process-that-never-booted-openregister
	 */
	private function cachedOrRead(ICache $cache, string $manifestPath): array {
		$key = $this->cacheKey(manifestPath: $manifestPath);
		if ($key === null) {
			return ($this->readDeepLinks(manifestPath: $manifestPath) ?? []);
		}

		$cached = $cache->get($key);
		if (is_array($cached) === true) {
			return $cached;
		}

		$entries = $this->readDeepLinks(manifestPath: $manifestPath);
		if ($entries !== null) {
			$cache->set($key, $entries, self::CACHE_TTL);
		}

		return ($entries ?? []);
	}//end cachedOrRead()

	/**
	 * The manifest's deep-link entries; null when the manifest cannot be read
	 * or is invalid (not cached, so the warning is logged again next time).
	 *
	 * @param string $manifestPath The readable manifest path.
	 *
	 * @return array<int, array<string, mixed>>|null
	 *
	 * @spec openspec/changes/notification-links-in-releases-and-case-insensitive-order/specs/deep-link-registry/spec.md#requirement-the-registry-must-fill-itself-in-a-process-that-never-booted-openregister
	 */
	private function readDeepLinks(string $manifestPath): ?array {
		$manifest = $this->readManifest(manifestPath: $manifestPath);
		if ($manifest === null) {
			return null;
		}

		$links = ($manifest['deepLinks'] ?? []);
		if (is_array($links) === false) {
			return [];
		}

		return self::arrayEntries(links: $links);
	}//end readDeepLinks()

	/**
	 * The local cache for deep-link lists; null when none can be created.
	 *
	 * Leaf apps build this listener in their own register() with the three
	 * original arguments (a fourth named argument would fatal against an older
	 * OpenRegister), so without an injected factory the server's is used.
	 *
	 * @return ICache|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 */
	private function cache(): ?ICache {
		try {
			$factory = ($this->cacheFactory ?? \OCP\Server::get(ICacheFactory::class));
			return $factory->createLocal('openregister_deeplinks');
		} catch (Throwable $e) {
			return null;
		}
	}//end cache()

	/**
	 * Cache key for one manifest version: app id, path, mtime and size.
	 *
	 * @param string $manifestPath The readable manifest path.
	 *
	 * @return string|null Null when the file cannot be stat'ed.
	 */
	private function cacheKey(string $manifestPath): ?string {
		// The path was checked readable a moment ago; stat() of a file that
		// vanished since returns false, which skips the cache for this call.
		$stat = stat($manifestPath);
		if ($stat === false) {
			return null;
		}

		$mtime = $stat['mtime'];
		$size  = $stat['size'];

		return $this->appId.':'.sha1($manifestPath).':'.$mtime.':'.$size;
	}//end cacheKey()

	/**
	 * The app's decoded src/manifest.json; null when it cannot be read or is invalid.
	 *
	 * @param string $manifestPath The readable manifest path.
	 *
	 * @return array<string, mixed>|null
	 */
	private function readManifest(string $manifestPath): ?array {
		$raw = file_get_contents($manifestPath);
		if ($raw === false) {
			return null;
		}

		$decoded = json_decode($raw, associative: true);
		if (json_last_error() !== JSON_ERROR_NONE || is_array($decoded) === false) {
			$this->logger->warning(sprintf('[AppHost:%s] manifest.json is invalid JSON; no deep links registered', $this->appId));
			return null;
		}

		return $decoded;
	}//end readManifest()

	/**
	 * The path of the app's readable src/manifest.json; null when there is none.
	 *
	 * @return string|null
	 */
	private function manifestPath(): ?string {
		try {
			$appPath = $this->appManager->getAppPath(appId: $this->appId);
		} catch (Throwable $e) {
			return null;
		}

		$manifestPath = $appPath . '/src/manifest.json';
		if (is_readable($manifestPath) === false) {
			// Said out loud: a release package without src/ registered nothing
			// here, and every notification of the app silently fell back to
			// OpenRegister (cloud check, 9 October 2026).
			$this->logger->warning(
				sprintf('[AppHost:%s] no src/manifest.json in the app package; no deep links registered', $this->appId)
			);
			return null;
		}

		return $manifestPath;
	}//end manifestPath()

	/**
	 * A deep-link entry's optional text field; null when absent, not a string or blank.
	 *
	 * @param array<string, mixed> $link The manifest's deep-link entry.
	 * @param string               $key  The field.
	 *
	 * @return string|null The text.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	private static function optionalText(array $link, string $key): ?string {
		$value = ($link[$key] ?? null);
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return $value;
	}//end optionalText()

	/**
	 * Keep only the array entries of a deep-link list.
	 *
	 * @param array $links The manifest's `deepLinks`.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function arrayEntries(array $links): array {
		$entries = [];
		foreach ($links as $link) {
			if (is_array($link) === true) {
				$entries[] = $link;
			}
		}//end foreach

		return $entries;
	}//end arrayEntries()
}//end class
