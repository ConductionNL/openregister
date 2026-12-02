<?php

/**
 * ClassAliasMap: keeps the old name of a moved class working.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category AppInfo
 * @package  OCA\OpenRegister\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppInfo;

use OCP\AppFramework\Bootstrap\IRegistrationContext;
use UnexpectedValueException;

/**
 * Old fully qualified class name => new one, read from appinfo/class-aliases.json.
 *
 * Other apps import OpenRegister classes by name. When a class moves to a
 * component directory, its old name keeps resolving in three ways:
 *
 * - as a class: an eager entry is aliased at boot, a lazy one on first
 *   autoload. PHP does not autoload for `instanceof`, `catch` or a parameter
 *   type check, so a name any other app uses in one of those positions must be
 *   eager, or the check is silently false or a TypeError.
 * - as a container service: the old name is an alias of the new one, so both
 *   names return the same shared instance. Entries with `service: false` (classes
 *   only this app uses, kept for serialised data) skip this.
 * - as a background job: RepointMovedBackgroundJobs rewrites the job list.
 *
 * The map is a data file, not code, so no shim file sits at an old path.
 */
final class ClassAliasMap {

	/**
	 * The map that ships with the app.
	 */
	public const MAP_FILE = __DIR__ . '/../../appinfo/class-aliases.json';

	/**
	 * Old names the lazy autoloader may alias, across every map applied in this process.
	 *
	 * @var array<string, string>
	 */
	private static array $lazy = [];

	/**
	 * Eager old names not aliased yet, while aliasClasses() works through them.
	 *
	 * @var array<string, string>
	 */
	private static array $pending = [];

	/**
	 * Whether the lazy autoloader is registered.
	 *
	 * @var boolean
	 */
	private static bool $autoloaderRegistered = false;

	/**
	 * Constructor.
	 *
	 * @param array<string, array{class: string, eager: bool, service?: bool}> $entries Old name => new name, loading mode and
	 *                                                                       whether the old name is a container alias.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly array $entries,
	) {
	}//end __construct()

	/**
	 * Read a map file. A missing file is an empty map; a malformed one throws.
	 * The parsed entries are kept in APCu (when enabled) until the file changes.
	 *
	 * @param string $path The JSON file.
	 *
	 * @return self
	 *
	 * @throws UnexpectedValueException When the file is not a valid map.
	 *
	 * @spec exclude boot plumbing: caches the parsed class-alias map, no observable contract change
	 */
	public static function fromFile(string $path=self::MAP_FILE): self {
		if (is_file($path) === false) {
			return new self(entries: []);
		}

		// Read on every Nextcloud request (Application::register): the parsed map
		// comes from APCu while the file is unchanged, instead of re-reading and
		// decoding the whole JSON each time.
		$key     = self::cacheKey(path: $path);
		$entries = self::cachedEntries(key: $key);
		if ($entries === null) {
			$entries = self::parse(path: $path);
			self::cacheEntries(key: $key, entries: $entries);
		}

		return new self(entries: $entries);
	}//end fromFile()

	/**
	 * The entries of a map file, checked.
	 *
	 * @param string $path The map file.
	 *
	 * @return array<string, array{class: string, eager: bool, service: bool}>
	 *
	 * @throws UnexpectedValueException When the file is not a valid map.
	 *
	 * @spec exclude boot plumbing: caches the parsed class-alias map, no observable contract change
	 */
	private static function parse(string $path): array {
		$data = json_decode((string) file_get_contents($path), true);
		if (is_array($data) === false || is_array($data['aliases'] ?? null) === false) {
			throw new UnexpectedValueException('The class alias map has no "aliases" object: '.$path);
		}

		$entries = [];
		foreach ($data['aliases'] as $old => $entry) {
			if (is_array($entry) === false || is_string($entry['class'] ?? null) === false) {
				throw new UnexpectedValueException('The class alias map entry for '.$old.' names no class.');
			}

			$entries[(string) $old] = [
				'class'   => $entry['class'],
				'eager'   => ($entry['eager'] ?? false) === true,
				'service' => ($entry['service'] ?? true) === true,
			];
		}

		return $entries;
	}//end parse()

	/**
	 * The cache key of a map file as it is now: any write to the file (a new
	 * release, an edit) changes its change time, size or modification time.
	 *
	 * @param string $path The map file.
	 *
	 * @return string The key.
	 *
	 * @spec exclude boot plumbing: caches the parsed class-alias map, no observable contract change
	 */
	private static function cacheKey(string $path): string {
		return 'openregister-class-aliases-'.md5(
			$path.'|'.(string) filemtime($path).'|'.(string) filectime($path).'|'.(string) filesize($path)
		);
	}//end cacheKey()

	/**
	 * The parsed entries cached under a key, or null without APCu or a cached copy.
	 *
	 * @param string $key The cache key.
	 *
	 * @return array<string, array{class: string, eager: bool, service: bool}>|null
	 *
	 * @spec exclude boot plumbing: caches the parsed class-alias map, no observable contract change
	 */
	private static function cachedEntries(string $key): ?array {
		if (self::apcuAvailable() === false) {
			return null;
		}

		$success = false;
		$entries = apcu_fetch($key, $success);
		if ($success !== true || is_array($entries) === false) {
			return null;
		}

		/*
		 * @var array<string, array{class: string, eager: bool, service: bool}> $entries
		 */
		return $entries;
	}//end cachedEntries()

	/**
	 * Keep the parsed entries under a key for a day (a changed file has a new key).
	 *
	 * @param string                                                          $key     The cache key.
	 * @param array<string, array{class: string, eager: bool, service: bool}> $entries The parsed entries.
	 *
	 * @return void
	 *
	 * @spec exclude boot plumbing: caches the parsed class-alias map, no observable contract change
	 */
	private static function cacheEntries(string $key, array $entries): void {
		if (self::apcuAvailable() === true) {
			apcu_store($key, $entries, 86400);
		}
	}//end cacheEntries()

	/**
	 * Whether APCu can be used in this process.
	 *
	 * @return boolean
	 *
	 * @spec exclude boot plumbing: caches the parsed class-alias map, no observable contract change
	 */
	private static function apcuAvailable(): bool {
		return function_exists('apcu_fetch') === true && function_exists('apcu_enabled') === true && apcu_enabled() === true;
	}//end apcuAvailable()

	/**
	 * The entries of this map.
	 *
	 * @return array<string, array{class: string, eager: bool, service?: bool}>
	 */
	public function entries(): array {
		return $this->entries;
	}//end entries()

	/**
	 * Alias the classes and register the old names as container aliases.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	public function apply(IRegistrationContext $context): void {
		$this->aliasClasses();
		$this->registerServices(context: $context);
	}//end apply()

	/**
	 * Hand the lazy entries to the autoloader, then alias every eager entry.
	 *
	 * The lazy names go first: aliasing an eager entry loads its new class, and a
	 * class that still implements or extends a moved type by its old name asks the
	 * autoloader for that name while it loads. That name may also be an eager entry
	 * further down the map, so while the eager entries are aliased the autoloader
	 * serves them too; a map with only eager entries leaves no autoloader behind.
	 *
	 * Safe to call more than once: a name that already exists is left alone.
	 *
	 * @return void
	 */
	public function aliasClasses(): void {
		$eager = [];
		foreach ($this->entries as $old => $entry) {
			if ($entry['eager'] === true) {
				$eager[$old] = $entry['class'];
				continue;
			}

			self::$lazy[$old] = $entry['class'];
		}

		if (self::$lazy !== [] && self::$autoloaderRegistered === false) {
			spl_autoload_register([self::class, 'autoload']);
			self::$autoloaderRegistered = true;
		}

		if ($eager === []) {
			return;
		}

		$temporary = (self::$autoloaderRegistered === false);
		if ($temporary === true) {
			spl_autoload_register([self::class, 'autoload']);
		}

		self::$pending = $eager;
		try {
			foreach ($eager as $old => $new) {
				self::alias(old: $old, new: $new);
			}
		} finally {
			self::$pending = [];
			if ($temporary === true) {
				spl_autoload_unregister([self::class, 'autoload']);
			}
		}
	}//end aliasClasses()

	/**
	 * Register each service entry's old name as a container alias of the new one, and the map itself.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	public function registerServices(IRegistrationContext $context): void {
		foreach ($this->entries as $old => $entry) {
			if (($entry['service'] ?? true) === true) {
				$context->registerServiceAlias($old, $entry['class']);
			}
		}

		$context->registerService(
			self::class,
			fn (): self => $this
		);
	}//end registerServices()

	/**
	 * The autoloader for lazy entries.
	 *
	 * @param string $class The class PHP is looking for.
	 *
	 * @return void
	 */
	public static function autoload(string $class): void {
		if (isset(self::$lazy[$class]) === true) {
			self::alias(old: $class, new: self::$lazy[$class]);
			return;
		}

		if (isset(self::$pending[$class]) === true) {
			self::alias(old: $class, new: self::$pending[$class]);
		}
	}//end autoload()

	/**
	 * Alias one class, unless the old name is already taken.
	 *
	 * @param string $old The old name.
	 * @param string $new The class it now lives under.
	 *
	 * @return void
	 */
	private static function alias(string $old, string $new): void {
		if (class_exists($old, false) === true || interface_exists($old, false) === true || trait_exists($old, false) === true) {
			return;
		}

		class_alias($new, $old);
	}//end alias()
}//end class
