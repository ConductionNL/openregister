<?php

/**
 * The posting side of object notes: create a note, as the session user, the system or a named author, and link it to its source.
 *
 * Split out of NoteService, which stays the facade bound to NoteServiceInterface.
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

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Event\ObjectNoteAddedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;
use OCP\Comments\IComment;

/**
 * Creates notes on objects and links them to where they came from.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class NotePosting {

	/**
	 * The actor type of a note written with nobody signed in (createEntryNote()).
	 *
	 * @var string
	 */
	public const SYSTEM_ACTOR_TYPE = 'openregister_system';

	/**
	 * The actor id of a note written with nobody signed in.
	 *
	 * @var string
	 */
	public const SYSTEM_ACTOR_ID = 'system';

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
	}//end __construct()

	/**
	 * Create a note as the session user.
	 *
	 * @param NoteDraft $draft The note.
	 *
	 * @return array<string, mixed> The created note.
	 *
	 * @throws Exception When nobody is signed in.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	public function createNote(NoteDraft $draft): array {
		return $this->postNote(draft: $draft, author: $this->comments->sessionAuthor());
	}//end createNote()

	/**
	 * Create a note as the session user, or as the system when nobody is signed in.
	 *
	 * @param NoteDraft $draft The note.
	 *
	 * @return array<string, mixed> The created note.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function createEntryNote(NoteDraft $draft): array {
		$author = new NoteAuthor(type: self::SYSTEM_ACTOR_TYPE, id: self::SYSTEM_ACTOR_ID);
		$user = $this->comments->context->accounts->userSession->getUser();
		if ($user !== null) {
			$author = new NoteAuthor(type: 'users', id: $user->getUID());
		}

		return $this->postNote(draft: $draft, author: $author);
	}//end createEntryNote()

	/**
	 * Create a note by a named author, and announce it once it is stored.
	 *
	 * @param NoteDraft  $draft  The note.
	 * @param NoteAuthor $author Who wrote it.
	 *
	 * @return array<string, mixed> The created note.
	 *
	 * @throws Exception                                          When the author is empty.
	 * @throws \OCA\OpenRegister\Exception\EntriesClosedException If the object is closed to new entries.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 * @spec openspec/changes/archive/2026-12-05-notifications-new-notes-and-referrers/design.md
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-a-record-closes-to-new-entries-and-an-entry-can-be-withdrawn-or-locked-req-oas-006
	 */
	public function postNote(NoteDraft $draft, NoteAuthor $author): array {
		$this->assertMayPost(draft: $draft, author: $author);
		$comment = $this->storedComment(draft: $draft, author: $author);

		// After the save, so a listener never sees a note that is not stored.
		$this->comments->context->timeline->events?->dispatchTyped(
			new ObjectNoteAddedEvent(
				objectUuid: $draft->objectUuid,
				noteId: (string) $comment->getId(),
				actorType: trim($author->type),
				actorId: trim($author->id),
				visibility: $this->comments->readVisibility(comment: $comment),
				audienceGroups: $this->comments->readAudience(comment: $comment),
				message: $draft->message
			)
		);

		return $this->comments->toArray(comment: $comment);
	}//end postNote()

	/**
	 * Record where a note came from: its external id and source fields.
	 *
	 * @param int        $noteId The note id.
	 * @param NoteSource $source The source.
	 *
	 * @return array<string, mixed> The note.
	 *
	 * @throws Exception 404 when the note does not exist.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function linkNote(int $noteId, NoteSource $source): array {
		$comment = $this->comments->load(noteId: $noteId);
		(new NoteExternalId())->apply(comment: $comment, externalId: $source->externalId());
		(new NoteSyncFields())->link(comment: $comment, source: $source);
		$this->comments->store->commentsManager->save($comment);

		return $this->comments->toArray(comment: $comment);
	}//end linkNote()

	/**
	 * Refuse a note without an author, and one on a record closed to new entries.
	 *
	 * @param NoteDraft  $draft  The note.
	 * @param NoteAuthor $author Who wrote it.
	 *
	 * @return void
	 *
	 * @throws Exception                                          When the author is empty.
	 * @throws \OCA\OpenRegister\Exception\EntriesClosedException If the object is closed to new entries.
	 */
	private function assertMayPost(NoteDraft $draft, NoteAuthor $author): void {
		if (trim($author->type) === '' || trim($author->id) === '') {
			throw new Exception('A note needs an actor');
		}

		// Before anything is created: a record closed to new entries takes no note (REQ-OAS-006).
		$this->comments->context->timeline->closures?->assertOpen(objectUuid: $draft->objectUuid);
	}//end assertMayPost()

	/**
	 * Create, fill and save the comment of a new note.
	 *
	 * @param NoteDraft  $draft  The note.
	 * @param NoteAuthor $author Who wrote it.
	 *
	 * @return IComment The saved comment.
	 */
	private function storedComment(NoteDraft $draft, NoteAuthor $author): IComment {
		$comment = $this->comments->store->commentsManager->create(trim($author->type), trim($author->id), NoteComments::OBJECT_TYPE, $draft->objectUuid);
		$this->applyDraft(comment: $comment, draft: $draft);
		$this->comments->store->commentsManager->save($comment);

		return $comment;
	}//end storedComment()

	/**
	 * Write a draft's place in its conversation, text, visibility and audience onto a new comment.
	 *
	 * @param IComment  $comment The new comment.
	 * @param NoteDraft $draft   The note.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a note for named groups is made public.
	 */
	private function applyDraft(IComment $comment, NoteDraft $draft): void {
		$visibility = $draft->visibility;
		if ($draft->parentId !== null) {
			$visibility = $this->replies()->attach(reply: $comment, draft: $draft);
		}

		$comment->setMessage($draft->message);
		$comment->setVerb('comment');
		$this->comments->applyVisibility(comment: $comment, visibility: $visibility);
		$audience = $this->audienceOf(draft: $draft);
		if ($audience !== [] && $this->comments->context->timeline->visibility->normalise(value: $visibility) === NoteDraft::PUBLIC_VISIBILITY) {
			throw new InvalidArgumentException('A note for named groups is internal and cannot be public');
		}

		$this->applyAudience(comment: $comment, groups: $audience);
		(new NoteSyncFields())->apply(comment: $comment, draft: $draft);
	}//end applyDraft()

	/**
	 * Write the groups a note is restricted to into a comment's metadata.
	 *
	 * @param IComment      $comment The comment.
	 * @param array<string> $groups  The group ids; none leaves the metadata alone.
	 *
	 * @return void
	 */
	private function applyAudience(IComment $comment, array $groups): void {
		if ($groups === []) {
			return;
		}

		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false) {
			$metaData = [];
		}

		$metaData[NoteComments::AUDIENCE_KEY] = array_values($groups);
		$comment->setMetaData($metaData);
	}//end applyAudience()

	/**
	 * The groups a new note is restricted to: the ones named, else its parent's.
	 *
	 * @param NoteDraft $draft The note.
	 *
	 * @return array<int, string> The group ids.
	 */
	private function audienceOf(NoteDraft $draft): array {
		if ($draft->audienceGroups !== [] || $draft->parentId === null) {
			return $draft->audienceGroups;
		}

		$parent = $this->comments->find(noteId: $draft->parentId);
		if ($parent === null) {
			return [];
		}

		return $this->comments->readAudience(comment: $parent);
	}//end audienceOf()

	/**
	 * The thread helpers of a note: its place in a conversation and its replies.
	 *
	 * @return NoteReplies The helpers.
	 */
	private function replies(): NoteReplies {
		return new NoteReplies(commentsManager: $this->comments->store->commentsManager, visibility: $this->comments->context->timeline->visibility);
	}//end replies()
}//end class
