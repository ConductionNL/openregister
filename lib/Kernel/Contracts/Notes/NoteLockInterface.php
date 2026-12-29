<?php

/**
 * NoteLockInterface: Lock a note for good and record the lock on the object's audit trail.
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
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Exception\NoteEditForbiddenException;

/**
 * Lock a note for good and record the lock on the object's audit trail.
 *
 * One role of NoteService; NoteServiceInterface extends every role.
 */
interface NoteLockInterface {

	/**
	 * Lock a note: from now on nobody can edit or delete it. There is no unlock.
	 *
	 * Locking an already locked note changes nothing and answers it as it is.
	 *
	 * The caller must be the note's author.
	 *
	 * @param int $noteId The note to lock.
	 *
	 * @throws Exception If no user is logged in or the note does not exist.
	 * @throws NoteEditForbiddenException If the caller is not the author of the note.
	 *
	 * @return array<string, mixed> The locked note.
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-a-note-can-be-locked-and-a-locked-note-is-immutable
	 */
	public function lockNote(int $noteId): array;

	/**
	 * Lock a note as someone who manages the object it hangs on, whoever wrote it.
	 *
	 * @param int $noteId The note to lock.
	 *
	 * @throws Exception If no user is logged in or the note does not exist.
	 *
	 * @return array<string, mixed> The locked note.
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-a-note-can-be-locked-and-a-locked-note-is-immutable
	 */
	public function lockNoteAsManager(int $noteId): array;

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
	public function auditLock(ObjectEntityInterface $object, array $note): bool;
}//end interface
