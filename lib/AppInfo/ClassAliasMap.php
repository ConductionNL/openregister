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
 * - as a class: every old name is aliased on its first autoload. PHP does not
 *   autoload for `instanceof`, `catch` or a parameter type check, so a name any
 *   other app uses in one of those positions is eager: it is aliased the moment
 *   its new class loads. No object of the class exists before that, so such a
 *   check never sees the old name missing, and a request that never touches the
 *   class (any request of another app) loads none of it.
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
	 * Eager old names not aliased yet, by the new class whose loading aliases them.
	 *
	 * @var array<string, list<string>>
	 */
	private static array $onLoad = [];

	/**
	 * Whether the autoloader that aliases eager names when their new class loads is registered.
	 *
	 * @var boolean
	 */
	private static bool $onLoadRegistered = false;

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
	 *
	 * @param string $path The JSON file.
	 *
	 * @return self
	 *
	 * @throws UnexpectedValueException When the file is not a valid map.
	 */
	public static function fromFile(string $path=self::MAP_FILE): self {
		if (is_file($path) === false) {
			return new self(entries: []);
		}

		$entries = [];
		foreach (self::readAliases(path: $path) as $old => $entry) {
			$entries[(string) $old] = self::entryFrom(old: (string) $old, entry: $entry);
		}

		return new self(entries: $entries);
	}//end fromFile()

	/**
	 * The `aliases` object of a map file.
	 *
	 * @param string $path The JSON file.
	 *
	 * @return array<array-key, mixed>
	 *
	 * @throws UnexpectedValueException When the file has no aliases object.
	 */
	private static function readAliases(string $path): array {
		$data = json_decode((string) file_get_contents($path), true);
		if (is_array($data) === false || is_array($data['aliases'] ?? null) === false) {
			throw new UnexpectedValueException('The class alias map has no "aliases" object: '.$path);
		}

		return $data['aliases'];
	}//end readAliases()

	/**
	 * One entry of a map file, with its flags defaulted: lazy, and a container alias.
	 *
	 * @param string $old   The old name.
	 * @param mixed  $entry The entry as read from the file.
	 *
	 * @return array{class: string, eager: bool, service: bool}
	 *
	 * @throws UnexpectedValueException When the entry names no class.
	 */
	private static function entryFrom(string $old, mixed $entry): array {
		if (is_array($entry) === false || is_string($entry['class'] ?? null) === false) {
			throw new UnexpectedValueException('The class alias map entry for '.$old.' names no class.');
		}

		return [
			'class'   => $entry['class'],
			'eager'   => ($entry['eager'] ?? false) === true,
			'service' => ($entry['service'] ?? true) === true,
		];
	}//end entryFrom()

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
	 * Hand every entry to the lazy autoloader, and alias each eager entry when its new class loads.
	 *
	 * An eager entry whose new class is already loaded is aliased at once. The others wait
	 * for their new class: that class (or a subclass, or a class implementing it) must load
	 * before any object of it exists, so `instanceof`, `catch` and type checks against the
	 * old name hold from then on, while a request that never uses the class loads nothing.
	 *
	 * Safe to call more than once: a name that already exists is left alone.
	 *
	 * @return void
	 */
	public function aliasClasses(): void {
		foreach ($this->entries as $old => $entry) {
			self::$lazy[$old] = $entry['class'];
			if ($entry['eager'] === true) {
				self::aliasOnLoad(old: $old, new: $entry['class']);
			}
		}

		self::registerLazyAutoloader();
	}//end aliasClasses()

	/**
	 * Alias an eager old name now when its new class is loaded, else when it loads.
	 *
	 * @param string $old The old name.
	 * @param string $new The class it now lives under.
	 *
	 * @return void
	 */
	private static function aliasOnLoad(string $old, string $new): void {
		if (self::isDeclared(name: $new) === true) {
			self::alias(old: $old, new: $new);
			return;
		}

		self::$onLoad[$new][] = $old;
		if (self::$onLoadRegistered === false) {
			// Prepended: it must see the new class before the loader that declares it.
			spl_autoload_register([self::class, 'autoloadMovedClass'], true, true);
			self::$onLoadRegistered = true;
		}
	}//end aliasOnLoad()

	/**
	 * Register the autoloader for good once there is a lazy entry to serve.
	 *
	 * @return void
	 */
	private static function registerLazyAutoloader(): void {
		if (self::$lazy !== [] && self::$autoloaderRegistered === false) {
			spl_autoload_register([self::class, 'autoload']);
			self::$autoloaderRegistered = true;
		}
	}//end registerLazyAutoloader()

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
		}
	}//end autoload()

	/**
	 * The autoloader that aliases eager old names as their new class loads.
	 *
	 * It runs the other autoloaders itself (PHP does not autoload a name again while that
	 * name is being autoloaded), then aliases the old names, so they exist before the class
	 * can be instantiated.
	 *
	 * @param string $class The class PHP is looking for.
	 *
	 * @return void
	 *
	 * @spec exclude Autoloader plumbing for moved class names; no behaviour of its own.
	 */
	public static function autoloadMovedClass(string $class): void {
		if (isset(self::$onLoad[$class]) === false) {
			return;
		}

		$olds = self::$onLoad[$class];
		unset(self::$onLoad[$class]);
		if (self::declareWithOtherLoaders(class: $class) === false) {
			return;
		}

		foreach ($olds as $old) {
			self::alias(old: $old, new: $class);
		}
	}//end autoloadMovedClass()

	/**
	 * Run every other autoloader for a name until one declares it.
	 *
	 * @param string $class The class PHP is looking for.
	 *
	 * @return boolean Whether the name is declared now.
	 */
	private static function declareWithOtherLoaders(string $class): bool {
		foreach (spl_autoload_functions() as $loader) {
			if (self::isDeclared(name: $class) === true) {
				return true;
			}

			if ($loader !== [self::class, 'autoloadMovedClass']) {
				$loader($class);
			}
		}

		return self::isDeclared(name: $class);
	}//end declareWithOtherLoaders()

	/**
	 * Whether a class, interface or trait of this name is declared, without autoloading it.
	 *
	 * @param string $name The name.
	 *
	 * @return boolean
	 *
	 * @phpstan-impure The answer changes as classes load.
	 */
	private static function isDeclared(string $name): bool {
		return class_exists($name, false) === true || interface_exists($name, false) === true || trait_exists($name, false) === true;
	}//end isDeclared()

	/**
	 * Autoload a class, interface or trait of this name, and say whether it is declared now.
	 *
	 * @param string $name The name.
	 *
	 * @return boolean
	 */
	private static function load(string $name): bool {
		return class_exists($name) === true || interface_exists($name) === true || trait_exists($name) === true;
	}//end load()

	/**
	 * Alias one class, unless the old name is already taken.
	 *
	 * @param string $old The old name.
	 * @param string $new The class it now lives under.
	 *
	 * @return void
	 */
	private static function alias(string $old, string $new): void {
		if (self::isDeclared(name: $old) === true) {
			return;
		}

		// Loading the new class may alias the old name already (an eager entry waiting for it).
		if (self::load(name: $new) === true && self::isDeclared(name: $old) === true) {
			return;
		}

		class_alias($new, $old);
	}//end alias()
}//end class
