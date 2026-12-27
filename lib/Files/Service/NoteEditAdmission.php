<?php

/**
 * OpenRegister NoteEditAdmission
 *
 * Whether an edit of a note may go through: not on a locked note, never making a
 * group note public, and a text rewrite only by its author or a manager of the object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use OCA\OpenRegister\Exception\NoteEditForbiddenException;
use OCA\OpenRegister\Exception\NoteLockedException;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;
use OCP\Comments\IComment;

/**
 * Refuses the edits of a note that may not go through.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class NoteEditAdmission {

	/**
	 * Constructor.
	 *
	 * @param NoteLockService         $lockService Tells whether a note is locked.
	 * @param ObjectTimelineInterface $visibility  Normalises the internal/public flag.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly NoteLockService $lockService,
		private readonly ObjectTimelineInterface $visibility,
	) {
	}//end __construct()

	/**
	 * Refuse an edit of a locked note, an edit that makes a group note public, and a text edit by
	 * someone who neither wrote the note nor manages the object.
	 *
	 * @param IComment     $comment  The note.
	 * @param NoteEdit     $edit     The edit.
	 * @param string       $userId   The editor.
	 * @param int          $noteId   The note id.
	 * @param list<string> $audience The groups the note is for; empty for a note without named groups.
	 *
	 * @return void
	 *
	 * @throws NoteLockedException If the note is locked.
	 * @throws NoteEditForbiddenException If the edit widens a group note or the editor may not rewrite the text.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function assertMayEdit(IComment $comment, NoteEdit $edit, string $userId, int $noteId, array $audience): void {
		if ($this->lockService->isLocked(comment: $comment) === true) {
			throw new NoteLockedException(noteId: $noteId);
		}

		if ($this->makesGroupNotePublic(edit: $edit, audience: $audience) === true
			|| self::rewritesSomeoneElsesText(comment: $comment, edit: $edit, userId: $userId) === true
		) {
			throw new NoteEditForbiddenException();
		}
	}//end assertMayEdit()

	/**
	 * Whether the edit makes a note for named groups public.
	 *
	 * A note for named groups stays internal: making it public would hand it to every
	 * reader the groups were named to keep out.
	 *
	 * @param NoteEdit     $edit     The edit.
	 * @param list<string> $audience The groups the note is for.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function makesGroupNotePublic(NoteEdit $edit, array $audience): bool {
		return $audience !== [] && $edit->visibility !== null
			&& $this->visibility->normalise(value: $edit->visibility) === NoteDraft::PUBLIC_VISIBILITY;
	}//end makesGroupNotePublic()

	/**
	 * Whether the edit rewrites the text of a note the editor neither wrote nor may manage.
	 *
	 * @param IComment $comment The note.
	 * @param NoteEdit $edit    The edit.
	 * @param string   $userId  The editor.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private static function rewritesSomeoneElsesText(IComment $comment, NoteEdit $edit, string $userId): bool {
		return $edit->message !== null
			&& (new NoteSyncFields())->writtenBy(comment: $comment, userId: $userId) === false
			&& $edit->mayManage === false;
	}//end rewritesSomeoneElsesText()
}//end class
