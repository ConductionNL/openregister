<?php

/**
 * The change side of object notes: edit, lock, delete, and the sync rewrites.
 *
 * Split out of NoteService, which stays the facade bound to NoteServiceInterface.
 * It hosts the NoteSyncing and NoteChangeAnnouncing traits, which read the
 * shared collaborators by the property and method names below.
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
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use OCA\OpenRegister\Exception\NoteEditForbiddenException;
use OCA\OpenRegister\Exception\NoteLockedException;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;

/**
 * Edits, locks and deletes notes, and rewrites synced ones.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class NoteEditing implements NoteSyncWrites {
	use NoteSyncing;
	use NoteChangeAnnouncing;

	/**
	 * Comments manager, read by the traits.
	 *
	 * @var ICommentsManager
	 */
	protected readonly ICommentsManager $commentsManager;

	/**
	 * The lock rules of a note, read by the traits.
	 *
	 * @var NoteLockService
	 */
	protected readonly NoteLockService $lockService;

	/**
	 * What a note said before, read by the traits.
	 *
	 * @var NoteVersionService
	 */
	protected readonly NoteVersionService $versions;

	/**
	 * The visibility flag and the optional announcement, read by the traits.
	 *
	 * @var NoteTimeline
	 */
	protected readonly NoteTimeline $timeline;

	/**
	 * Constructor.
	 *
	 * @param NoteComments $comments The comment side every note operation shares.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly NoteComments $comments,
	) {
		$this->commentsManager = $comments->store->commentsManager;
		$this->lockService = $comments->lockService;
		$this->versions = $comments->store->versions;
		$this->timeline = $comments->context->timeline;
	}//end __construct()

	/**
	 * Edit a note's text and visibility, keeping what it said before.
	 *
	 * @param int      $noteId The note id.
	 * @param NoteEdit $edit   The new text, the new visibility and the manage right.
	 *
	 * @return array<string, mixed> The edited note.
	 *
	 * @throws NoteLockedException        When the note is locked.
	 * @throws NoteEditForbiddenException When the caller may not make this edit.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function editNote(int $noteId, NoteEdit $edit): array {
		$userId = $this->comments->sessionAuthor()->id;
		$comment = $this->comments->readable(noteId: $noteId);
		$this->assertMayEdit(comment: $comment, edit: $edit);

		if ($edit->message !== null) {
			$this->comments->store->versions->record(previous: $comment, editedBy: $userId);

			$comment->setMessage($edit->message);
		}

		if ($edit->visibility !== null) {
			$this->comments->applyVisibility(comment: $comment, visibility: $edit->visibility);
		}

		$this->comments->store->commentsManager->save($comment);
		$this->announceEdit(comment: $comment);

		return $this->comments->withEditSummaries(notes: [$this->comments->toArray(comment: $comment)])[0];
	}//end editNote()

	/**
	 * Lock a note, so it can no longer be edited or deleted.
	 *
	 * @param int  $noteId    The note id.
	 * @param bool $mayManage Whether the caller manages the object.
	 *
	 * @return array<string, mixed> The locked note.
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-a-note-can-be-locked-and-a-locked-note-is-immutable
	 */
	public function lockNote(int $noteId, bool $mayManage): array {
		$comment = $this->comments->lockService->apply(noteId: $noteId, mayManage: $mayManage);

		return $this->comments->withEditSummaries(notes: [$this->comments->toArray(comment: $comment)])[0];
	}//end lockNote()

	/**
	 * Delete a note and its history; a locked note stays.
	 *
	 * @param int $noteId The note id.
	 *
	 * @return void
	 *
	 * @throws NoteLockedException When the note is locked.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-9
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-a-note-can-be-locked-and-a-locked-note-is-immutable
	 */
	public function deleteNote(int $noteId): void {
		// A locked note is the record of what was said; it is not removed.
		$comment = $this->comments->load(noteId: $noteId);
		if ($this->comments->lockService->isLocked(comment: $comment) === true) {
			throw new NoteLockedException(noteId: $noteId);
		}

		$this->comments->store->commentsManager->delete((string)$noteId);
		$this->announceDelete(comment: $comment);

		// The note is gone, so its history has nothing left to belong to.
		$this->comments->store->versions->forget(noteIds: [$noteId]);
	}//end deleteNote()

	/**
	 * Refuse an edit of a locked note, a public edit of a group note, and a text edit by someone else.
	 *
	 * @param IComment $comment The note's comment.
	 * @param NoteEdit $edit    The edit; the editor is the session user.
	 *
	 * @return void
	 *
	 * @throws NoteLockedException        When the note is locked.
	 * @throws NoteEditForbiddenException When the caller may not make this edit.
	 */
	private function assertMayEdit(IComment $comment, NoteEdit $edit): void {
		if ($this->comments->lockService->isLocked(comment: $comment) === true) {
			throw new NoteLockedException(noteId: (int) $comment->getId());
		}

		if ($this->makesGroupNotePublic(comment: $comment, edit: $edit) === true) {
			throw new NoteEditForbiddenException();
		}

		if ($this->rewritesAnotherAuthor(comment: $comment, edit: $edit) === true) {
			throw new NoteEditForbiddenException();
		}
	}//end assertMayEdit()

	/**
	 * Whether an edit changes the text of a note someone else wrote, without the right to manage the object.
	 *
	 * @param IComment $comment The note's comment.
	 * @param NoteEdit $edit    The edit; the editor is the session user.
	 *
	 * @return bool True when the edit is refused for that reason.
	 */
	private function rewritesAnotherAuthor(IComment $comment, NoteEdit $edit): bool {
		if ($edit->message === null || $edit->mayManage === true) {
			return false;
		}

		return (new NoteSyncFields())->writtenBy(comment: $comment, userId: $this->comments->sessionAuthor()->id) === false;
	}//end rewritesAnotherAuthor()

	/**
	 * Whether an edit would make a note for named groups public.
	 *
	 * A note for named groups stays internal: making it public would hand it
	 * to every reader the groups were named to keep out.
	 *
	 * @param IComment $comment The note's comment.
	 * @param NoteEdit $edit    The edit.
	 *
	 * @return bool True when the edit is refused for that reason.
	 */
	private function makesGroupNotePublic(IComment $comment, NoteEdit $edit): bool {
		if ($edit->visibility === null || $this->comments->readAudience(comment: $comment) === []) {
			return false;
		}

		return $this->comments->context->timeline->visibility->normalise(value: $edit->visibility) === NoteDraft::PUBLIC_VISIBILITY;
	}//end makesGroupNotePublic()

	/**
	 * Load a note's comment for the traits, or answer 404.
	 *
	 * @param int $noteId The note id.
	 *
	 * @return IComment The comment.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	protected function loadComment(int $noteId): IComment {
		return $this->comments->load(noteId: $noteId);
	}//end loadComment()

	/**
	 * Map a comment to a note array for the traits.
	 *
	 * @param IComment $comment The comment.
	 *
	 * @return array<string, mixed> The note.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	protected function commentToArray(IComment $comment): array {
		return $this->comments->toArray(comment: $comment);
	}//end commentToArray()

	/**
	 * A note's visibility for the traits.
	 *
	 * @param IComment $comment The comment.
	 *
	 * @return string The visibility.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	protected function readVisibility(IComment $comment): string {
		return $this->comments->readVisibility(comment: $comment);
	}//end readVisibility()
}//end class
