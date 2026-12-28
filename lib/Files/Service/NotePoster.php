<?php

/**
 * NotePoster
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;

/**
 * Stores a new note from its draft and announces it.
 *
 * Split out of {@see NoteService}, which turns the stored comment into its
 * array. This class does the actor and closure checks, stores the comment with
 * its message, visibility, audience, reply parent and sync fields, and
 * dispatches the ObjectNoteAddedEvent after the save.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final readonly class NotePoster {

	/**
	 * Constructor.
	 *
	 * @param ICommentsManager $commentsManager Comments manager for CRUD operations.
	 * @param NoteTimeline     $timeline        The visibility flag, the announcement and the closure check.
	 * @param NoteMetadata     $metadata        The visibility and audience stored on the comment.
	 * @param NoteReplies      $replies         The reply parent of a draft.
	 */
	public function __construct(
		private ICommentsManager $commentsManager,
		private NoteTimeline $timeline,
		private NoteMetadata $metadata,
		private NoteReplies $replies,
	) {
	}//end __construct()

	/**
	 * Write a note on an object under the given author.
	 *
	 * An access link is not an account, and the whole value of the audit trail
	 * is that a comment left through a link says so. Nextcloud's comments carry
	 * an actor TYPE beside the actor id for exactly this reason, so a note left
	 * through a link is written as the link rather than as whoever minted it.
	 * The author is decided by the caller and is visible at that call site.
	 *
	 * @param NoteDraft  $draft  The object, the text and the requested visibility.
	 * @param NoteAuthor $author The actor the note is filed under, e.g. type `users` or `openregister_links`.
	 *
	 * @throws Exception If the author is blank.
	 * @throws \OCA\OpenRegister\Exception\EntriesClosedException If the object is closed to new entries.
	 *
	 * @return IComment The stored comment.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 * @spec openspec/changes/archive/2026-12-05-notifications-new-notes-and-referrers/design.md
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-a-record-closes-to-new-entries-and-an-entry-can-be-withdrawn-or-locked-req-oas-006
	 */
	public function post(NoteDraft $draft, NoteAuthor $author): IComment {
		$this->assertMayPost(draft: $draft, author: $author);
		$comment = $this->storedComment(draft: $draft, author: $author);

		// After the save, so a listener never sees a note that is not stored.
		$this->timeline->announceAdded(draft: $draft, author: $author, comment: $comment, metadata: $this->metadata);

		return $comment;
	}//end post()

	/**
	 * Refuse a note without an author, and one on a record closed to new entries.
	 *
	 * @param NoteDraft  $draft  The note.
	 * @param NoteAuthor $author Its author.
	 *
	 * @throws Exception If the author is blank.
	 * @throws \OCA\OpenRegister\Exception\EntriesClosedException If the object is closed to new entries.
	 *
	 * @return void
	 */
	private function assertMayPost(NoteDraft $draft, NoteAuthor $author): void {
		if (trim($author->type) === '' || trim($author->id) === '') {
			throw new Exception('A note needs an actor');
		}

		// Before anything is created: a record closed to new entries takes no note (REQ-OAS-006).
		$this->timeline->closures?->assertOpen(objectUuid: $draft->objectUuid);
	}//end assertMayPost()

	/**
	 * Create and save the comment a draft describes.
	 *
	 * @param NoteDraft  $draft  The note.
	 * @param NoteAuthor $author Its author.
	 *
	 * @throws InvalidArgumentException If a note for named groups is asked to be public.
	 *
	 * @return IComment The saved comment.
	 */
	private function storedComment(NoteDraft $draft, NoteAuthor $author): IComment {
		$comment = $this->commentsManager->create(trim($author->type), trim($author->id), NoteReplies::OBJECT_TYPE, $draft->objectUuid);
		$this->applyDraft(comment: $comment, draft: $draft);
		$this->commentsManager->save($comment);

		return $comment;
	}//end storedComment()

	/**
	 * Write a draft's place in its conversation, text, visibility and audience onto a new comment.
	 *
	 * @param IComment  $comment The new comment.
	 * @param NoteDraft $draft   The note.
	 *
	 * @throws InvalidArgumentException If a note for named groups is asked to be public.
	 *
	 * @return void
	 */
	private function applyDraft(IComment $comment, NoteDraft $draft): void {
		$visibility = $draft->visibility;
		if ($draft->parentId !== null) {
			$visibility = $this->replies->attach(reply: $comment, draft: $draft);
		}

		$comment->setMessage($draft->message);
		$comment->setVerb('comment');
		$this->metadata->applyVisibility(comment: $comment, visibility: $visibility);
		$audience = $this->replies->audienceOf(draft: $draft, metadata: $this->metadata);
		if ($audience !== [] && $this->timeline->visibility->normalise(value: $visibility) === NoteDraft::PUBLIC_VISIBILITY) {
			throw new InvalidArgumentException('A note for named groups is internal and cannot be public');
		}

		$this->metadata->applyAudience(comment: $comment, groups: $audience);
		(new NoteSyncFields())->apply(comment: $comment, draft: $draft);
	}//end applyDraft()
}//end class
