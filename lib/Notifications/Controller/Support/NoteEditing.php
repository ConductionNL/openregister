<?php

/**
 * OpenRegister note editing
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Notifications\Controller\Support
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

namespace OCA\OpenRegister\Notifications\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;
use OCA\OpenRegister\Notifications\Service\NoteVisibilityMove;
use OCA\OpenRegister\Notifications\Service\Timeline\NoteRewrite;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Edits, locks and deletes one of an object's notes.
 *
 * Split out of NotesController (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class NoteEditing {
	/**
	 * Constructor.
	 *
	 * @param NotesControllerServices $services The notes services.
	 * @param NoteVisibilityGuard     $guard    Refuses a visibility the caller may not set.
	 */
	public function __construct(
		private readonly NotesControllerServices $services,
		private readonly NoteVisibilityGuard $guard,
	) {
	}//end __construct()

	/**
	 * Update one of the object's notes.
	 *
	 * A payload with `sourceLink` only links the note to its source, and only for an administrator.
	 *
	 * @param ObjectNote           $target The object and the note on it.
	 * @param array<string, mixed> $data   The request parameters.
	 *
	 * @return JSONResponse The updated note, or the refusal.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function update(ObjectNote $target, array $data): JSONResponse {
		$this->services->noteService->requireNoteOf(objectUuid: (string)$target->object->getUuid(), noteId: $target->noteId);
		if (array_key_exists('sourceLink', $data) === true) {
			return (new NoteSourceLinking(services: $this->services))->link(target: $target, raw: $data['sourceLink']);
		}

		$write = $this->resolveNoteWrite(target: $target, data: $data);
		if ($write['refusal'] !== null) {
			return $write['refusal'];
		}

		$update = new NoteUpdate(target: $target, message: $write['message'], visibility: $write['visibility'], previous: $write['previous']);

		return new JSONResponse(data: $this->applyUpdate(update: $update));
	}//end update()

	/**
	 * Edit the note as the update says, then record what changed.
	 *
	 * @param NoteUpdate $update The checked edit.
	 *
	 * @return array<string, mixed> The updated note.
	 */
	private function applyUpdate(NoteUpdate $update): array {
		$mayManage = $this->services->visibility->mayManageObject(object: $update->target->object);
		$note      = $this->services->noteService->editNote(
			noteId: $update->target->noteId,
			edit: new NoteEdit(message: $update->message, visibility: $update->visibility, mayManage: $mayManage)
		);
		$this->recordUpdate(update: $update, note: $note);

		return $note;
	}//end applyUpdate()

	/**
	 * Record what an update changed: the audit trail, the timeline record, the visibility move.
	 *
	 * The trail records that the note changed and who changed it; the text it
	 * used to carry stays in the versions, which is what keeps the trail small
	 * and readable. The record and its references are kept in step with the
	 * text that was just rewritten: an index answering with yesterday's
	 * sentence is worse than no index, because it looks like a hit.
	 *
	 * @param NoteUpdate           $update The edit made.
	 * @param array<string, mixed> $note   The updated note.
	 *
	 * @return void
	 */
	private function recordUpdate(NoteUpdate $update, array $note): void {
		$object = $update->target->object;
		$noteId = $update->target->noteId;
		if ($update->message !== null) {
			$this->services->noteService->auditEdit(object: $object, note: $note);
		}

		$this->services->timeline->rewrite(
			object: $object,
			rewrite: new NoteRewrite(commentId: $noteId, message: $update->message, visibility: $update->visibility)
		);

		$this->auditVisibilityMove(update: $update, note: $note);
	}//end recordUpdate()

	/**
	 * Audit the visibility move an update made, when it made one.
	 *
	 * @param NoteUpdate           $update The edit made.
	 * @param array<string, mixed> $note   The updated note.
	 *
	 * @return void
	 */
	private function auditVisibilityMove(NoteUpdate $update, array $note): void {
		if ($update->previous === null) {
			return;
		}

		$to   = (string)($note['visibility'] ?? '');
		$move = new NoteVisibilityMove(noteId: $update->target->noteId, from: $update->previous, to: $to);
		$this->services->visibility->auditNoteMove(object: $update->target->object, move: $move);
	}//end auditVisibilityMove()

	/**
	 * Work out what an update writes, or why it may not be written.
	 *
	 * Pulled out of {@see update()} so that method stays under the complexity
	 * the standard allows. The shape it returns is the whole decision: a
	 * `refusal` response to hand straight back, or the message and visibility
	 * to write, plus the `previous` visibility the audit entry needs.
	 * `previous` is null whenever the caller did not ask to move the flag, so
	 * the caller audits nothing.
	 *
	 * @param ObjectNote          $target The note being updated and the object it hangs on
	 * @param array<string,mixed> $data   The request payload
	 *
	 * @return array{refusal: JSONResponse|null, message: string|null, visibility: string|null, previous: string|null}
	 *         The refusal to return, or the write to make.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	private function resolveNoteWrite(ObjectNote $target, array $data): array {
		$message = $this->messageOf(data: $data);
		$write = ['refusal' => null, 'message' => $message, 'visibility' => null, 'previous' => null];
		if (array_key_exists('visibility', $data) === true) {
			return array_merge($write, $this->visibilityMove(target: $target, requested: $data['visibility']));
		}

		if ($message === null) {
			$write['refusal'] = new JSONResponse(data: ['error' => 'Note message is required'], statusCode: 400);
		}

		return $write;
	}//end resolveNoteWrite()

	/**
	 * The payload's message, or null when it carries none (an empty one counts as none).
	 *
	 * @param array<string, mixed> $data The payload.
	 *
	 * @return string|null The message, or null.
	 */
	private function messageOf(array $data): ?string {
		if (empty($data['message']) === true) {
			return null;
		}

		return (string)$data['message'];
	}//end messageOf()

	/**
	 * The visibility move a write adds, or the refusal of it.
	 *
	 * @param ObjectNote $target    The note being updated and the object it hangs on.
	 * @param mixed      $requested The raw `visibility` value.
	 *
	 * @return array{refusal: JSONResponse}|array{visibility: string, previous: string}
	 *         The refusal, or the visibility to write and the previous one.
	 */
	private function visibilityMove(ObjectNote $target, mixed $requested): array {
		$refusal = $this->guard->refusal(object: $target->object, requested: $requested);
		if ($refusal !== null) {
			return ['refusal' => $refusal];
		}

		return [
			'visibility' => (string)$requested,
			'previous'   => (string)($this->services->noteService->getNote(noteId: $target->noteId)['visibility'] ?? ''),
		];
	}//end visibilityMove()

	/**
	 * Lock one of the object's notes and record it on the object's audit trail.
	 *
	 * The author of the note, or someone who manages the object, may lock it.
	 * Locking a locked note answers it unchanged and writes no second entry.
	 *
	 * @param ObjectEntity $object The object.
	 * @param int          $noteId The note.
	 *
	 * @return JSONResponse The locked note.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function lock(ObjectEntity $object, int $noteId): JSONResponse {
		$this->services->noteService->requireNoteOf(objectUuid: (string)$object->getUuid(), noteId: $noteId);
		$wasLocked = ($this->services->noteService->getNote(noteId: $noteId)['locked'] ?? false) === true;

		$note = $this->lockAsCaller(object: $object, noteId: $noteId);
		if ($wasLocked === false) {
			$this->services->noteService->auditLock(object: $object, note: $note);
		}

		return new JSONResponse(data: $note);
	}//end lock()

	/**
	 * Lock the note as an object manager when the caller manages the object, else as its author.
	 *
	 * @param ObjectEntity $object The object.
	 * @param int          $noteId The note.
	 *
	 * @return array<string, mixed> The locked note.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function lockAsCaller(ObjectEntity $object, int $noteId): array {
		if ($this->services->visibility->mayManageObject(object: $object) === true) {
			return $this->services->noteService->lockNoteAsManager(noteId: $noteId);
		}

		return $this->services->noteService->lockNote(noteId: $noteId);
	}//end lockAsCaller()

	/**
	 * Delete one of the object's notes and forget its timeline record.
	 *
	 * The record is read BEFORE the note goes, so its references can be
	 * forgotten by id: after the delete there is nothing left to look the
	 * entry up by.
	 *
	 * @param ObjectEntity $object The object.
	 * @param int          $noteId The note.
	 *
	 * @return JSONResponse The confirmation.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function destroy(ObjectEntity $object, int $noteId): JSONResponse {
		$this->services->noteService->requireNoteOf(objectUuid: (string)$object->getUuid(), noteId: $noteId);
		$entry = $this->services->timeline->entryForNote(commentId: $noteId);

		$this->services->noteService->deleteNote($noteId);
		$this->services->timeline->forgetNote(commentId: $noteId, entryUuid: $entry?->getUuid());

		return new JSONResponse(data: ['success' => true]);
	}//end destroy()
}//end class
