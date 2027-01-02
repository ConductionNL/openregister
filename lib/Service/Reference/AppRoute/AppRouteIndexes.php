<?php

/**
 * OpenRegister App Route Indexes
 *
 * Finds the compiled route index of the app a link points into: reads that
 * app's manifest once, compiles it, and keeps the result in the distributed
 * cache keyed by app version and manifest hash.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reference\AppRoute
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference\AppRoute;

use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The route index of the app a link points into, read from its manifest and cached.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */
final class AppRouteIndexes {

	/**
	 * Where an app keeps its manifest, below its app path.
	 */
	private const MANIFEST = '/src/manifest.json';

	/**
	 * How long a compiled index stays cached, in seconds; the key changes with the app version anyway.
	 */
	private const TTL = 86400;

	/**
	 * The shape of a cached index; raised when it changes, so an index cached by an older release is compiled again.
	 */
	private const FORMAT = 'v2';

	/**
	 * The distributed cache, made on first use.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Constructor.
	 *
	 * @param IAppManager     $appManager   Tells whether the app is enabled, its path and its version.
	 * @param ICacheFactory   $cacheFactory Gives the distributed cache.
	 * @param LoggerInterface $logger       Logs a manifest that cannot be read.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ICacheFactory $cacheFactory,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The route index of the app a link below the web root points into.
	 *
	 * @param string $path The link below the web root, such as `/apps/dossiq/cases/<uuid>`.
	 *
	 * @return AppRouteIndex|null The index, or null when the link names no enabled app with a readable manifest.
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AppRouteIndex's named constructors build the value object; there is no instance to inject.
	 */
	public function forPath(string $path): ?AppRouteIndex {
		$appId = AppRouteIndex::appIdOf(path: $path);
		if ($appId === null) {
			return null;
		}

		return $this->forApp(appId: $appId);
	}//end forPath()

	/**
	 * The route index of one app, from the cache or compiled from its manifest.
	 *
	 * @param string $appId The app.
	 *
	 * @return AppRouteIndex|null The index, or null when the app is not enabled or has no readable manifest.
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AppRouteIndex's named constructors build the value object; there is no instance to inject.
	 */
	public function forApp(string $appId): ?AppRouteIndex {
		if ($this->appManager->isEnabledForAnyone($appId) === false) {
			return null;
		}

		$file = $this->manifestFile(appId: $appId);
		if ($file === null) {
			return null;
		}

		$cached = $this->cache()->get($this->keyOf(appId: $appId, file: $file));
		if (is_array($cached) === true) {
			return AppRouteIndex::fromArray(data: $cached);
		}

		return $this->compiled(appId: $appId, file: $file);
	}//end forApp()

	/**
	 * Read and compile a manifest and keep the index in the cache under its key.
	 *
	 * @param string $appId The app.
	 * @param string $file  The manifest file.
	 *
	 * @return AppRouteIndex|null The index, or null when the manifest cannot be read or is not a JSON object.
	 */
	private function compiled(string $appId, string $file): ?AppRouteIndex {
		$decoded = json_decode((string)file_get_contents($file), true);
		if (is_array($decoded) === false) {
			$this->logger->warning('[AppRouteIndexes] The manifest of '.$appId.' is not a JSON object.');
			return null;
		}

		$index = (new AppRouteCompiler(appId: $appId, logger: $this->logger))->compile(manifest: $decoded);
		$this->cache()->set($this->keyOf(appId: $appId, file: $file), $index->toArray(), self::TTL);

		return $index;
	}//end compiled()

	/**
	 * The path of an app's manifest file, or null when the app has no path.
	 *
	 * @param string $appId The app.
	 *
	 * @return string|null
	 */
	private function pathOf(string $appId): ?string {
		try {
			return $this->appManager->getAppPath($appId).self::MANIFEST;
		} catch (Throwable $exception) {
			$this->logger->debug('[AppRouteIndexes] No path for '.$appId, ['exception' => $exception]);
			return null;
		}
	}//end pathOf()

	/**
	 * The readable manifest file of an app, or null when it has none.
	 *
	 * @param string $appId The app.
	 *
	 * @return string|null
	 */
	private function manifestFile(string $appId): ?string {
		$file = $this->pathOf(appId: $appId);
		if ($file === null || is_readable($file) === false) {
			return null;
		}

		return $file;
	}//end manifestFile()

	/**
	 * The cache key of an app's index: its version and the manifest file's modification time and size.
	 *
	 * Reading the file's metadata instead of hashing its contents keeps a cached lookup free of a file read.
	 *
	 * @param string $appId The app.
	 * @param string $file  The manifest file.
	 *
	 * @return string
	 */
	private function keyOf(string $appId, string $file): string {
		clearstatcache(true, $file);

		return self::FORMAT.'-'.$appId.'-'.$this->appManager->getAppVersion($appId).'-'.(int)filemtime($file).'-'.(int)filesize($file);
	}//end keyOf()

	/**
	 * The distributed cache of compiled indexes.
	 *
	 * @return ICache
	 */
	private function cache(): ICache {
		if ($this->cache === null) {
			$this->cache = $this->cacheFactory->createDistributed('openregister-app-routes');
		}

		return $this->cache;
	}//end cache()
}//end class
