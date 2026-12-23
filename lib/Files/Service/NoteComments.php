<?php

/**
 * The comment side of a note: load it, read its flags and give it its array shape.
 *
 * A note is a Nextcloud comment with objectType "openregister". This class owns
 * what every note operation shares: loading a comment, the visibility and
 * audience flags in its metadata, the reader's right to see it, and the array a
 * caller gets back. NoteReading, NotePosting and NoteEditing build on it, and
 * NoteService is the facade over those three.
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
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\Comments\NotFoundException as CommentsNotFoundException;

/**
 * Loads note comments, reads and writes their flags, and maps them to arrays.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class NoteComments {

	/**
	 * The objectType used for OpenRegister comments.
	 *
	 * @var string
	 */
	public const OBJECT_TYPE = 'openregister';

	/**
	 * The key the visibility flag is stored under in the comment's metadata.
	 *
	 * @var string
	 */
	private const VISIBILITY_KEY = 'visibility';

	/**
	 * The key the groups a note is restricted to are stored under in the comment's metadata.
	 *
	 * @var string
	 */
	public const AUDIENCE_KEY = 'audienceGroups';

	/**
	 * The edit fields of a note nobody has edited; withEditSummaries() replaces them.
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
	 * The lock rules of a note, built from the comments manager and the accounts (openregister#5146).
	 *
	 * @var NoteLockService
	 */
	public readonly NoteLockService $lockService;

	/**
	 * Constructor.
	 *
	 * @param ICommentsManager   $commentsManager Comments manager for CRUD operations
	 * @param NoteAccounts       $accounts        User session and user manager
	 * @param NoteVersionService $versions        Keeps and reads what a note said before
	 * @param NoteTimeline       $timeline        The visibility flag, and the optional announcement, closure check and reader's groups
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ICommentsManager $commentsManager,
		public readonly NoteAccounts $accounts,
		public readonly NoteVersionService $versions,
		public readonly NoteTimeline $timeline,
	) {
		$this->lockService = new NoteLockService(commentsManager: $commentsManager, accounts: $accounts);
	}//end __construct()

	/**
	 * Load a note's comment, or answer 404 when there is none.
	 *
	 * @param int $noteId The note id.
	 *
	 * @return IComment The comment.
	 *
	 * @throws Exception 404 when the note does not exist.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function load(int $noteId): IComment {
		try {
			return $this->commentsManager->get((string)$noteId);
		} catch (CommentsNotFoundException $e) {
			throw new Exception('Note not found', 404);
		}
	}//end load()

	/**
	 * Load a note's comment, or answer 404 when there is none or the reader may not see it.
	 *
	 * @param int $noteId The note id.
	 *
	 * @return IComment The comment.
	 *
	 * @throws Exception 404 when the note does not exist or is not for this reader.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function readable(int $noteId): IComment {
		$comment = $this->load(noteId: $noteId);
		if ($this->mayReadNote(note: ['audienceGroups' => $this->readAudience(comment: $comment)]) === false) {
			throw new Exception('Note not found', 404);
		}

		return $comment;
	}//end readable()

	/**
	 * Load a comment without the 404 translation, or null when there is none.
	 *
	 * @param int $noteId The note id.
	 *
	 * @return IComment|null The comment, or null.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function find(int $noteId): ?IComment {
		try {
			return $this->commentsManager->get((string)$noteId);
		} catch (CommentsNotFoundException $e) {
			return null;
		}
	}//end find()

	/**
	 * Whether the current reader may see a note array.
	 *
	 * @param array<string, mixed> $note The note.
	 *
	 * @return bool True when it may be read.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function mayReadNote(array $note): bool {
		$groups = ($note['audienceGroups'] ?? []);
		if ($groups === []) {
			return true;
		}

		return $this->timeline->audience?->mayReadGroups(audience: $groups) === true;
	}//end mayReadNote()

	/**
	 * The session user as a note author.
	 *
	 * @return NoteAuthor The author.
	 *
	 * @throws Exception When nobody is signed in.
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
	 * The thread helpers of a note: its place in a conversation and its replies.
	 *
	 * @return NoteReplies The helpers.
	 */
	private function replies(): NoteReplies {
		return new NoteReplies(commentsManager: $this->commentsManager, visibility: $this->timeline->visibility);
	}//end replies()

	/**
	 * Write the visibility flag into a comment's metadata, keeping its other keys.
	 *
	 * @param IComment    $comment    The comment.
	 * @param string|null $visibility The visibility; null is the default.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function applyVisibility(IComment $comment, ?string $visibility): void {
		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false) {
			$metaData = [];
		}

		$metaData[self::VISIBILITY_KEY] = $this->timeline->visibility->normalise(value: $visibility);
		$comment->setMetaData($metaData);
	}//end applyVisibility()

	/**
	 * The groups a note is restricted to; none means everyone who may read the object.
	 *
	 * @param IComment $comment The comment.
	 *
	 * @return array<int, string> The group ids.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function readAudience(IComment $comment): array {
		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false || is_array($metaData[self::AUDIENCE_KEY] ?? null) === false) {
			return [];
		}

		return array_values(array_filter(array_map('strval', $metaData[self::AUDIENCE_KEY]), fn (string $group): bool => $group !== ''));
	}//end readAudience()

	/**
	 * A note's visibility, normalised; a note without the flag is the default.
	 *
	 * @param IComment $comment The comment.
	 *
	 * @return string The visibility.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function readVisibility(IComment $comment): string {
		$metaData = $comment->getMetaData();
		$stored = null;
		if (is_array($metaData) === true && isset($metaData[self::VISIBILITY_KEY]) === true
			&& is_string($metaData[self::VISIBILITY_KEY]) === true
		) {
			$stored = $metaData[self::VISIBILITY_KEY];
		}

		return $this->timeline->visibility->normalise(value: $stored);
	}//end readVisibility()

	/**
	 * Merge each note's edit summary into it, one query for all of them.
	 *
	 * @param array<int, array<string, mixed>> $notes The notes.
	 *
	 * @return array<int, array<string, mixed>> The notes with their edit fields.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function withEditSummaries(array $notes): array {
		$ids = [];
		foreach ($notes as $note) {
			$ids[] = (int)($note['id'] ?? 0);
		}

		$summaries = $this->versions->summaries(noteIds: $ids);

		$enriched = [];
		foreach ($notes as $note) {
			$summary = ($summaries[(int)($note['id'] ?? 0)] ?? []);
			$enriched[] = array_merge($note, $summary);
		}

		return $enriched;
	}//end withEditSummaries()

	/**
	 * Map a comment to the JSON-friendly array a caller gets back.
	 *
	 * @param IComment   $comment  The comment.
	 * @param array<int> $knownIds Ids of the notes on the same page, for the reply fields.
	 *
	 * @return array<string, mixed> The note.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function toArray(IComment $comment, array $knownIds=[]): array {
		$actorId = $comment->getActorId();

		return [
			'id' => (int)$comment->getId(),
			'message' => $comment->getMessage(),
			'actorType' => $comment->getActorType(),
			'actorId' => $actorId,
			'actorDisplayName' => $this->actorDisplayName(comment: $comment),
			'createdAt' => $comment->getCreationDateTime()->format('c'),
			'isCurrentUser' => $this->isCurrentUser(comment: $comment),
		] + $this->accessFields(comment: $comment) + self::UNEDITED + $this->replies()->fields(comment: $comment, knownIds: $knownIds)
			+ (new NoteExternalId())->field(comment: $comment) + (new NoteSyncFields())->field(comment: $comment);
	}//end toArray()

	/**
	 * The display name of a note's author, or the name a synced note carries.
	 *
	 * @param IComment $comment The comment.
	 *
	 * @return string The name.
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
	 * Whether the signed-in user wrote the note.
	 *
	 * @param IComment $comment The comment.
	 *
	 * @return bool True when the current user is its author.
	 */
	private function isCurrentUser(IComment $comment): bool {
		$currentUser = $this->accounts->userSession->getUser();
		if ($currentUser === null) {
			return false;
		}

		return (new NoteSyncFields())->writtenBy(comment: $comment, userId: $currentUser->getUID());
	}//end isCurrentUser()

	/**
	 * The visibility, audience and lock fields of a note.
	 *
	 * @param IComment $comment The comment.
	 *
	 * @return array<string, mixed> The fields.
	 */
	private function accessFields(IComment $comment): array {
		return [
			'visibility' => $this->readVisibility(comment: $comment),
			'audienceGroups' => $this->readAudience(comment: $comment),
			'locked' => $this->lockService->isLocked(comment: $comment),
			'lockedBy' => $this->lockService->lockedBy(comment: $comment)['by'],
			'lockedByDisplayName' => $this->displayNameOf(userId: $this->lockService->lockedBy(comment: $comment)['by']),
			'lockedAt' => $this->lockService->lockedBy(comment: $comment)['at'],
		];
	}//end accessFields()

	/**
	 * A user's display name, their id when the account is gone, null for nobody.
	 *
	 * @param string|null $userId The user id.
	 *
	 * @return string|null The name.
	 */
	private function displayNameOf(?string $userId): ?string {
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
