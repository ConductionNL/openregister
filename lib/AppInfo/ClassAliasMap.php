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
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;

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
		$eager = $this->queueLazyEntries();
		if ($eager === []) {
			return;
		}

		self::aliasEager(eager: $eager);
	}//end aliasClasses()

	/**
	 * Hand this map's lazy entries to the autoloader and return its eager ones.
	 *
	 * @return array<string, string> Eager old name => new name.
	 */
	private function queueLazyEntries(): array {
		$eager = [];
		foreach ($this->entries as $old => $entry) {
			if ($entry['eager'] === true) {
				$eager[$old] = $entry['class'];
				continue;
			}

			self::$lazy[$old] = $entry['class'];
		}

		self::registerLazyAutoloader();
		return $eager;
	}//end queueLazyEntries()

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
	 * Alias the eager entries while the autoloader also serves them.
	 *
	 * Without a lazy entry the autoloader is registered only for this pass.
	 *
	 * @param array<string, string> $eager Old name => new name.
	 *
	 * @return void
	 */
	private static function aliasEager(array $eager): void {
		$temporary = (self::$autoloaderRegistered === false);
		if ($temporary === true) {
			spl_autoload_register([self::class, 'autoload']);
		}

		self::$pending = $eager;
		try {
			array_walk($eager, static fn (string $new, string $old) => self::alias(old: $old, new: $new));
		} finally {
			self::$pending = [];
			if ($temporary === true) {
				spl_autoload_unregister([self::class, 'autoload']);
			}
		}
	}//end aliasEager()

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
				DirectServiceAliases::alias(context: $context, alias: $old, target: $entry['class']);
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
