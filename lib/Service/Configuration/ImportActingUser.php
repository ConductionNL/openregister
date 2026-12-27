<?php

/**
 * ImportActingUser: who acts for an import's user-dependent operations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/import-resilient-per-entity-and-no-user-context/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Resolves the acting user for import-time object and folder operations.
 *
 * Precedence, mirroring the architecture's documented acting-user rule
 * (explicit user, then session, then fallback):
 *
 *  1. The logged-in session user, when present (HTTP request path). A real
 *     session is never overridden.
 *  2. The first member of the `admin` group (occ, installer or cron path,
 *     where there is no session).
 *  3. Any first enabled user, when the admin group cannot be used.
 *  4. `null` when none is resolvable: callers then skip only the
 *     user-dependent operation, never the whole import.
 *
 * Every collaborator is optional, exactly as on ImportHandler's setters.
 *
 * @spec openspec/specs/import-resilient-per-entity-and-no-user-context/spec.md
 */
final class ImportActingUser {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface    $logger       Logs failing lookups and an unresolvable user.
	 * @param IUserSession|null  $userSession  The session, when there is one.
	 * @param IGroupManager|null $groupManager Finds the `admin` group.
	 * @param IUserManager|null  $userManager  Finds any user as the last fallback.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?IUserSession $userSession,
		private readonly ?IGroupManager $groupManager,
		private readonly ?IUserManager $userManager
	) {
	}//end __construct()

	/**
	 * The acting user: the session user, else the first admin, else any first user, else none.
	 *
	 * @return IUser|null The resolved acting user, or null when none is available.
	 *
	 * @spec openspec/specs/import-resilient-per-entity-and-no-user-context/spec.md
	 */
	public function resolve(): ?IUser {
		// A real session user always wins - do not override authenticated callers.
		$sessionUser = $this->userSession?->getUser();
		if ($sessionUser !== null) {
			return $sessionUser;
		}

		return $this->fallback();
	}//end resolve()

	/**
	 * The acting user without a session: the first admin, else any first enabled user, else none.
	 *
	 * @return IUser|null The fallback acting user, or null when none is resolvable.
	 */
	private function fallback(): ?IUser {
		// No session (occ/installer/cron): prefer the first admin.
		$adminUser = $this->firstAdminUser();
		if ($adminUser !== null) {
			return $adminUser;
		}

		// Secondary fallback: any first enabled user.
		$anyUser = $this->firstEnabledUser();
		if ($anyUser !== null) {
			return $anyUser;
		}

		$this->logger->warning(
			message: '[ImportHandler] No acting user resolvable for import - user-dependent ops (folders) may skip',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return null;
	}//end fallback()

	/**
	 * The first member of the `admin` group; a failing lookup is logged and gives none.
	 *
	 * @return IUser|null The first admin, or null.
	 */
	private function firstAdminUser(): ?IUser {
		try {
			return $this->firstMemberOfAdminGroup();
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[ImportHandler] Failed to resolve admin acting user from admin group: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}
	}//end firstAdminUser()

	/**
	 * The first member of the `admin` group, when there is a group manager and the group has members.
	 *
	 * @return IUser|null The first admin, or null.
	 */
	private function firstMemberOfAdminGroup(): ?IUser {
		if ($this->groupManager === null) {
			return null;
		}

		$adminGroup = $this->groupManager->get('admin');
		if ($adminGroup === null) {
			return null;
		}

		$admins = $adminGroup->getUsers();
		if (count($admins) === 0) {
			return null;
		}

		return reset($admins);
	}//end firstMemberOfAdminGroup()

	/**
	 * Any first enabled user, as the secondary fallback; a failing search is logged and gives none.
	 *
	 * @return IUser|null The first user found, or null.
	 */
	private function firstEnabledUser(): ?IUser {
		try {
			return $this->firstUserFound();
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[ImportHandler] Failed to resolve any fallback acting user: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}
	}//end firstEnabledUser()

	/**
	 * The first user a user search finds, when there is a user manager.
	 *
	 * @return IUser|null The first user found, or null.
	 */
	private function firstUserFound(): ?IUser {
		if ($this->userManager === null) {
			return null;
		}

		$users = $this->userManager->search('', 1, 0);
		if (count($users) > 0) {
			return reset($users);
		}

		return null;
	}//end firstUserFound()
}//end class
