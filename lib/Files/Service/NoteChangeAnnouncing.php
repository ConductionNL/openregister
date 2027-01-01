<?php

/**
 * OpenRegister NoteChangeAnnouncing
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use OCA\OpenRegister\Event\ObjectNoteChangedEvent;
use OCP\Comments\IComment;

/**
 * NoteService's announcement of an edited or deleted note (ObjectNoteChangedEvent).
 *
 * Kept apart from NoteService, which is at its size limit; it uses the
 * service's timeline dispatcher and NoteMetadata::readVisibility().
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
 */
trait NoteChangeAnnouncing {

	/**
	 * Announce a stored edit of a note.
	 *
	 * @param IComment $comment The note, as it was stored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
	 */
	private function announceEdit(IComment $comment): void {
		$this->announceChange(comment: $comment, change: ObjectNoteChangedEvent::EDITED);
	}//end announceEdit()

	/**
	 * Announce a deleted note.
	 *
	 * @param IComment $comment The note, as it was before the delete.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
	 */
	private function announceDelete(IComment $comment): void {
		$this->announceChange(comment: $comment, change: ObjectNoteChangedEvent::DELETED);
	}//end announceDelete()

	/**
	 * Announce a stored change to a note; nothing is announced without a dispatcher.
	 *
	 * @param IComment $comment The note, as it was stored (or before it was deleted).
	 * @param string   $change  ObjectNoteChangedEvent::EDITED or ::DELETED.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
	 */
	private function announceChange(IComment $comment, string $change): void {
		$this->timeline->events?->dispatchTyped(
			new ObjectNoteChangedEvent(
				objectUuid: (string)$comment->getObjectId(),
				note: [
					'noteId'     => (string)$comment->getId(),
					'change'     => $change,
					'visibility' => $this->metadata->readVisibility(comment: $comment),
				]
			)
		);
	}//end announceChange()
}//end trait
