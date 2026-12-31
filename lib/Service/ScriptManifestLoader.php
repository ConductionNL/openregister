<?php

/**
 * OpenRegister ScriptManifestLoader Service
 *
 * Enqueues all initial webpack chunks for a given entry point, driven by the
 * build-time manifest (js/openregister-entrypoints.json).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\Util;

/**
 * Loads the webpack output for an entry point as a set of cooperating chunks.
 *
 * The production webpack build splits shared dependencies (vue, @nextcloud/vue,
 * pinia, the nextcloud-vue source, …) out of each entry into shared chunks so
 * they are bundled once instead of once per entry. As a result an entry is no
 * longer a single self-contained file: the page must load every initial chunk
 * the entry depends on, in order, before the entry chunk can run.
 *
 * The build emits js/openregister-entrypoints.json mapping each entry name to
 * its ordered list of initial chunk filenames. Split-chunk filenames are
 * content-hashed and change every build, so they cannot be hardcoded in PHP —
 * this loader resolves them from the manifest at render time.
 *
 * If the manifest is absent (e.g. a dev build, or an older build predating the
 * split), the loader falls back to enqueuing the single legacy entry script so
 * behaviour degrades gracefully rather than breaking the page.
 *
 * @psalm-suppress UnusedClass
 */
class ScriptManifestLoader {

	/**
	 * In-process cache of the decoded manifest, keyed by absolute path.
	 *
	 * @var array<string, array<string, string[]>>
	 */
	private static array $manifestCache = [];

	/**
	 * Enqueue every initial chunk of an entry point.
	 *
	 * @param string $appId The Nextcloud app id (e.g. 'openregister').
	 * @param string $entry The webpack entry name (e.g. 'main').
	 * @param string $fallbackScript The legacy single-script name to enqueue
	 *                               when the manifest is unavailable, without
	 *                               the '.js' extension (e.g. 'openregister-main').
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) \OCP\Util::addScript is the
	 *     canonical Nextcloud API for enqueuing scripts and has no injectable
	 *     DI equivalent in the AppFramework.
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	public function addEntryScripts(string $appId, string $entry, string $fallbackScript): void {
		$chunks = $this->resolveEntryScripts(appId: $appId, entry: $entry);

		if ($chunks === null) {
			Util::addScript($appId, $fallbackScript);
			return;
		}

		foreach ($chunks as $chunk) {
			Util::addScript($appId, $chunk);
		}

	}//end addEntryScripts()

	/**
	 * Resolve the ordered chunk names (without '.js') for an entry.
	 *
	 * Returns null when the manifest is missing, malformed, or does not list the
	 * requested entry; callers treat null as "fall back to the legacy script".
	 *
	 * @param string $appId The Nextcloud app id.
	 * @param string $entry The webpack entry name.
	 * @param string|null $jsDirectory Override for the directory containing the
	 *                                 manifest. Defaults to the app's js/ folder;
	 *                                 primarily a seam for testing.
	 *
	 * @return string[]|null Ordered chunk names, or null when the entry cannot
	 *                       be resolved from a manifest.
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	public function resolveEntryScripts(string $appId, string $entry, ?string $jsDirectory = null): ?array {
		$manifest = $this->loadManifest(path: self::manifestPath(fileName: $appId . '-entrypoints.json', jsDirectory: $jsDirectory));
		$files    = ($manifest[$entry] ?? null);

		if (is_array($files) === false) {
			return null;
		}

		// The manifest stores filenames with the '.js' extension; addScript
		// expects the name without it.
		return array_values(
			array_map(static fn ($file) => preg_replace('/\.js$/', '', $file), $files)
		);
	}//end resolveEntryScripts()

	/**
	 * Enqueue the lazy chunks of the view the current route renders.
	 *
	 * Every view is a lazy chunk. Fetched by the router, it runs only after
	 * Nextcloud core's DOMContentLoaded work and the main region paints late;
	 * carried in the page HTML ahead of the entry, it is installed before the
	 * app mounts. Call this before addEntryScripts() so the chunks come first.
	 * A route the build manifest does not know adds nothing: the router then
	 * fetches the view as before.
	 *
	 * @param string $appId    The Nextcloud app id (e.g. 'openregister').
	 * @param string $pathInfo The request path (e.g. '/apps/openregister/schemas').
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) \OCP\Util::addScript is the
	 *     canonical Nextcloud API for enqueuing scripts and has no injectable
	 *     DI equivalent in the AppFramework.
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	public function addPageScripts(string $appId, string $pathInfo): void {
		foreach ($this->resolvePageScripts(appId: $appId, pathInfo: $pathInfo) as $chunk) {
			Util::addScript($appId, $chunk);
		}

	}//end addPageScripts()

	/**
	 * Resolve the chunk names (without '.js') of the view a request path renders.
	 *
	 * @param string      $appId       The Nextcloud app id.
	 * @param string      $pathInfo    The request path.
	 * @param string|null $jsDirectory Override for the directory containing the
	 *                                 manifest. Defaults to the app's js/ folder;
	 *                                 primarily a seam for testing.
	 *
	 * @return string[] The chunk names; empty when the manifest is missing or
	 *                  no route matches.
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	public function resolvePageScripts(string $appId, string $pathInfo, ?string $jsDirectory = null): array {
		$manifest = $this->loadManifest(path: self::manifestPath(fileName: $appId . '-page-chunks.json', jsDirectory: $jsDirectory));
		$route    = $this->appRoute(appId: $appId, pathInfo: $pathInfo);
		if ($manifest === null || $route === null) {
			return [];
		}

		return $this->pageChunkNames(files: $this->routeFiles(manifest: $manifest, route: $route));
	}//end resolvePageScripts()

	/**
	 * The file list of the first manifest route that matches an in-app route.
	 *
	 * @param array  $manifest The page-chunks manifest (route pattern -> files).
	 * @param string $route    The in-app route (e.g. '/schemas/12').
	 *
	 * @return array The files of the first matching route; empty when none matches.
	 */
	private function routeFiles(array $manifest, string $route): array {
		foreach ($manifest as $pattern => $files) {
			if (is_array($files) === true && preg_match($this->routePattern(route: (string) $pattern), $route) === 1) {
				return $files;
			}
		}

		return [];
	}//end routeFiles()

	/**
	 * The chunk names (without '.js') of the well-formed script files in a list.
	 *
	 * @param array $files The manifest entries; anything not a plain '<name>.js' is skipped.
	 *
	 * @return string[] The chunk names.
	 */
	private function pageChunkNames(array $files): array {
		$chunks = [];
		foreach ($files as $file) {
			if (is_string($file) === true && preg_match('/^[A-Za-z0-9._-]+\.js$/', $file) === 1) {
				$chunks[] = substr($file, 0, -3);
			}
		}

		return $chunks;
	}//end pageChunkNames()

	/**
	 * The in-app route of a request path: '/apps/<appId>/schemas/12' -> '/schemas/12'.
	 *
	 * @param string $appId    The Nextcloud app id.
	 * @param string $pathInfo The request path, with or without the '/index.php' prefix.
	 *
	 * @return string|null The route ('/' for the app root), or null when the path is not under the app.
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	public function appRoute(string $appId, string $pathInfo): ?string {
		$prefix   = '/apps/' . $appId;
		$position = strpos($pathInfo, $prefix);
		if ($position === false) {
			return null;
		}

		// The prefix must end at a segment boundary: '/apps/<appId>x' is another app.
		$rest = substr($pathInfo, $position + strlen($prefix));
		if (str_starts_with($rest . '/', '/') === false) {
			return null;
		}

		return $this->routeOf(rest: $rest);
	}//end appRoute()

	/**
	 * The route that follows the app prefix, without its trailing slashes.
	 *
	 * @param string $rest What follows '/apps/<appId>' in the request path.
	 *
	 * @return string The route, or '/' for the app root.
	 */
	private function routeOf(string $rest): string {
		$route = rtrim($rest, '/');
		if ($route === '') {
			return '/';
		}

		return $route;
	}//end routeOf()

	/**
	 * A manifest route as an anchored regular expression: ':param' matches one segment.
	 *
	 * @param string $route The manifest route (e.g. '/schemas/:id').
	 *
	 * @return string The pattern.
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	public function routePattern(string $route): string {
		$segments = explode('/', $route);
		foreach ($segments as $index => $segment) {
			if (str_starts_with($segment, ':') === true) {
				$segments[$index] = '[^/]+';
				continue;
			}

			$segments[$index] = preg_quote($segment, '#');
		}

		return '#^' . implode('/', $segments) . '$#';
	}//end routePattern()

	/**
	 * The path of an app's manifest file.
	 *
	 * @param string      $fileName    The manifest file: `<appId>-entrypoints.json` (entry -> initial
	 *                                 chunks) or `<appId>-page-chunks.json` (route -> view chunks).
	 * @param string|null $jsDirectory Override for the directory containing the
	 *                                 manifest. Defaults to the app's js/ folder.
	 *
	 * @return string The path.
	 */
	private static function manifestPath(string $fileName, ?string $jsDirectory): string {
		return ($jsDirectory ?? __DIR__ . '/../../js') . '/' . $fileName;
	}//end manifestPath()

	/**
	 * Load and cache a manifest.
	 *
	 * @param string $path The manifest path (manifestPath).
	 *
	 * @return array<string, string[]>|null The decoded manifest, or null when
	 *                                      it is missing or invalid.
	 */
	private function loadManifest(string $path): ?array {
		if (array_key_exists($path, self::$manifestCache) === true) {
			return self::$manifestCache[$path];
		}

		$decoded = $this->readManifest(path: $path);
		if ($decoded === null) {
			return null;
		}

		self::$manifestCache[$path] = $decoded;
		return $decoded;
	}//end loadManifest()

	/**
	 * Read and decode a manifest file.
	 *
	 * @param string $path The manifest path.
	 *
	 * @return array|null The manifest, or null when the file is missing, unreadable or not a JSON object or array.
	 */
	private function readManifest(string $path): ?array {
		if (is_file($path) === false) {
			return null;
		}

		$contents = file_get_contents($path);
		if ($contents === false) {
			return null;
		}

		$decoded = json_decode($contents, true);
		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end readManifest()
}//end class
