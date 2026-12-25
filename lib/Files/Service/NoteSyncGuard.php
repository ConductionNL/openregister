<?php

/**
 * OpenRegister NoteSyncGuard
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
use OCA\OpenRegister\Exception\NoteLockedException;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCP\Comments\IComment;

/**
 * Decides whether a sync may rewrite a note: only a note that carries the draft's source id and is not locked.
 *
 * A sync's authority is bound to the source, not to a person: it may correct
 * the notes it wrote from that source, and nothing else.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-brings-a-synced-notes-text-in-line-with-its-source-req-syn-007
 */
final class NoteSyncGuard {

	/**
	 * Constructor.
	 *
	 * @param NoteLockService    $locks    Tells whether a note is locked.
	 * @param NoteVersionService $versions Keeps the text a note loses.
	 */
	public function __construct(
		private readonly NoteLockService $locks,
		private readonly NoteVersionService $versions,
	) {
	}//end __construct()

	/**
	 * Refuse a note of another source, a note written here and a locked note.
	 *
	 * @param IComment  $comment The note.
	 * @param NoteDraft $draft   The source's text, with its source id.
	 *
	 * @throws Exception With code 409 when the note carries another source id or none.
	 * @throws NoteLockedException If the note is locked.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-brings-a-synced-notes-text-in-line-with-its-source-req-syn-007
	 */
	public function assertSyncable(IComment $comment, NoteDraft $draft): void {
		$linked = ((new NoteExternalId())->field(comment: $comment)['externalId'] ?? null);
		if ($linked === null || $linked !== $draft->externalId()) {
			throw new Exception('Note is not linked to this source', 409);
		}

		if ($this->locks->isLocked(comment: $comment) === true) {
			throw new NoteLockedException(noteId: (int)$comment->getId());
		}
	}//end assertSyncable()

	/**
	 * Rewrite the note's text to the source's, keeping the old text as a version by the note's author.
	 *
	 * @param IComment  $comment The note; not saved here.
	 * @param NoteDraft $draft   The source's text, with its source id.
	 *
	 * @throws Exception With code 409 when the note carries another source id or none.
	 * @throws NoteLockedException If the note is locked.
	 *
	 * @return boolean True when the text changed and the note must be saved.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-brings-a-synced-notes-text-in-line-with-its-source-req-syn-007
	 */
	public function rewrite(IComment $comment, NoteDraft $draft): bool {
		$this->assertSyncable(comment: $comment, draft: $draft);
		$order = new NoteSyncOrder();
		if ($comment->getMessage() === $draft->message || $order->isNewer(comment: $comment, draft: $draft) === false) {
			return false;
		}

		$this->versions->record(previous: $comment, editedBy: (string)$comment->getActorId());
		$order->record(comment: $comment, draft: $draft);
		$comment->setMessage($draft->message);

		return true;
	}//end rewrite()
}//end class
