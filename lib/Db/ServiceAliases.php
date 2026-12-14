<?php
/**
 * ServiceAliases: alias each interface of a binding map to its class.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * The one loop every area registrar binds its interface => class map through.
 *
 * It names nothing of the app, so an area registrar binds its map without naming Core's DbRegistrar.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class ServiceAliases {

	/**
	 * Alias each interface of a map to its class.
	 *
	 * @param IRegistrationContext              $context  The registration context.
	 * @param array<class-string, class-string> $bindings Interface => class.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function bind(IRegistrationContext $context, array $bindings): void {
		foreach ($bindings as $contract => $class) {
			DirectServiceAliases::alias(context: $context, alias: $contract, target: $class);
		}
	}//end bind()
}//end class
