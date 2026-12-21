<?php

/**
 * OpenRegister note accounts
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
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

namespace OCA\OpenRegister\Files\Service;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * The accounts a note service answers for: the current user and the display-name lookup.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class NoteAccounts {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IUserSession $userSession User session for current user context.
	 * @param IUserManager $userManager User manager for display name resolution.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly IUserManager $userManager,
	) {
	}//end __construct()

	/**
	 * The display name of a note's author: the account's display name, or the actor id itself.
	 *
	 * @param string|null $actorId The actor id.
	 *
	 * @return string|null The display name.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function actorDisplayName(?string $actorId): ?string {
		$actorUser = $this->userManager->get($actorId);
		if ($actorUser === null) {
			return $actorId;
		}

		return $actorUser->getDisplayName();
	}//end actorDisplayName()

	/**
	 * Whether the session user wrote the note.
	 *
	 * @param string|null $actorId The note's actor id.
	 *
	 * @return bool True for the author.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function isCurrentUser(?string $actorId): bool {
		$currentUser = $this->userSession->getUser();
		if ($currentUser === null) {
			return false;
		}

		return $currentUser->getUID() === $actorId;
	}//end isCurrentUser()

	/**
	 * A user's display name, their id when the account is gone, or null for no user.
	 *
	 * @param string|null $userId The user id.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-an-objects-notes-export-as-a-journal-sheet
	 */
	public function displayNameOf(?string $userId): ?string {
		if ($userId === null || $userId === '') {
			return null;
		}

		$user = $this->userManager->get($userId);
		if ($user === null) {
			return $userId;
		}

		return $user->getDisplayName();
	}//end displayNameOf()

	/**
	 * The session user as a note author.
	 *
	 * @throws Exception If no user is logged in.
	 *
	 * @return NoteAuthor The author.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function sessionAuthor(): NoteAuthor {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new Exception('No user logged in');
		}

		return new NoteAuthor(type: 'users', id: $user->getUID());
	}//end sessionAuthor()

	/**
	 * The author of an entry note: the signed-in user, or the system actor when nobody is.
	 *
	 * @return NoteAuthor
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function entryAuthor(): NoteAuthor {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new NoteAuthor(type: NoteService::SYSTEM_ACTOR_TYPE, id: NoteService::SYSTEM_ACTOR_ID);
		}

		return new NoteAuthor(type: 'users', id: $user->getUID());
	}//end entryAuthor()
}//end class
