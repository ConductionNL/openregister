<?php

/**
 * NoteReaderInterface: Read the notes on an object and what one note used to say.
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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;

/**
 * Read the notes on an object and what one note used to say.
 *
 * One role of NoteService; NoteServiceInterface extends every role.
 */
interface NoteReaderInterface {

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
	public function getNotesForObject(string $objectUuid): array;

	/**
	 * One page of the notes on an object, with their edit summaries, filtered by visibility.
	 *
	 * @param ObjectNotesQuery $query The object, the page and the visibility filter.
	 *
	 * @return array<int, array<string, mixed>> The notes.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function listNotes(ObjectNotesQuery $query): array;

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
	public function getNote(int $noteId): array;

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
	public function noteVersions(int $noteId): array;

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
	public function requireNoteOf(string $objectUuid, int $noteId): void;
}//end interface
