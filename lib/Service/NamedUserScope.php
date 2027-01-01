<?php

/**
 * NamedUserScope — run a callable as a named user, without the object service.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/delegated-identity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\NamedUserScopeInterface;
use OCP\IUser;
use OCP\IUserSession;
use OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface;

/**
 * The same named-user scope as ObjectOperationsInterface::runAs(), for callers
 * that read through a mapper and do not need the object service.
 *
 * ObjectService::runAs() sets the session subject with setVolatileActiveUser(),
 * lifts a system scope for the callable and restores the previous user in a
 * finally. This does exactly that. It exists because building ObjectService
 * costs ~10 ms of dependency construction, and a caller such as the platform
 * calendar provider, which Nextcloud builds on every calendar listing to read
 * the principal's saved views, would otherwise pay it for one mapper read.
 *
 * This narrows rather than elevates: the callable sees what the named user may
 * see, also inside a system-operation scope.
 *
 * @spec openspec/specs/delegated-identity/spec.md
 */
final class NamedUserScope implements NamedUserScopeInterface {

	/**
	 * The system-operation scope; null on an instance built without its constructor.
	 *
	 * @var SystemOperationContextInterface|null
	 */
	private ?SystemOperationContextInterface $systemScope = null;

	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession The session whose active user is set for the callable.
	 * @param SystemOperationContextInterface|null $systemScope The system-operation scope.
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		?SystemOperationContextInterface $systemScope = null,
	) {
		$this->systemScope = $systemScope;

	}//end __construct()

	/**
	 * Run a callable as a named user, with that user's RBAC and multitenancy.
	 *
	 * Uses setVolatileActiveUser(), not setUser(): no PHP session is written, so a
	 * dying request leaves no acting identity behind (see ObjectService::runAs).
	 *
	 * @param IUser    $user      The user to act as.
	 * @param callable $operation The operation to execute as that user.
	 *
	 * @return mixed Whatever the callable returns.
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function run(IUser $user, callable $operation): mixed {
		$previousUser = $this->userSession->getUser();
		$this->userSession->setVolatileActiveUser($user);

		try {
			// A system scope would otherwise answer every check for the named user.
			return ($this->systemScope ?? new SystemOperationContext())->suspend($operation);
		} finally {
			// ALWAYS restore the PREVIOUS user, also on a throw, so nesting composes.
			$this->userSession->setVolatileActiveUser($previousUser);
		}
	}//end run()
}//end class
