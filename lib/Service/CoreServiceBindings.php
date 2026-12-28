<?php

/**
 * CoreServiceBindings: the map of the Core area's service interfaces.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * Interface => service map of the Core area, registered by ServiceRegistrar.
 *
 * Every entry is an alias, so a caller that injects the interface and one
 * that injects the class by name get the same shared instance. Only classes
 * that count to Core are listed here; each other area binds its own classes
 * in its own map. The pairs are in core-service-bindings.json beside this class.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreServiceBindings {

	/**
	 * The file of interface => the class bound to it.
	 */
	public const MAP_FILE = __DIR__ . '/core-service-bindings.json';

	/**
	 * The decoded pairs, read once per process.
	 *
	 * @var array<class-string, class-string>|null
	 */
	private static ?array $pairs = null;

	/**
	 * The interfaces callers type against, bound to their class.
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
}//end class
