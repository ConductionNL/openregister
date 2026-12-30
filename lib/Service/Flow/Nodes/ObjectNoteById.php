<?php

/**
 * The note a `dedupe: noteId` step names by its own id.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/object-note-by-note-id/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;

/**
 * Finds the named note among the notes on its object, so skip, sync and retire can treat it as a known note.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) NoteSource::fromArray is the value's named constructor.
 *
 * @spec openspec/changes/object-note-by-note-id/specs/flow-object-notes-and-follows/spec.md
 */
final class ObjectNoteById {

	public const MODE = 'noteId';

	/**
	 * The prefix of the id a note this mode writes is marked with: its own note id, never an outside id.
	 */
	public const SELF = 'note:';

	/**
	 * Whether the step finds its note by note id.
	 *
	 * @param array $note The note.
	 *
	 * @return bool True for `dedupe: noteId`.
	 *
	 * @spec openspec/changes/object-note-by-note-id/specs/flow-object-notes-and-follows/spec.md
	 */
	public function applies(array $note): bool {
		return ($note['dedupe'] ?? 'none') === self::MODE;
	}//end applies()

	/**
	 * The note the step names, when that note is on the object; null otherwise.
	 *
	 * @param array $note    The note.
	 * @param array $present The notes on the object, as ObjectNotePosting lists them (`texts` by note id).
	 *
	 * @return int|null The note id.
	 *
	 * @spec openspec/changes/object-note-by-note-id/specs/flow-object-notes-and-follows/spec.md
	 */
	public function named(array $note, array $present): ?int {
		$noteId = ($note['noteId'] ?? null);
		if ($this->applies(note: $note) === false || is_int($noteId) === false) {
			return null;
		}

		if (isset($present['texts'][$noteId]) === false) {
			return null;
		}

		return $noteId;
	}//end named()

	/**
	 * The note ids by source id the known-note paths look up; for this mode only the named note,
	 * under the step's source id (empty when it has none).
	 *
	 * @param array $note    The note.
	 * @param array $present The notes on the object.
	 *
	 * @return array<string, int> Note ids by source id.
	 *
	 * @spec openspec/changes/object-note-by-note-id/specs/flow-object-notes-and-follows/spec.md
	 */
	public function ids(array $note, array $present): array {
		if ($this->applies(note: $note) === false) {
			return $present['ids'];
		}

		$named = $this->named(note: $note, present: $present);
		if ($named === null) {
			return [];
		}

		return [($note['externalId'] ?? '') => $named];
	}//end ids()

	/**
	 * Whether a note is already on the object, for the two dedupe modes that find a note by id.
	 *
	 * @param array $note    The note, with the step's `dedupe` mode.
	 * @param array $present The notes on the object.
	 *
	 * @return bool|null True or false for `externalId` and `noteId`; null for the other modes.
	 *
	 * @spec openspec/changes/object-note-by-note-id/specs/flow-object-notes-and-follows/spec.md
	 */
	public function known(array $note, array $present): ?bool {
		$dedupe = ($note['dedupe'] ?? 'none');
		if ($dedupe === 'externalId') {
			return $note['externalId'] !== null && isset($present['ids'][$note['externalId']]) === true;
		}

		if ($dedupe === self::MODE) {
			return $this->named(note: $note, present: $present) !== null;
		}

		return null;
	}//end known()

	/**
	 * Whether an adopted note can be found again: by its source id, or by the note id a contract keeps.
	 *
	 * @param array $note The note.
	 *
	 * @return bool True when the note has a source id or the step finds notes by note id.
	 *
	 * @spec openspec/changes/object-note-by-note-id/specs/flow-object-notes-and-follows/spec.md
	 */
	public function linkable(array $note): bool {
		return ($note['externalId'] ?? null) !== null || $this->applies(note: $note);
	}//end linkable()
	/**
	 * The note as the step owns it: in this mode a note without an outside id is marked with its own
	 * id (`note:<id>`), so the sync guard, which only rewrites a note whose stored id matches the
	 * draft's, accepts the step's rewrite of a note it wrote and still refuses a note written by hand.
	 *
	 * @param array $note   The note.
	 * @param int   $noteId The note the step means.
	 *
	 * @return array The note with `externalId` and `source` set to the self id; unchanged outside this
	 *               mode or when the step gives an outside id.
	 *
	 * @spec openspec/changes/object-note-by-note-id/specs/flow-object-notes-and-follows/spec.md
	 */
	public function owned(array $note, int $noteId): array {
		if ($this->applies(note: $note) === false || ($note['externalId'] ?? null) !== null || $noteId <= 0) {
			return $note;
		}

		$raw = [];
		if (($note['source'] ?? null) instanceof NoteSource) {
			$raw = $note['source']->toArray();
		}

		$raw['externalId'] = self::SELF . $noteId;

		return ['externalId' => $raw['externalId'], 'source' => NoteSource::fromArray(raw: $raw)] + $note;
	}//end owned()
}//end class
