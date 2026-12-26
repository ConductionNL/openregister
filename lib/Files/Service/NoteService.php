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

use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAttribution;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCP\Comments\ICommentsManager;

/**
 * NoteService wraps ICommentsManager for OpenRegister object notes.
 *
 * Provides methods to create, list, and delete notes (comments)
 * linked to OpenRegister objects using the objectType "openregister".
 * It is the facade bound to NoteServiceInterface and its five role
 * interfaces: reads go to NoteReading, new notes to NotePosting, and
 * edits, locks, deletes and sync rewrites to NoteEditing.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) A facade: each public method is
 * one of NoteServiceInterface's, a one-line delegation to a role class.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Interim, during the four-step
 * NoteService split (#17434 to #17437). main already reports these four on
 * this class; each step lowers them, and step 4, where the constructor takes
 * the role classes, removes this block.
 * @SuppressWarnings(PHPMD.TooManyMethods) Interim, see above.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) Interim, see above; step 4
 * keeps one, since the facade implements every NoteServiceInterface method.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Interim, see above.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class NoteService implements NoteServiceInterface {

	/**
	 * The actor type of a note written with nobody signed in (createEntryNote()).
	 *
	 * @var string
	 */
	public const SYSTEM_ACTOR_TYPE = NotePosting::SYSTEM_ACTOR_TYPE;

	/**
	 * The actor id of a note written with nobody signed in.
	 *
	 * @var string
	 */
	public const SYSTEM_ACTOR_ID = NotePosting::SYSTEM_ACTOR_ID;

	/**
	 * The comment verb a locked note carries; the lock rules live in NoteLockService.
	 *
	 * @var string
	 */
	public const LOCKED_VERB = NoteLockService::LOCKED_VERB;

	/**
	 * Lists, fetches, counts, audits and sweeps notes.
	 *
	 * @var NoteReading
	 */
	private readonly NoteReading $reading;

	/**
	 * Creates notes and links them to their source.
	 *
	 * @var NotePosting
	 */
	private readonly NotePosting $posting;

	/**
	 * Edits, locks and deletes notes, and rewrites synced ones.
	 *
	 * @var NoteEditing
	 */
	private readonly NoteEditing $editing;

	/**
	 * Constructor.
	 *
	 * Builds the shared NoteComments and the three role classes from the
	 * collaborators NoteService has always taken; step 4 of the split moves
	 * this into NoteServiceBuilder.
	 *
	 * @param ICommentsManager   $commentsManager Comments manager for CRUD operations
	 * @param NoteAccounts       $accounts        User session and user manager
	 * @param NoteVersionService $versions        Keeps and reads what a note said before
	 * @param NoteTimeline       $timeline        The visibility flag, and the optional announcement, closure check and reader's groups
	 *
	 * @return void
	 */
	public function __construct(
		ICommentsManager $commentsManager,
		NoteAccounts $accounts,
		NoteVersionService $versions,
		NoteTimeline $timeline,
	) {
		$comments = new NoteComments(
			store: new NoteStore(commentsManager: $commentsManager, versions: $versions),
			context: new NoteContext(accounts: $accounts, timeline: $timeline)
		);
		$this->reading = new NoteReading(comments: $comments);
		$this->posting = new NotePosting(comments: $comments);
		$this->editing = new NoteEditing(comments: $comments);
	}//end __construct()

	/**
	 * Get the first page of notes on an OpenRegister object, whatever their visibility.
	 *
	 * @param string $objectUuid The UUID of the OpenRegister object
	 *
	 * @return array Array of note arrays in JSON-friendly format
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function getNotesForObject(string $objectUuid): array {
		return $this->reading->getNotesForObject(objectUuid: $objectUuid);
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
		return $this->reading->listNotes(query: $query);
	}//end listNotes()

	/**
	 * A single note with its edit summary.
	 *
	 * @param int $noteId The note id.
	 *
	 * @return array<string, mixed> The note.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function getNote(int $noteId): array {
		return $this->reading->getNote(noteId: $noteId);
	}//end getNote()

	/**
	 * What a note said before each edit.
	 *
	 * @param int $noteId The note id.
	 *
	 * @return array<int, array<string, mixed>> The versions.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function noteVersions(int $noteId): array {
		return $this->reading->noteVersions(noteId: $noteId);
	}//end noteVersions()

	/**
	 * Audit an edit of a note on an object.
	 *
	 * @param ObjectEntityInterface $object The object.
	 * @param array                 $note   The note.
	 *
	 * @return bool Whether an audit entry was written.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function auditEdit(ObjectEntityInterface $object, array $note): bool {
		return $this->reading->auditEdit(object: $object, note: $note);
	}//end auditEdit()

	/**
	 * Create a new note on an OpenRegister object as the session user.
	 *
	 * @param NoteDraft $draft The note.
	 *
	 * @return array<string, mixed> The created note.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function createNote(NoteDraft $draft): array {
		return $this->posting->createNote(draft: $draft);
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
	#[\Override]
	public function createEntryNote(NoteDraft $draft): array {
		return $this->posting->createEntryNote(draft: $draft);
	}//end createEntryNote()

	/**
	 * Create a note by a named author.
	 *
	 * @param NoteDraft  $draft  The note.
	 * @param NoteAuthor $author Who wrote it.
	 *
	 * @return array<string, mixed> The created note.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 * @spec openspec/changes/archive/2026-12-05-notifications-new-notes-and-referrers/design.md
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-a-record-closes-to-new-entries-and-an-entry-can-be-withdrawn-or-locked-req-oas-006
	 */
	#[\Override]
	public function postNote(NoteDraft $draft, NoteAuthor $author): array {
		return $this->posting->postNote(draft: $draft, author: $author);
	}//end postNote()

	/**
	 * Edit a note, keeping what it said before.
	 *
	 * @param int      $noteId The note id.
	 * @param NoteEdit $edit   The new text, the new visibility and the manage right.
	 *
	 * @return array<string, mixed> The edited note.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function editNote(int $noteId, NoteEdit $edit): array {
		return $this->editing->editNote(noteId: $noteId, edit: $edit);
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
	#[\Override]
	public function lockNote(int $noteId, bool $mayManage): array {
		return $this->editing->lockNote(noteId: $noteId, mayManage: $mayManage);
	}//end lockNote()

	/**
	 * Audit the lock of a note on an object.
	 *
	 * @param ObjectEntityInterface $object The object.
	 * @param array                 $note   The note.
	 *
	 * @return bool Whether an audit entry was written.
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-a-note-can-be-locked-and-a-locked-note-is-immutable
	 */
	#[\Override]
	public function auditLock(ObjectEntityInterface $object, array $note): bool {
		return $this->reading->auditLock(object: $object, note: $note);
	}//end auditLock()

	/**
	 * Refuse a note that is not on the given object, or not for this reader, with a 404.
	 *
	 * @param string $objectUuid The object.
	 * @param int    $noteId     The note id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	#[\Override]
	public function requireNoteOf(string $objectUuid, int $noteId): void {
		$this->reading->requireNoteOf(objectUuid: $objectUuid, noteId: $noteId);
	}//end requireNoteOf()

	/**
	 * Delete a note and its history; a locked note stays.
	 *
	 * @param int $noteId The note id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-9
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-a-note-can-be-locked-and-a-locked-note-is-immutable
	 */
	#[\Override]
	public function deleteNote(int $noteId): void {
		$this->editing->deleteNote(noteId: $noteId);
	}//end deleteNote()

	/**
	 * Record where a note came from.
	 *
	 * @param int        $noteId The note id.
	 * @param NoteSource $source The source.
	 *
	 * @return array<string, mixed> The note.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function linkNote(int $noteId, NoteSource $source): array {
		return $this->posting->linkNote(noteId: $noteId, source: $source);
	}//end linkNote()

	/**
	 * Rewrite a synced note from its source.
	 *
	 * @param int       $noteId The note id.
	 * @param NoteDraft $draft  The source's version of the note.
	 *
	 * @return array<string, mixed> The note, with `synced` telling whether it changed.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function syncNote(int $noteId, NoteDraft $draft): array {
		return $this->editing->syncNote(noteId: $noteId, draft: $draft);
	}//end syncNote()

	/**
	 * Record the author a note had in its source.
	 *
	 * @param int             $noteId      The note id.
	 * @param NoteAttribution $attribution The author.
	 *
	 * @return array<string, mixed> The note.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	#[\Override]
	public function attributeNote(int $noteId, NoteAttribution $attribution): array {
		return $this->editing->attributeNote(noteId: $noteId, attribution: $attribution);
	}//end attributeNote()

	/**
	 * How many notes an object has.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	#[\Override]
	public function countNotesForObject(string $objectUuid): int {
		return $this->reading->countNotesForObject(objectUuid: $objectUuid);
	}//end countNotesForObject()

	/**
	 * Delete every note on an object, and their histories.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-9
	 */
	#[\Override]
	public function deleteNotesForObject(string $objectUuid): void {
		$this->reading->deleteNotesForObject(objectUuid: $objectUuid);
	}//end deleteNotesForObject()
}//end class
