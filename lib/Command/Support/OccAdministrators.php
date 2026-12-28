<?php

/**
 * Finds the administrator an occ command's --actor names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command\Support;

use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Finds the administrator an occ command's --actor names.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
final class OccAdministrators {
	/**
	 * Constructor.
	 *
	 * @param IUserManager  $users  To find the named user.
	 * @param IGroupManager $groups To check the user is an administrator.
	 */
	public function __construct(
		private readonly IUserManager $users,
		private readonly IGroupManager $groups,
	) {
	}//end __construct()

	/**
	 * The administrator with this uid, or null when it names nobody or a non-administrator.
	 *
	 * @param string $uid The trimmed uid.
	 *
	 * @return IUser|null The administrator.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function named(string $uid): ?IUser {
		if ($uid === '') {
			return null;
		}

		$user = $this->users->get($uid);
		if ($user === null || $this->groups->isAdmin($user->getUID()) === false) {
			return null;
		}

		return $user;
	}//end named()
}//end class
