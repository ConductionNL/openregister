<?php

/**
 * The copy of `lib/base.php` the lean entry point loads Nextcloud's OC class from (ADR-015, step 2).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware\Support;

/**
 * Loads Nextcloud's `OC` class without running `OC::init()`.
 *
 * It writes a copy of `lib/base.php` without its last line into the data directory, with `__DIR__` and the
 * relative includes pointing at the real `lib/`, and requires that copy. {@see LeanServerRoot} writes its
 * config copies beside it with {@see self::writeCopy()}. This file runs before any autoloader (lean.php
 * loads it), so it uses plain PHP only.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */
final class LeanBaseCopy {


	/**
	 * The source of `lib/base.php` without its last `OC::init();`.
	 *
	 * @param string $source The source of `lib/base.php`, {@see LeanPreflight::strippable()}.
	 *
	 * @return string The source that declares `OC` and runs nothing.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function strip(string $source): string {
		$trimmed = rtrim($source);
		return substr($trimmed, 0, (strlen($trimmed) - strlen(LeanPreflight::INIT_CALL))) . "\n";
	}//end strip()

	/**
	 * Load the `OC` class from a stripped copy of `lib/base.php`, cached in the data directory.
	 *
	 * @param string               $root    The Nextcloud root.
	 * @param array<string, mixed> $request The preflight request ({@see LeanPreflight::reason()}): `config`
	 *                                      for the data directory, `baseSource` for the source.
	 *
	 * @return bool False when the copy cannot be written; `OC` is then not loaded and the caller boots normally.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function loadOcClass(string $root, array $request): bool {
		$source  = (string)($request['baseSource'] ?? '');
		$dataDir = (string)(($request['config'] ?? [])['datadirectory'] ?? ($root . '/data'));
		$file    = rtrim($dataDir, '/') . '/openregister_lean/base-' . sha1($root . "\0" . $source) . '.php';
		if (is_file($file) === false && self::writeCopy(file: $file, content: self::relocate(root: $root, source: $source)) === false) {
			return false;
		}

		require_once $file;
		return true;
	}//end loadOcClass()

	/**
	 * The stripped `base.php` with `__DIR__` and its relative includes pointing at the real `lib/`.
	 *
	 * @param string $root   The Nextcloud root.
	 * @param string $source The source of `lib/base.php`.
	 *
	 * @return string The source to store.
	 */
	private static function relocate(string $root, string $source): string {
		$stripped = str_replace('__DIR__', var_export($root . '/lib', true), self::strip(source: $source));
		return (string)preg_replace(
			'/\\b((?:require|include)(?:_once)?)\\s+\'(?!\\/)([^\']+)\';/',
			'$1 ' . var_export($root . '/lib/', true) . " . '$2';",
			$stripped
		);
	}//end relocate()

	/**
	 * Write the copy atomically, only into a directory that is (or can be made) writable.
	 *
	 * @param string $file    The target file.
	 * @param string $content The content.
	 *
	 * @return bool True when the file is in place.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function writeCopy(string $file, string $content): bool {
		if (self::writableDirectory(dir: dirname($file)) === false) {
			return false;
		}

		$tmp = $file . '.' . bin2hex(random_bytes(4));
		return file_put_contents($tmp, $content) !== false && rename($tmp, $file) === true;
	}//end writeCopy()

	/**
	 * Whether the directory exists and is writable, creating it when its parent is writable.
	 *
	 * @param string $dir The directory.
	 *
	 * @return bool True when files can be written there.
	 */
	private static function writableDirectory(string $dir): bool {
		if (is_dir($dir) === false && is_writable(dirname($dir)) === true) {
			mkdir($dir, 0750, true);
		}

		return is_dir($dir) === true && is_writable($dir) === true;
	}//end writableDirectory()
}//end class
