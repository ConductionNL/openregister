<?php

/**
 * PlatformMapperRegistrar: the entry that binds the Platform area's mapper interfaces.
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

use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Binds the interfaces of the Platform area's mappers: feedback and
 * translations.
 *
 * Application names this class only; the map lives in
 * PlatformMapperBindings, inside the area. An interface of a lower area that
 * a Platform class implements is bound here as well, so no lower registrar
 * names it.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class PlatformMapperRegistrar {

	/**
	 * The interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = PlatformMapperBindings::BINDINGS;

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
		(new DirectServiceAliases())->aliasAll(context: $context, bindings: PlatformMapperBindings::BINDINGS);
	}//end register()
}//end class
