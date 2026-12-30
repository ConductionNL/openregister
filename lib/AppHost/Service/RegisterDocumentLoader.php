<?php

/**
 * Reading a leaf app's register document and its `register.d/` fragments.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCP\App\IAppManager;
use Throwable;

/**
 * Loads one app's register document, merged with its fragments.
 *
 * 🔑 THE FRAGMENT SIGNATURE IS PART OF THE VERSION. OpenRegister's import is
 * version-gated, so a fragment edited without touching the base document's
 * `info.version` would never be imported. Folding a hash of every fragment
 * into the version string is what makes editing a fragment take effect, and
 * it is the one piece of this that is easy to lose in a rewrite.
 *
 * Its own class because the settings service around it answers questions
 * about SETTINGS — what is stored, who may change it, which features are on
 * — and this answers a question about FILES ON DISK. Nothing here reads or
 * writes app config.
 *
 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.1
 */
class RegisterDocumentLoader implements RegisterDocumentLoaderInterface {

	/**
	 * Constructor.
	 *
	 * @param IAppManager $appManager Locates the leaf app's install directory.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
	) {
	}//end __construct()

	/**
	 * Resolve the leaf app's register JSON + `register.d/` fragments so they can be
	 * passed to {@see \OCA\OpenRegister\Service\ConfigurationService::importFromApp()},
	 * which requires both a `$data` array and a `$version` string.
	 *
	 * Mirrors the fleet convention hand-rolled by every bespoke per-app
	 * `SettingsService::doLoadConfiguration()` (e.g. openbuild, procest, scholiq,
	 * pipelinq): `lib/Settings/{appId}_register.json` as the base document, with
	 * `lib/Settings/register.d/*.json` fragments deep-merged on top in sorted
	 * filename order. The fragment signature (filename + content hash of every
	 * fragment) is folded into the returned version string so OpenRegister's
	 * version-gated import re-imports whenever a fragment changes, even when the
	 * base document's own `info.version` did not change.
	 *
	 * Uses {@see IAppManager::getAppPath()} to locate the leaf app's install
	 * directory, since - unlike each app's own bespoke SettingsService - this
	 * generic service lives inside OpenRegister itself and has no `__DIR__`
	 * relative to the calling (leaf) app.
	 *
	 * @param string $appId The leaf app whose register document is read.
	 *
	 * @return array{0: array<string, mixed>|null, 1: string, 2?: bool} `[$data, $version, $complete]`;
	 *                                                                  `$data` is `null` when no
	 *                                                                  register JSON was found;
	 *                                                                  `$complete` is false when a
	 *                                                                  fragment was skipped.
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.1
	 */
	#[\Override]
	public function load(string $appId): array {
		$appPath = $this->appPath(appId: $appId);
		if ($appPath === null) {
			return [null, ''];
		}

		$configData = self::decodeDocument(content: self::readFile(path: $appPath . '/lib/Settings/' . $appId . '_register.json'));
		if ($configData === null) {
			return [null, ''];
		}

		[$configData, $fragmentSig, $complete] = $this->withFragments(
			base: $configData,
			fragmentDir: $appPath . '/lib/Settings/register.d'
		);

		return [$configData, self::versionOf(document: $configData, fragmentSig: $fragmentSig), $complete];
	}//end load()

	/**
	 * The import of one app's register document, as the configuration service takes it.
	 *
	 * @param string                                    $appId    The app.
	 * @param array{0: array<string, mixed>, 1: string} $document The merged register document and its version
	 *                                                            (with the fragment signature), as load() returns them.
	 * @param bool                                      $force    Import even when this version was imported before.
	 *
	 * @return AppImport The import.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors the AppImport field it fills.
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.1
	 */
	public static function importOf(string $appId, array $document, bool $force): AppImport {
		[$data, $version] = $document;

		return new AppImport(appId: $appId, data: $data, version: $version, force: $force);
	}//end importOf()

	/**
	 * The leaf app's install directory, or null when the app is unknown.
	 *
	 * @param string $appId The leaf app.
	 *
	 * @return string|null The directory.
	 */
	private function appPath(string $appId): string|null {
		try {
			return $this->appManager->getAppPath($appId);
		} catch (Throwable $e) {
			return null;
		}
	}//end appPath()

	/**
	 * A file's content, or false when it is missing or cannot be read.
	 *
	 * @param string $path The file.
	 *
	 * @return string|false The content.
	 */
	private static function readFile(string $path): string|false {
		if (file_exists($path) === false) {
			return false;
		}

		return file_get_contents($path);
	}//end readFile()

	/**
	 * A JSON document as an array, or null when there is no content or it is not a JSON object or list.
	 *
	 * @param string|false $content The content, false when it could not be read.
	 *
	 * @return array<string, mixed>|null The document.
	 */
	private static function decodeDocument(string|false $content): array|null {
		if ($content === false) {
			return null;
		}

		$data = json_decode($content, true);
		if (json_last_error() !== JSON_ERROR_NONE || is_array($data) === false) {
			return null;
		}

		return $data;
	}//end decodeDocument()

	/**
	 * The document's version, with the fragment signature folded in so a fragment edit is re-imported.
	 *
	 * @param array<string, mixed> $document    The merged register document.
	 * @param string               $fragmentSig The fragment signature, empty without fragments.
	 *
	 * @return string The version.
	 */
	private static function versionOf(array $document, string $fragmentSig): string {
		$version = (string)($document['info']['version'] ?? '0.0.0');
		if ($fragmentSig === '') {
			return $version;
		}

		// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only fingerprints content to detect a change, not a security value.
		return $version . '+frag.' . substr(md5($fragmentSig), 0, 8);
	}//end versionOf()

	/**
	 * The base document with every `register.d/` fragment merged onto it.
	 *
	 * ADR-037: modular register fragments from `Settings/register.d/*.json`,
	 * merged in sorted filename order, same as every bespoke per-app
	 * `SettingsService`. An unreadable or malformed fragment is SKIPPED rather
	 * than fatal: one bad file must not make the app's whole register
	 * unimportable.
	 *
	 * 🔑 THE SIGNATURE COMES BACK WITH IT. It is what the caller folds into
	 * the version so a fragment edit is actually re-imported, and computing it
	 * anywhere other than beside the merge is how the two come apart.
	 *
	 * @param array<string, mixed> $base        The base register document.
	 * @param string               $fragmentDir Where the fragments live.
	 *
	 * @return array{0: array<string, mixed>, 1: string, 2: bool} The merged document, the fragment
	 *                                                           signature, and whether every
	 *                                                           fragment was merged.
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.1
	 */
	private function withFragments(array $base, string $fragmentDir): array {
		if (is_dir($fragmentDir) === false) {
			return [$base, '', true];
		}

		$fragmentFiles = glob($fragmentDir . '/*.json');
		if ($fragmentFiles === false) {
			return [$base, '', false];
		}

		sort($fragmentFiles);
		return self::mergeFragments(base: $base, fragmentFiles: $fragmentFiles);
	}//end withFragments()

	/**
	 * The base document with each fragment file merged onto it in the order given, skipping a bad one.
	 *
	 * @param array<string, mixed> $base          The base register document.
	 * @param array<int, string>   $fragmentFiles The fragment files, sorted.
	 *
	 * @return array{0: array<string, mixed>, 1: string, 2: bool} The merged document, the fragment
	 *                                                           signature, and whether every
	 *                                                           fragment was merged.
	 */
	private static function mergeFragments(array $base, array $fragmentFiles): array {
		$fragmentSig = '';
		$complete    = true;
		foreach ($fragmentFiles as $fragmentFile) {
			$fragmentContent = file_get_contents($fragmentFile);
			$fragmentData    = self::decodeDocument(content: $fragmentContent);
			if ($fragmentData === null) {
				$complete = false;
				continue;
			}

			$base = self::deepMergeConfig(base: $base, overlay: $fragmentData);
			// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only fingerprints content to detect a change, not a security value.
			$fragmentSig .= basename($fragmentFile) . ':' . md5((string)$fragmentContent) . ';';
		}

		return [$base, $fragmentSig, $complete];
	}//end mergeFragments()

	/**
	 * Recursively deep-merges an overlay config onto a base config.
	 *
	 * Keyed (associative) arrays are merged key-by-key (recursing into nested
	 * arrays); list arrays (sequential integer keys) are concatenated. Scalars
	 * in the overlay win. Identical semantics to every bespoke per-app
	 * `SettingsService::deepMergeConfig()` (e.g. openbuild), duplicated here so
	 * the generic AppHost path merges `register.d/` fragments the same way.
	 *
	 * @param array<string, mixed> $base The base configuration array.
	 * @param array<string, mixed> $overlay The overlay to merge onto the base.
	 *
	 * @return array<string, mixed> The merged configuration.
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.1
	 */
	public static function deepMergeConfig(array $base, array $overlay): array {
		foreach ($overlay as $key => $value) {
			$base[$key] = self::mergedValue(current: ($base[$key] ?? null), value: $value);
		}

		return $base;
	}//end deepMergeConfig()

	/**
	 * One key's merged value: two lists concatenate, two arrays otherwise merge deeply, else the overlay wins.
	 *
	 * @param mixed $current The base's value, null when the base has none.
	 * @param mixed $value   The overlay's value.
	 *
	 * @return mixed The merged value.
	 */
	private static function mergedValue(mixed $current, mixed $value): mixed {
		if (is_array($current) === false || is_array($value) === false) {
			return $value;
		}

		if (self::isList(value: $current) === true && self::isList(value: $value) === true) {
			return array_merge($current, $value);
		}

		return self::deepMergeConfig(base: $current, overlay: $value);
	}//end mergedValue()

	/**
	 * Whether an array is a list: empty, or keyed 0..n-1 in order.
	 *
	 * @param array<mixed> $value The array.
	 *
	 * @return bool True for a list.
	 */
	private static function isList(array $value): bool {
		return $value === [] || array_keys($value) === range(0, (count($value) - 1));
	}//end isList()

}//end class
