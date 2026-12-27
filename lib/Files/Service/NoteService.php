<?php

/**
 * NoteService
 *
 * Service that wraps Nextcloud's ICommentsManager for adding notes to OpenRegister objects.
 * Notes are stored as standard Nextcloud comments with objectType "openregister".
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCA\OpenRegister\Db\StoredEntity;
use OCA\OpenRegister\Exception\NoteEditForbiddenException;
use OCA\OpenRegister\Event\ObjectNoteAddedEvent;
use OCA\OpenRegister\Exception\NoteLockedException;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\Comments\NotFoundException as CommentsNotFoundException;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * NoteService wraps ICommentsManager for OpenRegister object notes.
 *
 * Provides methods to create, list, and delete notes (comments)
 * linked to OpenRegister objects using the objectType "openregister".
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 */
class NoteService implements NoteServiceInterface {
	use NoteSyncing;
	use NoteChangeAnnouncing;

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
	 * The objectType used for OpenRegister comments.
	 *
	 * @var string
	 */
	private const OBJECT_TYPE = 'openregister';

	/**
	 * The key the visibility flag is stored under in the comment's metadata.
	 *
	 * A note is a Nextcloud comment, and a comment carries its own metadata
	 * array, so the flag needs no second table and no join. Other keys in that
	 * array are preserved on every write.
	 *
	 * @var string
	 */
	private const VISIBILITY_KEY = 'visibility';

	/**
	 * The key the groups a note is restricted to are stored under in the comment's metadata.
	 *
	 * @var string
	 */
	private const AUDIENCE_KEY = 'audienceGroups';

	/**
	 * The comment verb a locked note carries.
	 *
	 * The lock is a verb rather than a second table because `ICommentsManager`
	 * already stores one per comment, which is the storage
	 * `notes-leaf-rich-text-lock-export` (design D-2) settled on. This service
	 * only READS it: what sets the verb is that change, and an edit is refused
	 * here the moment it is set.
	 *
	 * @var string
	 */
	public const LOCKED_VERB = NoteLockService::LOCKED_VERB;

	/**
	 * The lock rules of a note, built from this service's own collaborators.
	 *
	 * @var NoteLockService
	 */
	private readonly NoteLockService $lockService;

	/**
	 * How many notes are read per page when every note on an object is walked.
	 *
	 * `deleteNotesForObject()` has to name the comments before they go, and
	 * `getForObject()` is paged, so an object with four hundred notes would
	 * otherwise leave three hundred and fifty histories behind.
	 *
	 * @var integer
	 */
	private const SWEEP_PAGE = 100;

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
	 * The lock rules of a note are built from the comments manager and the accounts (openregister#5146).
	 *
	 * @param ICommentsManager   $commentsManager Comments manager for CRUD operations
	 * @param NoteAccounts       $accounts        User session and user manager
	 * @param NoteVersionService $versions        Keeps and reads what a note said before
	 * @param NoteTimeline       $timeline        The visibility flag, and the optional announcement, closure check and reader's groups
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ICommentsManager $commentsManager,
		private readonly NoteAccounts $accounts,
		private readonly NoteVersionService $versions,
		private readonly NoteTimeline $timeline,
	) {
		$this->lockService = new NoteLockService(commentsManager: $commentsManager, accounts: $accounts);
	}//end __construct()

	/**
	 * Get the first page of notes on an OpenRegister object, whatever their visibility.
	 *
	 * A page or a visibility filter goes through {@see listNotes()}.
	 *
	 * @param string $objectUuid The UUID of the OpenRegister object
	 *
	 * @return array Array of note arrays in JSON-friendly format
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function getNotesForObject(string $objectUuid): array {
		return $this->listNotes(query: new ObjectNotesQuery(objectUuid: $objectUuid, page: new ListQuery(limit: 50, offset: 0)));
	}//end getNotesForObject()

	/**
	 * One page of the notes on an object, with their edit summaries, filtered by visibility.
	 *
	 * @param ObjectNotesQuery $query The object, the page and the visibility filter.
	 *
	 * @return array<int, array<string, mixed>> The notes.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function listNotes(ObjectNotesQuery $query): array {
		$comments = $this->commentsManager->getForObject(
			self::OBJECT_TYPE,
			$query->objectUuid,
			$query->page->limit,
			($query->page->offset ?? 0)
		);

		$notes = $this->pageToArray(comments: $comments);

		// One query for the whole page rather than one per note: the edit
		// marker is the cheapest thing on the row and must not cost fifty
		// round trips to draw.
		$notes = $this->withEditSummaries(notes: $notes);

		$notes = array_values(array_filter($notes, fn (array $note): bool => $this->mayReadNote(note: $note)));

		return $this->timeline->visibility->filterRows(rows: $notes, filter: $query->visibility);
	}//end listNotes()

	/**
	 * The notes of one page, each knowing which of the page's notes exist.
	 *
	 * @param array<int, IComment> $comments The page.
	 *
	 * @return array<int, array<string, mixed>> The notes.
	 */
	private function pageToArray(array $comments): array {
		$notes = [];
		$pageIds = $this->replies()->idsOf(comments: $comments);
		foreach ($comments as $comment) {
			$notes[] = $this->commentToArray(comment: $comment, knownIds: $pageIds);
		}

		return $notes;
	}//end pageToArray()

	/**
	 * Whether the current reader may read a note, given the groups it is restricted to.
	 *
	 * A note without groups is everyone's who may read the object's notes.
	 * Without the audience service nobody is a member, so a restricted note
	 * is read by nobody rather than by everybody.
	 *
	 * @param array<string, mixed> $note The note as commentToArray() returned it.
	 *
	 * @return boolean True when the reader may read it.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function mayReadNote(array $note): bool {
		$groups = ($note['audienceGroups'] ?? []);
		if ($groups === []) {
			return true;
		}

		return $this->timeline->audience?->mayReadGroups(audience: $groups) === true;
	}//end mayReadNote()

	/**
	 * Read one note by its id.
	 *
	 * The caller needs the value a note carries BEFORE it writes a new one, so
	 * the audit entry can name both sides of the move.
	 *
	 * @param int $noteId The ID of the note
	 *
	 * @return array The note in JSON-friendly format
	 *
	 * @throws Exception If the note is not found
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function getNote(int $noteId): array {
		try {
			$comment = $this->commentsManager->get((string)$noteId);
		} catch (CommentsNotFoundException $e) {
			throw new Exception('Note not found');
		}

		$note = $this->commentToArray(comment: $comment);
		if ($this->mayReadNote(note: $note) === false) {
			throw new Exception('Note not found', 404);
		}

		$notes = $this->withEditSummaries(notes: [$note]);

		return $notes[0];
	}//end getNote()

	/**
	 * List what a note used to say, newest first.
	 *
	 * Reading the history is reading the note: a caller that may see the note
	 * may see the texts it replaced, so the guard is the one the note list
	 * already applies and nothing further is checked here.
	 *
	 * @param int $noteId The note whose history is read
	 *
	 * @return array<int, array<string, mixed>> The versions, newest first
	 *
	 * @throws Exception If the note is not found
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function noteVersions(int $noteId): array {
		try {
			$comment = $this->commentsManager->get((string)$noteId);
		} catch (CommentsNotFoundException $e) {
			throw new Exception('Note not found');
		}

		if ($this->mayReadNote(note: ['audienceGroups' => $this->readAudience(comment: $comment)]) === false) {
			throw new Exception('Note not found', 404);
		}

		return $this->versions->versions(noteId: $noteId);
	}//end noteVersions()

	/**
	 * Record on the object that one of its notes was rewritten.
	 *
	 * The object is the caller's, which is why this is not folded into
	 * {@see editNote()}: the controller holds the object, this service holds
	 * the history, and the audit entry needs both.
	 *
	 * @param ObjectEntityInterface $object The object the note hangs on
	 * @param array<string, mixed>  $note   The rewritten note as editNote() returned it (its id and versionCount)
	 *
	 * @return bool True when an audit entry was written
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function auditEdit(ObjectEntityInterface $object, array $note): bool {
		return $this->versions->auditEdit(object: StoredEntity::object(object: $object), note: $note);
	}//end auditEdit()

	/**
	 * Merge each note's edit summary onto it.
	 *
	 * @param array<int, array<string, mixed>> $notes The notes to enrich
	 *
	 * @return array<int, array<string, mixed>> The same notes, carrying their summary
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function withEditSummaries(array $notes): array {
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
	 * Create a new note on an OpenRegister object as the session user.
	 *
	 * @param NoteDraft $draft The object, the message and the visibility (`internal` or `public`;
	 *                         anything else, including null, stays internal)
	 *
	 * @return array The created note in JSON-friendly format
	 *
	 * @throws Exception If no user is logged in
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function createNote(NoteDraft $draft): array {
		return $this->postNote(draft: $draft, author: $this->sessionAuthor());
	}//end createNote()

	/**
	 * Write the note that carries a timeline entry: as the session user, or as the system when nobody is signed in.
	 *
	 * @param NoteDraft $draft The object, the text and the visibility.
	 *
	 * @return array<string, mixed> The created note.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function createEntryNote(NoteDraft $draft): array {
		$author = new NoteAuthor(type: self::SYSTEM_ACTOR_TYPE, id: self::SYSTEM_ACTOR_ID);
		$user = $this->accounts->userSession->getUser();
		if ($user !== null) {
			$author = new NoteAuthor(type: 'users', id: $user->getUID());
		}

		return $this->postNote(draft: $draft, author: $author);
	}//end createEntryNote()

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
	 * @return array<string, mixed> The created note.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 * @spec openspec/changes/archive/2026-12-05-notifications-new-notes-and-referrers/design.md
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-a-record-closes-to-new-entries-and-an-entry-can-be-withdrawn-or-locked-req-oas-006
	 */
	#[\Override]
	public function postNote(NoteDraft $draft, NoteAuthor $author): array {
		$this->assertMayPost(draft: $draft, author: $author);
		$comment = $this->storedComment(draft: $draft, author: $author);

		// After the save, so a listener never sees a note that is not stored.
		$this->timeline->events?->dispatchTyped(
			new ObjectNoteAddedEvent(
				objectUuid: $draft->objectUuid,
				noteId: (string) $comment->getId(),
				actorType: trim($author->type),
				actorId: trim($author->id),
				visibility: $this->readVisibility(comment: $comment),
				audienceGroups: $this->readAudience(comment: $comment)
			)
		);

		return $this->commentToArray(comment: $comment);
	}//end postNote()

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
		$comment = $this->commentsManager->create(trim($author->type), trim($author->id), self::OBJECT_TYPE, $draft->objectUuid);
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
			$visibility = $this->replies()->attach(reply: $comment, draft: $draft);
		}

		$comment->setMessage($draft->message);
		$comment->setVerb('comment');
		$this->applyVisibility(comment: $comment, visibility: $visibility);
		$audience = $this->audienceOf(draft: $draft);
		if ($audience !== [] && $this->timeline->visibility->normalise(value: $visibility) === NoteDraft::PUBLIC_VISIBILITY) {
			throw new InvalidArgumentException('A note for named groups is internal and cannot be public');
		}

		$this->applyAudience(comment: $comment, groups: $audience);
		(new NoteSyncFields())->apply(comment: $comment, draft: $draft);
	}//end applyDraft()

	/**
	 * Where a note sits in a conversation, and the checks a reply passes.
	 *
	 * @return NoteReplies
	 */
	private function replies(): NoteReplies {
		return new NoteReplies(commentsManager: $this->commentsManager, visibility: $this->timeline->visibility);
	}//end replies()

	/**
	 * The session user as a note author.
	 *
	 * @throws Exception If no user is logged in.
	 *
	 * @return NoteAuthor The author.
	 */
	private function sessionAuthor(): NoteAuthor {
		$user = $this->accounts->userSession->getUser();
		if ($user === null) {
			throw new Exception('No user logged in');
		}

		return new NoteAuthor(type: 'users', id: $user->getUID());
	}//end sessionAuthor()

	/**
	 * Edit a note's text and/or visibility.
	 *
	 * Rewriting the message is the author's own right, or the right of
	 * somebody who manages the object: a note is a signed statement, so
	 * `update` on the object is deliberately not enough and the caller passes
	 * its `manage` verdict in rather than this service guessing at one.
	 * Moving the note across the counter is a different right again, which is
	 * why a visibility-only write does not ask who wrote the note.
	 *
	 * The text the note is losing is kept as a version BEFORE the comment is
	 * saved: after the save it no longer exists anywhere. A locked note
	 * refuses every edit.
	 *
	 * @param int      $noteId The note to edit.
	 * @param NoteEdit $edit   The new text, the new visibility and the manage right.
	 *
	 * @throws Exception If no user is logged in or the note does not exist.
	 * @throws NoteLockedException If the note is locked.
	 * @throws NoteEditForbiddenException If the editor may not rewrite the text.
	 *
	 * @return array<string, mixed> The updated note.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function editNote(int $noteId, NoteEdit $edit): array {
		$userId = $this->sessionAuthor()->id;
		$comment = $this->readableComment(noteId: $noteId);
		$this->assertMayEdit(comment: $comment, edit: $edit, userId: $userId, noteId: $noteId);

		if ($edit->message !== null) {
			$this->versions->record(previous: $comment, editedBy: $userId);

			$comment->setMessage($edit->message);
		}

		if ($edit->visibility !== null) {
			$this->applyVisibility(comment: $comment, visibility: $edit->visibility);
		}

		$this->commentsManager->save($comment);
		$this->announceEdit(comment: $comment);

		return $this->withEditSummaries(notes: [$this->commentToArray(comment: $comment)])[0];
	}//end editNote()

	/**
	 * A note the caller may read; one for groups the caller is not in reads as missing.
	 *
	 * @param int $noteId The note.
	 *
	 * @throws Exception If the note does not exist or may not be read (404).
	 *
	 * @return IComment The note.
	 */
	private function readableComment(int $noteId): IComment {
		$comment = $this->loadComment(noteId: $noteId);
		if ($this->mayReadNote(note: ['audienceGroups' => $this->readAudience(comment: $comment)]) === false) {
			throw new Exception('Note not found', 404);
		}

		return $comment;
	}//end readableComment()

	/**
	 * Refuse an edit of a locked note, an edit that makes a group note public, and a text edit by
	 * someone who neither wrote the note nor manages the object.
	 *
	 * @param IComment $comment The note.
	 * @param NoteEdit $edit    The edit.
	 * @param string   $userId  The editor.
	 * @param int      $noteId  The note id.
	 *
	 * @return void
	 *
	 * @throws NoteLockedException If the note is locked.
	 * @throws NoteEditForbiddenException If the edit widens a group note or the editor may not rewrite the text.
	 */
	private function assertMayEdit(IComment $comment, NoteEdit $edit, string $userId, int $noteId): void {
		if ($this->lockService->isLocked(comment: $comment) === true) {
			throw new NoteLockedException(noteId: $noteId);
		}

		if ($this->widensGroupNote(comment: $comment, edit: $edit) === true || $this->rewritesForeignText(comment: $comment, edit: $edit, userId: $userId) === true) {
			throw new NoteEditForbiddenException();
		}
	}//end assertMayEdit()

	/**
	 * Whether an edit makes a note for named groups public.
	 *
	 * A note for named groups stays internal: making it public would hand it
	 * to every reader the groups were named to keep out.
	 *
	 * @param IComment $comment The note.
	 * @param NoteEdit $edit    The edit.
	 *
	 * @return bool True when the edit widens the audience.
	 */
	private function widensGroupNote(IComment $comment, NoteEdit $edit): bool {
		if ($this->readAudience(comment: $comment) === [] || $edit->visibility === null) {
			return false;
		}

		return $this->timeline->visibility->normalise(value: $edit->visibility) === NoteDraft::PUBLIC_VISIBILITY;
	}//end widensGroupNote()

	/**
	 * Whether an edit rewrites the text of a note its editor neither wrote nor manages.
	 *
	 * @param IComment $comment The note.
	 * @param NoteEdit $edit    The edit.
	 * @param string   $userId  The editor.
	 *
	 * @return bool True when the editor may not rewrite the text.
	 */
	private function rewritesForeignText(IComment $comment, NoteEdit $edit, string $userId): bool {
		return $edit->message !== null && (new NoteSyncFields())->writtenBy(comment: $comment, userId: $userId) === false && $edit->mayManage === false;
	}//end rewritesForeignText()

	/**
	 * Lock a note: from now on nobody can edit or delete it. There is no unlock.
	 *
	 * Only the note's author, or someone who manages the object, may lock it.
	 * Who locked it and when go in the comment's metadata, and the verb
	 * becomes {@see self::LOCKED_VERB}, which {@see editNote()} and
	 * {@see deleteNote()} refuse. Locking a locked note changes nothing.
	 *
	 * @param int  $noteId    The note to lock.
	 * @param bool $mayManage Whether the caller manages the object the note hangs on.
	 *
	 * @throws Exception If no user is logged in or the note does not exist.
	 * @throws NoteEditForbiddenException If the caller is neither the author nor a manager of the object.
	 *
	 * @return array<string, mixed> The locked note.
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-a-note-can-be-locked-and-a-locked-note-is-immutable
	 */
	#[\Override]
	public function lockNote(int $noteId, bool $mayManage): array {
		$comment = $this->lockService->apply(noteId: $noteId, mayManage: $mayManage);

		return $this->withEditSummaries(notes: [$this->commentToArray(comment: $comment)])[0];
	}//end lockNote()

	/**
	 * Write the note-locked entry on the object's audit trail.
	 *
	 * @param ObjectEntityInterface $object The object the note hangs on
	 * @param array<string, mixed>  $note   The locked note as lockNote() returned it
	 *
	 * @return bool True when an audit entry was written
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-a-note-can-be-locked-and-a-locked-note-is-immutable
	 */
	#[\Override]
	public function auditLock(ObjectEntityInterface $object, array $note): bool {
		return $this->versions->auditLock(object: StoredEntity::object(object: $object), note: $note);
	}//end auditLock()

	/**
	 * Write the flag onto a comment, leaving the rest of its metadata alone.
	 *
	 * @param IComment $comment The comment being written
	 * @param string|null $visibility The requested value; anything unknown lands as internal
	 *
	 * @return void
	 */
	private function applyVisibility(IComment $comment, ?string $visibility): void {
		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false) {
			$metaData = [];
		}

		$metaData[self::VISIBILITY_KEY] = $this->timeline->visibility->normalise(value: $visibility);
		$comment->setMetaData($metaData);
	}//end applyVisibility()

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

		return $this->readAudience(comment: $parent);
	}//end audienceOf()

	/**
	 * Write the groups onto a comment's metadata; nothing is written for none.
	 *
	 * @param IComment           $comment The comment being written.
	 * @param array<int, string> $groups  The groups, checked by the caller.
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

		$metaData[self::AUDIENCE_KEY] = array_values($groups);
		$comment->setMetaData($metaData);
	}//end applyAudience()

	/**
	 * Read the groups a comment is restricted to.
	 *
	 * @param IComment $comment The comment being read.
	 *
	 * @return array<int, string> The groups, empty for none.
	 */
	private function readAudience(IComment $comment): array {
		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false || is_array($metaData[self::AUDIENCE_KEY] ?? null) === false) {
			return [];
		}

		return array_values(array_filter(array_map('strval', $metaData[self::AUDIENCE_KEY]), fn (string $group): bool => $group !== ''));
	}//end readAudience()

	/**
	 * Read the flag off a comment, defaulting to internal.
	 *
	 * @param IComment $comment The comment being read
	 *
	 * @return string Either `internal` or `public`
	 */
	private function readVisibility(IComment $comment): string {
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
	 * Refuse a note that does not hang on the given object.
	 *
	 * @param string $objectUuid The object the caller addressed.
	 * @param int    $noteId     The note the caller named.
	 *
	 * @return void
	 *
	 * @throws Exception With code 404 when the note is elsewhere or does not exist.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	#[\Override]
	public function requireNoteOf(string $objectUuid, int $noteId): void {
		try {
			$comment = $this->commentsManager->get((string)$noteId);
		} catch (CommentsNotFoundException $e) {
			throw new Exception('Note not found', 404);
		}

		if ($comment->getObjectType() !== self::OBJECT_TYPE || $comment->getObjectId() !== $objectUuid) {
			throw new Exception('Note not found', 404);
		}

		// A note for groups the caller is not in does not exist for them: edit, lock, delete,
		// history and a reply to it answer 404 like a note that is not there.
		if ($this->mayReadNote(note: ['audienceGroups' => $this->readAudience(comment: $comment)]) === false) {
			throw new Exception('Note not found', 404);
		}
	}//end requireNoteOf()

	/**
	 * Delete a note by its ID.
	 *
	 * @param int $noteId The ID of the note to delete
	 *
	 * @return void
	 *
	 * @throws Exception If the note is not found
	 * @throws NoteLockedException If the note is locked.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-9
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-a-note-can-be-locked-and-a-locked-note-is-immutable
	 */
	#[\Override]
	public function deleteNote(int $noteId): void {
		// A locked note is the record of what was said; it is not removed.
		$comment = $this->loadComment(noteId: $noteId);
		if ($this->lockService->isLocked(comment: $comment) === true) {
			throw new NoteLockedException(noteId: $noteId);
		}

		$this->commentsManager->delete((string)$noteId);
		$this->announceDelete(comment: $comment);

		// The note is gone, so its history has nothing left to belong to.
		$this->versions->forget(noteIds: [$noteId]);
	}//end deleteNote()

	/**
	 * Link an existing note to the source it was copied from; its text and author stay as they are.
	 *
	 * @param int        $noteId The note.
	 * @param NoteSource $source The source link.
	 *
	 * @throws Exception If the note does not exist.
	 *
	 * @return array<string, mixed> The linked note.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function linkNote(int $noteId, NoteSource $source): array {
		$comment = $this->loadComment(noteId: $noteId);
		(new NoteExternalId())->apply(comment: $comment, externalId: $source->externalId());
		(new NoteSyncFields())->link(comment: $comment, source: $source);
		$this->commentsManager->save($comment);

		return $this->commentToArray(comment: $comment);
	}//end linkNote()

	/**
	 * A note by id, or a 404 when there is none.
	 *
	 * @param int $noteId The note id.
	 *
	 * @return IComment The comment that is the note.
	 *
	 * @throws Exception With code 404 when the note does not exist.
	 */
	private function loadComment(int $noteId): IComment {
		try {
			return $this->commentsManager->get((string)$noteId);
		} catch (CommentsNotFoundException $e) {
			throw new Exception('Note not found', 404);
		}
	}//end loadComment()

	/**
	 * Count the notes on an object.
	 *
	 * Counted at the source rather than by taking the length of a paged read:
	 * {@see getNotesForObject()} returns at most its `$limit`, so counting
	 * through it would report 50 for an object with 400 notes and a
	 * destruction preview would promise the wrong number.
	 *
	 * @param string $objectUuid The UUID of the OpenRegister object.
	 *
	 * @return int The number of notes.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	#[\Override]
	public function countNotesForObject(string $objectUuid): int {
		return $this->commentsManager->getNumberOfCommentsForObject(
			self::OBJECT_TYPE,
			$objectUuid
		);
	}//end countNotesForObject()

	/**
	 * Delete all notes for an OpenRegister object.
	 *
	 * Used for cleanup when an object is deleted.
	 *
	 * @param string $objectUuid The UUID of the OpenRegister object
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-9
	 */
	#[\Override]
	public function deleteNotesForObject(string $objectUuid): void {
		// Name the notes before they go: after `deleteCommentsAtObject()`
		// there is no id left to delete a history by, and a prior text that
		// outlives the object it was written on is exactly the row a
		// retention review asks about.
		$this->versions->forget(noteIds: $this->noteIdsForObject(objectUuid: $objectUuid));

		$this->commentsManager->deleteCommentsAtObject(
			self::OBJECT_TYPE,
			$objectUuid
		);
	}//end deleteNotesForObject()

	/**
	 * Every note id on an object, walked page by page.
	 *
	 * @param string $objectUuid The UUID of the OpenRegister object
	 *
	 * @return int[] The note ids
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function noteIdsForObject(string $objectUuid): array {
		$ids = [];
		$offset = 0;

		do {
			$page = $this->noteIdsOnPage(objectUuid: $objectUuid, offset: $offset);
			$ids = array_merge($ids, $page);
			$offset += self::SWEEP_PAGE;
			$fullPage = (count($page) === self::SWEEP_PAGE);
		} while ($fullPage === true);

		return $ids;
	}//end noteIdsForObject()

	/**
	 * The note ids on one sweep page of an object.
	 *
	 * @param string $objectUuid The UUID of the OpenRegister object
	 * @param int    $offset     The first note of the page.
	 *
	 * @return int[] The note ids
	 */
	private function noteIdsOnPage(string $objectUuid, int $offset): array {
		$comments = $this->commentsManager->getForObject(
			self::OBJECT_TYPE,
			$objectUuid,
			self::SWEEP_PAGE,
			$offset
		);

		return array_map(static fn (IComment $comment): int => (int) $comment->getId(), $comments);
	}//end noteIdsOnPage()

	/**
	 * Convert an IComment to a JSON-friendly array.
	 *
	 * @param IComment          $comment  The comment to convert
	 * @param array<int, mixed> $knownIds Ids of notes known to exist (the page being read), sparing a lookup per reply
	 *
	 * @return array The note in JSON-friendly format
	 */
	private function commentToArray(IComment $comment, array $knownIds=[]): array {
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
			'visibility' => $this->readVisibility(comment: $comment),
			'audienceGroups' => $this->readAudience(comment: $comment),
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
