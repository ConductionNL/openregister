<?php

/**
 * CoreMapperRegistrar: the entry Application calls to bind Core's mappers.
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
 * The one name Platform needs to bind Core's mapper interfaces, as each other area has its own mapper registrar.
 *
 * Application calls register() once, in the place DbRegistrar::register() had. The binding
 * map itself stays in DbRegistrar, which is then only named inside Core; the other areas'
 * registrars bind their maps through ServiceAliases (Kernel).
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreMapperRegistrar {

	/**
	 * Bind Core's mapper interfaces to their classes.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function register(IRegistrationContext $context): void {
		DbRegistrar::register(context: $context);
	}//end register()
}//end class
