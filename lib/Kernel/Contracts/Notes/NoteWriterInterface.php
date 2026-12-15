<?php

/**
 * NoteWriterInterface: Write, rewrite, lock and delete single notes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Notes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Notes;

use Exception;
use OCA\OpenRegister\Exception\NoteEditForbiddenException;
use OCA\OpenRegister\Exception\NoteLockedException;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;

/**
 * Write, rewrite, lock and delete single notes.
 *
 * One role of NoteService; NoteServiceInterface extends every role.
 */
interface NoteWriterInterface {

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
	public function createNote(NoteDraft $draft): array;

	/**
	 * Write the note that carries a timeline entry: as the session user, or as the system when nobody is signed in.
	 *
	 * A listener, a cron job, an import or an occ command has no session user,
	 * and the record side of an entry already treats that as a system write.
	 * Filing the note under a made-up user would be a lie in the audit trail,
	 * so it carries the system actor type, as an access-link note carries
	 * `openregister_links`. Only server-side code reaches this: the notes and
	 * timeline endpoints require a signed-in user, and createNote() still
	 * refuses without one.
	 *
	 * @param NoteDraft $draft The object, the text and the visibility.
	 *
	 * @return array<string, mixed> The created note.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function createEntryNote(NoteDraft $draft): array;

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
	 *
	 * @return array<string, mixed> The created note.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 */
	public function postNote(NoteDraft $draft, NoteAuthor $author): array;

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
	public function editNote(int $noteId, NoteEdit $edit): array;

	/**
	 * Lock a note: from now on nobody can edit or delete it. There is no unlock.
	 *
	 * Locking an already locked note changes nothing and answers it as it is.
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
	public function lockNote(int $noteId, bool $mayManage): array;

	/**
	 * Delete a note by its ID.
	 *
	 * @param int $noteId The ID of the note to delete
	 *
	 * @return void
	 *
	 * @throws Exception If the note is not found
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-9
	 */
	public function deleteNote(int $noteId): void;
}//end interface
