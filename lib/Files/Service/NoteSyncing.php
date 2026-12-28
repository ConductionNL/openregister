<?php

/**
 * OpenRegister NoteSyncing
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

use Exception;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAttribution;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;

/**
 * NoteService's sync write: a synced note's text brought in line with its source.
 *
 * Kept apart from NoteService, which is at its size limit; it uses the
 * service's comments manager, lock service, versions and loadComment().
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-brings-a-synced-notes-text-in-line-with-its-source-req-syn-007
 */
trait NoteSyncing {

	/**
	 * Bring a synced note's text in line with its source ({@see NoteSyncGuard}).
	 *
	 * @param int       $noteId The note.
	 * @param NoteDraft $draft  The source's text, with its source id.
	 *
	 * @return array<string, mixed> The note, with `synced` true when its text changed.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-brings-a-synced-notes-text-in-line-with-its-source-req-syn-007
	 */
	#[\Override]
	public function syncNote(int $noteId, NoteDraft $draft): array {
		$comment = $this->loadComment(noteId: $noteId);
		$changed = (new NoteSyncGuard(locks: $this->lockService, versions: $this->versions))->rewrite(comment: $comment, draft: $draft);
		if ($changed === true) {
			$this->commentsManager->save($comment);
			$this->announceEdit(comment: $comment);
		}

		return ['synced' => $changed] + $this->view->commentToArray(comment: $comment);
	}//end syncNote()

	/**
	 * File an existing note under another actor; its text and source link stay as they are.
	 *
	 * @param int             $noteId      The note.
	 * @param NoteAttribution $attribution The actor and its shown name.
	 *
	 * @throws Exception If the note does not exist (404) or the actor is blank (400).
	 *
	 * @return array<string, mixed> The note.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-adopting-a-note-can-set-its-author-req-syn-012
	 */
	#[\Override]
	public function attributeNote(int $noteId, NoteAttribution $attribution): array {
		if (trim($attribution->author->type) === '' || trim($attribution->author->id) === '') {
			throw new Exception('A note needs an author', 400);
		}

		$comment = $this->loadComment(noteId: $noteId);
		(new NoteSyncFields())->attribute(comment: $comment, attribution: $attribution);
		$this->commentsManager->save($comment);

		return $this->view->commentToArray(comment: $comment);
	}//end attributeNote()
}//end trait
