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
