<?php

/**
 * NoteCommentView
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

use OCP\Comments\IComment;

/**
 * Turns a note's comment into the array the API returns.
 *
 * Split out of {@see NoteService}: the author's display name, whether the
 * reader wrote it, its visibility, audience and lock, its replies, and the
 * external id and sync fields of a synced note.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final readonly class NoteCommentView {

	/**
	 * The edit fields of a note nobody has edited. Every read that can afford
	 * the query replaces them through {@see withEditSummaries()}; a note that
	 * has just been created carries them as they stand, which is the truth about it.
	 *
	 * @var array<string, mixed>
	 */
	private const UNEDITED = [
		'editedAt' => null,
		'editedBy' => null,
		'editedByDisplayName' => null,
		'versionCount' => 0,
	];

	/**
	 * Constructor.
	 *
	 * @param NoteAccounts    $accounts    User session and user manager.
	 * @param NoteLockService $lockService The lock rules of a note.
	 * @param NoteMetadata    $metadata    The visibility and audience stored on the comment.
	 * @param NoteReplies     $replies     The reply fields of a note.
	 */
	public function __construct(
		private NoteAccounts $accounts,
		private NoteLockService $lockService,
		private NoteMetadata $metadata,
		private NoteReplies $replies,
	) {
	}//end __construct()

	/**
	 * Convert an IComment to a JSON-friendly array.
	 *
	 * @param IComment          $comment  The comment to convert
	 * @param array<int, mixed> $knownIds Ids of notes known to exist (the page being read), sparing a lookup per reply
	 *
	 * @return array The note in JSON-friendly format
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function commentToArray(IComment $comment, array $knownIds=[]): array {
		$actorId = $comment->getActorId();

		return [
			'id' => (int)$comment->getId(),
			'message' => $comment->getMessage(),
			'actorType' => $comment->getActorType(),
			'actorId' => $actorId,
			'actorDisplayName' => $this->actorDisplayName(comment: $comment),
			'createdAt' => $comment->getCreationDateTime()->format('c'),
			'isCurrentUser' => $this->isCurrentUser(comment: $comment),
		] + $this->accessFields(comment: $comment) + self::UNEDITED + $this->replies->fields(comment: $comment, knownIds: $knownIds)
			+ (new NoteExternalId())->field(comment: $comment) + (new NoteSyncFields())->field(comment: $comment);
	}//end commentToArray()

	/**
	 * The display name of a note's author: the account's display name for a user, the stored
	 * name for an author without an account, else the actor id itself.
	 *
	 * @param IComment $comment The note.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	private function actorDisplayName(IComment $comment): string {
		// A comment that is not stored yet, such as a test double, can still have no actor id.
		$actorId = (string) $comment->getActorId();
		if ($comment->getActorType() !== 'users') {
			return ((new NoteSyncFields())->authorName(comment: $comment) ?? $actorId);
		}

		$actorUser = $this->accounts->userManager->get($actorId);
		if ($actorUser === null) {
			return $actorId;
		}

		return $actorUser->getDisplayName();
	}//end actorDisplayName()

	/**
	 * Whether the session user wrote the note.
	 *
	 * @param IComment $comment The note.
	 *
	 * @return bool True for the author.
	 */
	private function isCurrentUser(IComment $comment): bool {
		$currentUser = $this->accounts->userSession->getUser();
		if ($currentUser === null) {
			return false;
		}

		return (new NoteSyncFields())->writtenBy(comment: $comment, userId: $currentUser->getUID());
	}//end isCurrentUser()

	/**
	 * Who may read a note and whether it is locked, as note fields.
	 *
	 * @param IComment $comment The note.
	 *
	 * @return array<string, mixed> `visibility`, `audienceGroups`, `locked`, `lockedBy`, `lockedByDisplayName`, `lockedAt`.
	 */
	private function accessFields(IComment $comment): array {
		return [
			'visibility' => $this->metadata->readVisibility(comment: $comment),
			'audienceGroups' => $this->metadata->readAudience(comment: $comment),
			'locked' => $this->lockService->isLocked(comment: $comment),
			'lockedBy' => $this->lockService->lockedBy(comment: $comment)['by'],
			'lockedByDisplayName' => $this->displayNameOf(userId: $this->lockService->lockedBy(comment: $comment)['by']),
			'lockedAt' => $this->lockService->lockedBy(comment: $comment)['at'],
		];
	}//end accessFields()

	/**
	 * A user's display name, their id when the account is gone, or null for no user.
	 *
	 * @param string|null $userId The user id.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-an-objects-notes-export-as-a-journal-sheet
	 */
	private function displayNameOf(string|null $userId): string|null {
		if ($userId === null || $userId === '') {
			return null;
		}

		$user = $this->accounts->userManager->get($userId);
		if ($user === null) {
			return $userId;
		}

		return $user->getDisplayName();
	}//end displayNameOf()
}//end class
