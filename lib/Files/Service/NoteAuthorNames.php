<?php

/**
 * The names on a note: the author's display name and whether the reader wrote it.
 *
 * Split off NoteService so the note's shape and the account lookups stay apart.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;

/**
 * Display names of note authors and lockers, read from the accounts.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class NoteAuthorNames {

	/**
	 * Constructor.
	 *
	 * @param NoteAccounts $accounts User session and user manager.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly NoteAccounts $accounts,
	) {
	}//end __construct()

	/**
	 * The display name of a note's author: the account's display name, or the actor id itself.
	 *
	 * @param string|null $actorId The actor id.
	 *
	 * @return string|null The display name.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function actorName(?string $actorId): ?string {
		$actorUser = $this->accounts->userManager->get($actorId);
		if ($actorUser === null) {
			return $actorId;
		}

		return $actorUser->getDisplayName();
	}//end actorName()

	/**
	 * Whether the session user wrote the note.
	 *
	 * @param string|null $actorId The note's actor id.
	 *
	 * @return bool True for the author.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function isCurrentUser(?string $actorId): bool {
		$currentUser = $this->accounts->userSession->getUser();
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
	public function nameOf(?string $userId): ?string {
		if ($userId === null || $userId === '') {
			return null;
		}

		$user = $this->accounts->userManager->get($userId);
		if ($user === null) {
			return $userId;
		}

		return $user->getDisplayName();
	}//end nameOf()

	/**
	 * The session user as a note author.
	 *
	 * @throws Exception If no user is logged in.
	 *
	 * @return NoteAuthor The author.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function sessionAuthor(): NoteAuthor {
		$user = $this->accounts->userSession->getUser();
		if ($user === null) {
			throw new Exception('No user logged in');
		}

		return new NoteAuthor(type: 'users', id: $user->getUID());
	}//end sessionAuthor()

	/**
	 * The author of a note written by the system: the signed-in user when there is one, else the system actor.
	 *
	 * @return NoteAuthor The author.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function entryAuthor(): NoteAuthor {
		$user = $this->accounts->userSession->getUser();
		if ($user === null) {
			return new NoteAuthor(type: NoteService::SYSTEM_ACTOR_TYPE, id: NoteService::SYSTEM_ACTOR_ID);
		}

		return new NoteAuthor(type: 'users', id: $user->getUID());
	}//end entryAuthor()

}//end class
