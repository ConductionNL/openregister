<?php

/**
 * The read side of object notes: list, fetch, history, count, audit and sweep.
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
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\StoredEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCP\Comments\IComment;

/**
 * Reads the notes on an object and sweeps them when the object goes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class NoteReading {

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
	 * The first page of notes on an object, whatever their visibility.
	 *
	 * @param string $objectUuid The UUID of the OpenRegister object.
	 *
	 * @return array<int, array<string, mixed>> The notes.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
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
	public function listNotes(ObjectNotesQuery $query): array {
		$comments = $this->comments->store->commentsManager->getForObject(
			NoteComments::OBJECT_TYPE,
			$query->objectUuid,
			$query->page->limit,
			($query->page->offset ?? 0)
		);

		$notes = $this->pageToArray(comments: $comments);

		// One query for the whole page rather than one per note: the edit
		// marker is the cheapest thing on the row and must not cost fifty
		// round trips to draw.
		$notes = $this->comments->withEditSummaries(notes: $notes);

		$notes = array_values(array_filter($notes, fn (array $note): bool => $this->comments->mayReadNote(note: $note)));

		return $this->comments->context->timeline->visibility->filterRows(rows: $notes, filter: $query->visibility);
	}//end listNotes()

	/**
	 * A single note with its edit summary.
	 *
	 * @param int $noteId The note id.
	 *
	 * @return array<string, mixed> The note.
	 *
	 * @throws Exception When the note does not exist, 404 when it is not for this reader.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	public function getNote(int $noteId): array {
		$comment = $this->existing(noteId: $noteId);

		$note = $this->comments->toArray(comment: $comment);
		if ($this->comments->mayReadNote(note: $note) === false) {
			throw new Exception('Note not found', 404);
		}

		return $this->comments->withEditSummaries(notes: [$note])[0];
	}//end getNote()

	/**
	 * What a note said before each edit.
	 *
	 * @param int $noteId The note id.
	 *
	 * @return array<int, array<string, mixed>> The versions.
	 *
	 * @throws Exception When the note does not exist, 404 when it is not for this reader.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function noteVersions(int $noteId): array {
		$comment = $this->existing(noteId: $noteId);
		if ($this->comments->mayReadNote(note: ['audienceGroups' => $this->comments->readAudience(comment: $comment)]) === false) {
			throw new Exception('Note not found', 404);
		}

		return $this->comments->store->versions->versions(noteId: $noteId);
	}//end noteVersions()

	/**
	 * Refuse a note that is not on the given object, or not for this reader, with a 404.
	 *
	 * @param string $objectUuid The object.
	 * @param int    $noteId     The note id.
	 *
	 * @return void
	 *
	 * @throws Exception 404 when the note is not there for this caller.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function requireNoteOf(string $objectUuid, int $noteId): void {
		$comment = $this->comments->load(noteId: $noteId);

		if ($comment->getObjectType() !== NoteComments::OBJECT_TYPE || $comment->getObjectId() !== $objectUuid) {
			throw new Exception('Note not found', 404);
		}

		// A note for groups the caller is not in does not exist for them: edit, lock, delete,
		// history and a reply to it answer 404 like a note that is not there.
		if ($this->comments->mayReadNote(note: ['audienceGroups' => $this->comments->readAudience(comment: $comment)]) === false) {
			throw new Exception('Note not found', 404);
		}
	}//end requireNoteOf()

	/**
	 * Audit an edit of a note on an object.
	 *
	 * @param ObjectEntityInterface $object The object.
	 * @param array<string, mixed>  $note   The note.
	 *
	 * @return bool Whether an audit entry was written.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function auditEdit(ObjectEntityInterface $object, array $note): bool {
		return $this->comments->store->versions->auditEdit(object: StoredEntity::object(object: $object), note: $note);
	}//end auditEdit()

	/**
	 * Audit the creation of a note on an object.
	 *
	 * @param ObjectEntityInterface $object The object.
	 * @param array<string, mixed>  $note   The created note.
	 *
	 * @return bool Whether an audit entry was written.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function auditCreate(ObjectEntityInterface $object, array $note): bool {
		return $this->comments->store->versions->auditCreate(object: StoredEntity::object(object: $object), note: $note);
	}//end auditCreate()

	/**
	 * Audit the lock of a note on an object.
	 *
	 * @param ObjectEntityInterface $object The object.
	 * @param array<string, mixed>  $note   The note.
	 *
	 * @return bool Whether an audit entry was written.
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-a-note-can-be-locked-and-a-locked-note-is-immutable
	 */
	public function auditLock(ObjectEntityInterface $object, array $note): bool {
		return $this->comments->store->versions->auditLock(object: StoredEntity::object(object: $object), note: $note);
	}//end auditLock()

	/**
	 * How many notes an object has.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function countNotesForObject(string $objectUuid): int {
		return $this->comments->store->commentsManager->getNumberOfCommentsForObject(
			NoteComments::OBJECT_TYPE,
			$objectUuid
		);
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
	public function deleteNotesForObject(string $objectUuid): void {
		// Name the notes before they go: after `deleteCommentsAtObject()`
		// there is no id left to delete a history by, and a prior text that
		// outlives the object it was written on is exactly the row a
		// retention review asks about.
		$this->comments->store->versions->forget(noteIds: $this->noteIdsForObject(objectUuid: $objectUuid));

		$this->comments->store->commentsManager->deleteCommentsAtObject(
			NoteComments::OBJECT_TYPE,
			$objectUuid
		);
	}//end deleteNotesForObject()

	/**
	 * Map a page of comments to note arrays, resolving reply links within the page.
	 *
	 * @param array<int, IComment> $comments The comments.
	 *
	 * @return array<int, array<string, mixed>> The notes.
	 */
	private function pageToArray(array $comments): array {
		$notes = [];
		$pageIds = $this->replies()->idsOf(comments: $comments);
		foreach ($comments as $comment) {
			$notes[] = $this->comments->toArray(comment: $comment, knownIds: $pageIds);
		}

		return $notes;
	}//end pageToArray()

	/**
	 * A note's comment, or the plain not-found error the read endpoints have always given.
	 *
	 * @param int $noteId The note id.
	 *
	 * @return IComment The comment.
	 *
	 * @throws Exception When the note does not exist.
	 */
	private function existing(int $noteId): IComment {
		$comment = $this->comments->find(noteId: $noteId);
		if ($comment === null) {
			throw new Exception('Note not found');
		}

		return $comment;
	}//end existing()

	/**
	 * The ids of every note on an object, page by page.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return array<int, int> The ids.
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
	 * The ids of one page of notes on an object.
	 *
	 * @param string $objectUuid The object.
	 * @param int    $offset     The page offset.
	 *
	 * @return array<int, int> The ids.
	 */
	private function noteIdsOnPage(string $objectUuid, int $offset): array {
		$comments = $this->comments->store->commentsManager->getForObject(
			NoteComments::OBJECT_TYPE,
			$objectUuid,
			self::SWEEP_PAGE,
			$offset
		);

		return array_map(static fn (IComment $comment): int => (int) $comment->getId(), $comments);
	}//end noteIdsOnPage()

	/**
	 * The thread helpers of a note: its place in a conversation and its replies.
	 *
	 * @return NoteReplies The helpers.
	 */
	private function replies(): NoteReplies {
		return new NoteReplies(commentsManager: $this->comments->store->commentsManager, visibility: $this->comments->context->timeline->visibility);
	}//end replies()
}//end class
