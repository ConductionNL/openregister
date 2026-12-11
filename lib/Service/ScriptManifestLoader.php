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
	 */
	public static function addEntryScripts(string $appId, string $entry, string $fallbackScript): void {
		$chunks = self::resolveEntryScripts(appId: $appId, entry: $entry);

		if ($chunks === null) {
			Util::addScript($appId, $fallbackScript);
			return;
		}

		foreach ($chunks as $chunk) {
			Util::addScript($appId, $chunk);
		}

		// The entry's component styles, extracted to sheets next to its scripts.
		foreach (self::resolveEntryStyles(appId: $appId, entry: $entry) as $sheet) {
			Util::addStyle($appId, '../js/' . $sheet);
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
	 */
	public static function resolveEntryScripts(string $appId, string $entry, ?string $jsDirectory = null): ?array {
		$manifest = self::loadManifest(appId: $appId, jsDirectory: $jsDirectory);

		if ($manifest === null || isset($manifest[$entry]) === false) {
			return null;
		}

		return self::filesWithExtension(files: $manifest[$entry], extension: 'js');
	}//end resolveEntryScripts()

	/**
	 * Resolve the stylesheet names (without '.css', relative to js/) of an entry's initial chunks.
	 *
	 * The build extracts component styles to sheets and lists them in the
	 * entrypoints manifest beside the entry's scripts.
	 *
	 * @param string      $appId       The Nextcloud app id.
	 * @param string      $entry       The webpack entry name.
	 * @param string|null $jsDirectory Override for the directory containing the
	 *                                 manifest. Defaults to the app's js/ folder;
	 *                                 primarily a seam for testing.
	 *
	 * @return string[] The sheet names; empty when the manifest is missing or lists none.
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	public static function resolveEntryStyles(string $appId, string $entry, ?string $jsDirectory = null): array {
		$manifest = self::loadManifest(appId: $appId, jsDirectory: $jsDirectory);

		if ($manifest === null || isset($manifest[$entry]) === false) {
			return [];
		}

		return self::filesWithExtension(files: $manifest[$entry], extension: 'css');
	}//end resolveEntryStyles()

	/**
	 * The manifest files with one extension, as names without it.
	 *
	 * addScript and addStyle take a name without its extension. A file that is
	 * not a plain chunk filename is left out.
	 *
	 * @param mixed  $files     The manifest's file list.
	 * @param string $extension 'js' or 'css'.
	 *
	 * @return string[] The names, in manifest order.
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	private static function filesWithExtension(mixed $files, string $extension): array {
		if (is_array($files) === false) {
			return [];
		}

		$names  = [];
		$suffix = '.' . $extension;
		foreach ($files as $file) {
			if (is_string($file) === true && preg_match('/^[A-Za-z0-9._-]+$/', $file) === 1 && str_ends_with($file, $suffix) === true) {
				$names[] = substr($file, 0, -strlen($suffix));
			}
		}

		return $names;
	}//end filesWithExtension()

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
	public static function addPageScripts(string $appId, string $pathInfo): void {
		foreach (self::resolvePageScripts(appId: $appId, pathInfo: $pathInfo) as $chunk) {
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
	public static function resolvePageScripts(string $appId, string $pathInfo, ?string $jsDirectory = null): array {
		$manifest = self::loadManifest(appId: $appId, jsDirectory: $jsDirectory, name: 'page-chunks');
		$route    = self::appRoute(appId: $appId, pathInfo: $pathInfo);
		if ($manifest === null || $route === null) {
			return [];
		}

		foreach ($manifest as $pattern => $files) {
			if (is_array($files) === false || preg_match(self::routePattern(route: (string) $pattern), $route) !== 1) {
				continue;
			}

			$chunks = [];
			foreach ($files as $file) {
				if (is_string($file) === true && preg_match('/^[A-Za-z0-9._-]+\.js$/', $file) === 1) {
					$chunks[] = substr($file, 0, -3);
				}
			}

			return $chunks;
		}

		return [];
	}//end resolvePageScripts()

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
	public static function appRoute(string $appId, string $pathInfo): ?string {
		$prefix   = '/apps/' . $appId;
		$position = strpos($pathInfo, $prefix);
		if ($position === false) {
			return null;
		}

		$rest = substr($pathInfo, $position + strlen($prefix));
		if ($rest !== '' && $rest[0] !== '/') {
			return null;
		}

		$route = rtrim($rest, '/');
		if ($route === '') {
			return '/';
		}

		return $route;
	}//end appRoute()

	/**
	 * A manifest route as an anchored regular expression: ':param' matches one segment.
	 *
	 * @param string $route The manifest route (e.g. '/schemas/:id').
	 *
	 * @return string The pattern.
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	public static function routePattern(string $route): string {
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
	 * Load and cache the entrypoints manifest for an app.
	 *
	 * @param string $appId The Nextcloud app id.
	 * @param string|null $jsDirectory Override for the directory containing the
	 *                                 manifest. Defaults to the app's js/ folder.
	 * @param string      $name        Which manifest: 'entrypoints' (entry -> initial
	 *                                 chunks) or 'page-chunks' (route -> view chunks).
	 *
	 * @return array<string, string[]>|null The decoded manifest, or null when
	 *                                      it is missing or invalid.
	 */
	private static function loadManifest(string $appId, ?string $jsDirectory = null, string $name = 'entrypoints'): ?array {
		$directory = ($jsDirectory ?? __DIR__ . '/../../js');
		$path = $directory . '/' . $appId . '-' . $name . '.json';

		if (array_key_exists($path, self::$manifestCache) === true) {
			return self::$manifestCache[$path];
		}

		$decoded = self::readManifest(path: $path);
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
	private static function readManifest(string $path): ?array {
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
