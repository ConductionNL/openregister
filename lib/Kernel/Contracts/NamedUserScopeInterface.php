<?php
/**
 * NamedUserScopeInterface: run a callable as a named user, without the object service.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use OCP\IUser;

/**
 * The named-user scope of ObjectOperationsInterface::runAs(), on its own.
 *
 * For a caller that reads through a mapper as a named user and does not need
 * the object service (building it is ~10 ms of construction): the platform
 * calendar provider lists the principal's saved views through it on every
 * calendar listing. Same behaviour as runAs(): the session subject is set
 * with setVolatileActiveUser(), a system scope is lifted for the callable,
 * and the previous user is restored afterwards, also on a throw.
 *
 * @spec openspec/specs/delegated-identity/spec.md
 */
interface NamedUserScopeInterface {

	/**
	 * Run a callable as a named user, with that user's RBAC and multitenancy.
	 *
	 * @param IUser    $user      The user to act as.
	 * @param callable $operation The operation to execute as that user.
	 *
	 * @return mixed Whatever the callable returns.
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	public function run(IUser $user, callable $operation): mixed;
}//end interface
