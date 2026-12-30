<?php

/**
 * DbRegistrar: container registrations of the Db component.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Binds the interfaces other components type against to the Db classes
 * that implement them.
 *
 * An alias resolves to the class's own shared instance, so a caller that
 * injects the interface and one that injects the class by name get the
 * same object.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class DbRegistrar {

	/**
	 * The file of interface => the class bound to it.
	 */
	public const MAP_FILE = __DIR__ . '/db-registrar-bindings.json';

	/**
	 * The decoded pairs, read once per process.
	 *
	 * @var array<class-string, class-string>|null
	 */
	private static ?array $pairs = null;

	/**
	 * The interfaces callers outside the component type against, bound to their class.
	 *
	 * Read here rather than through BindingMap, which counts to Configuration:
	 * Core comes before Configuration in the area order and may not use it.
	 *
	 * @return array<class-string, class-string>
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function bindings(): array {
		return self::$pairs ??= json_decode((string) file_get_contents(self::MAP_FILE), true, 2, JSON_THROW_ON_ERROR);
	}//end bindings()

	/**
	 * Register every binding with the app container.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function register(IRegistrationContext $context): void {
		self::bind(context: $context, bindings: self::bindings());
	}//end register()

	/**
	 * Alias each interface of a map to its class; the area mapper registrars bind through this too.
	 *
	 * @param IRegistrationContext              $context  The registration context.
	 * @param array<class-string, class-string> $bindings Interface => class.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function bind(IRegistrationContext $context, array $bindings): void {
		ServiceAliases::bind(context: $context, bindings: $bindings);
	}//end bind()
}//end class
