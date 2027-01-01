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
		if ($appId === null || $this->appManager->isEnabledForAnyone($appId) === false) {
			return null;
		}

		$manifest = $this->manifestOf(appId: $appId);
		if ($manifest === null) {
			return null;
		}

		$cached = $this->cache()->get($this->keyOf(appId: $appId, manifest: $manifest));
		if (is_array($cached) === true) {
			return AppRouteIndex::fromArray(data: $cached);
		}

		return $this->compiled(appId: $appId, manifest: $manifest);
	}//end forPath()

	/**
	 * Compile a raw manifest and keep the index in the cache under its key.
	 *
	 * @param string $appId    The app.
	 * @param string $manifest The raw manifest.
	 *
	 * @return AppRouteIndex|null The index, or null when the manifest is not a JSON object.
	 */
	private function compiled(string $appId, string $manifest): ?AppRouteIndex {
		$decoded = json_decode($manifest, true);
		if (is_array($decoded) === false) {
			$this->logger->warning('[AppRouteIndexes] The manifest of '.$appId.' is not a JSON object.');
			return null;
		}

		$index = (new AppRouteCompiler(appId: $appId, logger: $this->logger))->compile(manifest: $decoded);
		$this->cache()->set($this->keyOf(appId: $appId, manifest: $manifest), $index->toArray(), self::TTL);

		return $index;
	}//end compiled()

	/**
	 * The raw manifest of an app, or null when it has none or it cannot be read.
	 *
	 * @param string $appId The app.
	 *
	 * @return string|null
	 */
	private function manifestOf(string $appId): ?string {
		$file = $this->pathOf(appId: $appId);
		if ($file === null || is_readable($file) === false) {
			return null;
		}

		$contents = file_get_contents($file);
		if ($contents === false) {
			return null;
		}

		return $contents;
	}//end manifestOf()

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
	 * The cache key of an app's index: its id, version and manifest hash.
	 *
	 * @param string $appId    The app.
	 * @param string $manifest The raw manifest.
	 *
	 * @return string
	 */
	private function keyOf(string $appId, string $manifest): string {
		return $appId.'-'.$this->appManager->getAppVersion($appId).'-'.md5($manifest);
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
