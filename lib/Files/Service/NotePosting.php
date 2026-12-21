<?php

/**
 * OpenRegister note posting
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
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\Comments\NotFoundException as CommentsNotFoundException;

/**
 * Stores a new note: checks it may be posted, then writes the comment with
 * its message, visibility and audience.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class NotePosting {

	/**
	 * Build the posting step.
	 *
	 * @param ICommentsManager $commentsManager The comments the notes are stored as.
	 * @param NoteTimeline     $timeline        Visibility, closures and audience checks.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly ICommentsManager $commentsManager,
		private readonly NoteTimeline $timeline,
	) {
	}//end __construct()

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
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function store(NoteDraft $draft, NoteAuthor $author): IComment {
		$this->assertMayPost(draft: $draft, author: $author);
		$comment = $this->commentsManager->create(trim($author->type), trim($author->id), NoteService::OBJECT_TYPE, $draft->objectUuid);
		$this->applyDraft(comment: $comment, draft: $draft);
		$this->commentsManager->save($comment);

		return $comment;
	}//end store()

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
			$replies    = new NoteReplies(commentsManager: $this->commentsManager, visibility: $this->timeline->visibility);
			$visibility = $replies->attach(reply: $comment, draft: $draft);
		}

		$comment->setMessage($draft->message);
		$comment->setVerb('comment');
		$this->metaData()->applyVisibility(comment: $comment, visibility: $visibility);
		$audience = $this->audienceOf(draft: $draft);
		if ($audience !== [] && $this->timeline->visibility->normalise(value: $visibility) === NoteDraft::PUBLIC_VISIBILITY) {
			throw new InvalidArgumentException('A note for named groups is internal and cannot be public');
		}

		$this->metaData()->applyAudience(comment: $comment, groups: $audience);
		$this->metaData()->applyExternalId(comment: $comment, externalId: $draft->externalId());
	}//end applyDraft()

	/**
	 * The groups a new note is restricted to: the ones named, else its parent's.
	 *
	 * A reply to a note for named groups stays inside those groups, so a
	 * conversation never leaks out of its audience one reply at a time.
	 *
	 * @param NoteDraft $draft The note being written.
	 *
	 * @return array<int, string> The groups, empty for none.
	 */
	private function audienceOf(NoteDraft $draft): array {
		if ($draft->audienceGroups !== [] || $draft->parentId === null) {
			return $draft->audienceGroups;
		}

		try {
			$parent = $this->commentsManager->get((string)$draft->parentId);
		} catch (CommentsNotFoundException $e) {
			return [];
		}

		return $this->metaData()->readAudience(comment: $parent);
	}//end audienceOf()

	/**
	 * The metadata reader and writer over the timeline's visibility.
	 *
	 * @return NoteMetaData
	 */
	private function metaData(): NoteMetaData {
		return new NoteMetaData(visibility: $this->timeline->visibility);
	}//end metaData()
}//end class
