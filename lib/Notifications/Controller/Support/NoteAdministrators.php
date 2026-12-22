<?php

/**
 * OpenRegister note administrators
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Notifications\Controller\Support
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

namespace OCA\OpenRegister\Notifications\Controller\Support;

use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Tells whether the caller is a Nextcloud administrator.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-an-administrator-links-a-note-to-its-source-through-the-note-api-req-syn-008
 */
final class NoteAdministrators {
	/**
	 * Constructor.
	 *
	 * @param IGroupManager $groupManager Knows the admin group.
	 * @param IUserSession  $userSession  The caller.
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Whether the signed-in caller is an administrator; false without a caller.
	 *
	 * @return boolean True for an administrator.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-an-administrator-links-a-note-to-its-source-through-the-note-api-req-syn-008
	 */
	public function callerIsAdministrator(): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		return $this->groupManager->isAdmin($user->getUID());
	}//end callerIsAdministrator()
}//end class
