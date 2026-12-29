<?php

/**
 * FolderBindActor
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use Closure;
use Exception;
use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * The user a folder bind is checked for.
 *
 * Moved out of FolderManagementHandler: the explicit user, else the session
 * user, else the app's own principal inside a system operation.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/self-folder-access-control/spec.md
 */
final class FolderBindActor {
	/**
	 * User session, the acting user when none is given.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param FolderManagementHandlerServices $services    The handler's services (session, logger).
	 * @param Closure                         $fileAccount Answers the file account (FileAccountInterface|null),
	 *                                                     resolved lazily by the handler.
	 */
	public function __construct(
		FolderManagementHandlerServices $services,
		private readonly Closure $fileAccount,
	) {
		$this->userSession = $services->caller->userSession;
		$this->logger      = $services->signals->logger;
	}//end __construct()

	/**
	 * The user a folder bind is checked for: the explicit user, else the session
	 * user, else the app's own principal inside a system operation.
	 *
	 * A system operation has no user by definition, and until now that was
	 * indistinguishable here from an anonymous request. Both landed on the
	 * default-deny, so a repair step or cron job saving an object with a bound
	 * folder could not run at all: the step caught the denial, logged "could
	 * not run", and `occ upgrade` still reported success.
	 *
	 * The scope is entered from PHP code only (never from request data) —
	 * the same signal `MultiTenancyTrait::hasRbacPermission()` and
	 * `PermissionHandlerInterface::hasPermission()` already trust for exactly this
	 * reason. Recognising it resolves the app's OWN principal and then runs
	 * the SAME four checks against that principal's mount. The guard is not
	 * skipped and not widened: an anonymous request still has no principal to
	 * resolve and still falls through to the denial.
	 *
	 * @param IUser|null $currentUser Explicit acting user.
	 *
	 * @return IUser|null The acting user, or null when there is none (denied).
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	public function resolveActingUser(?IUser $currentUser): ?IUser {
		$actingUser = $currentUser ?? $this->userSession->getUser();
		if ($actingUser === null && (new SystemOperationContext())->isActive() === true) {
			$actingUser = $this->resolveSystemPrincipal();
		}

		return $actingUser;
	}//end resolveActingUser()

	/**
	 * Resolve the OpenRegister system principal for a sessionless system operation.
	 *
	 * Deliberately NOT `getUser()`: that helper prefers the session user and
	 * only falls back to the system account, which is the right precedence for
	 * file operations on behalf of a caller and the wrong one here. This method
	 * is reached only when there is no session user at all, so it asks for the
	 * app's own account directly.
	 *
	 * Returns null rather than throwing when the account cannot be resolved, so
	 * the caller falls through to its own default-deny instead of replacing a
	 * denial with a different exception.
	 *
	 * @return IUser|null The OpenRegister system account, or null when it cannot be resolved.
	 *
	 * @psalm-return   IUser|null
	 * @phpstan-return IUser|null
	 */
	private function resolveSystemPrincipal(): ?IUser {
		$fileService = ($this->fileAccount)();
		if ($fileService instanceof FileAccountInterface === false) {
			return null;
		}

		try {
			return $fileService->getUser();
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[FolderManagementHandler] System principal unavailable: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}
	}//end resolveSystemPrincipal()
}//end class
