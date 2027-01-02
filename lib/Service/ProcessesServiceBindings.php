<?php

/**
 * ProcessesServiceBindings: the map of the Processes area's service interfaces.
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
 * Interface => service map of the Processes area, behind ProcessesServiceRegistrar.
 *
 * Every entry binds a class that counts to Processes: the flow, task, case,
 * approval, appointment and portal services, and the lower-area contracts
 * those classes implement. An alias resolves to the class's own shared
 * instance, so a caller that injects the interface and one that injects the
 * class by name get the same object. The pairs live in
 * processes-service-bindings.json beside this class.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class ProcessesServiceBindings {

	/**
	 * The file of interface => the class that implements it.
	 */
	public const MAP_FILE = __DIR__ . '/processes-service-bindings.json';

	/**
	 * The decoded map, read once per request.
	 *
	 * @var array<class-string, class-string>|null
	 */
	private static ?array $map = null;

	/**
	 * The interfaces callers type against, bound to their class.
	 *
	 * @return array<class-string, class-string>
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function bindings(): array {
		if (self::$map === null) {
			self::$map = json_decode((string) file_get_contents(self::MAP_FILE), true, 2, JSON_THROW_ON_ERROR);
		}

		return self::$map;
	}//end bindings()
}//end class
