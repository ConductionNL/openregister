<?php

/**
 * OpenRegister ObjectNoteRetirement
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;

/**
 * Marks the note of a comment the source deleted.
 *
 * Nextcloud comments have no soft delete, so the note keeps its text and stays in the object's
 * history; its source link carries `sourceDeleted` and the note reads as `sourceDeleted: true`.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) NoteSource::fromArray is the value's named constructor.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-marks-a-note-whose-source-was-deleted-req-syn-013
 */
final class ObjectNoteRetirement {

	/**
	 * The source-link metadata key that marks a note whose source comment was deleted.
	 *
	 * @var string
	 */
	public const SOURCE_DELETED = 'sourceDeleted';

	/**
	 * Note id => true for every note whose source link is marked deleted.
	 *
	 * @var array<int, bool>
	 */
	private array $gone = [];

	/**
	 * Constructor.
	 *
	 * @param NoteServiceInterface $notes    Writes the marked source link.
	 * @param bool                 $simulate True in a dry run: the outcome is decided, nothing is written.
	 */
	public function __construct(
		private readonly NoteServiceInterface $notes,
		private readonly bool $simulate,
	) {
	}//end __construct()

	/**
	 * Remember an existing note whose source link is already marked deleted.
	 *
	 * @param array<string, mixed> $existing The existing note, as the note list reads it.
	 *
	 * @return void
	 */
	public function remember(array $existing): void {
		if ((((array) ($existing['sourceLink']['metadata'] ?? []))[self::SOURCE_DELETED] ?? null) === 'true') {
			$this->gone[(int) ($existing['id'] ?? 0)] = true;
		}
	}//end remember()

	/**
	 * With `sync`, mark the note that carries the deleted comment's source id; never write a note.
	 *
	 * @param array             $note The note, with `sync`, `externalId` and its source link.
	 * @param array<string, int> $ids  Source id => note id, for the notes the object has.
	 *
	 * @return array{outcome: string, noteId: int|null} `deleted`, `present` when already marked or
	 *                                                  without `sync`, `absent` when no note carries the id.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-marks-a-note-whose-source-was-deleted-req-syn-013
	 */
	public function retire(array $note, array $ids): array {
		$noteId = $this->presentNoteId(note: $note, ids: $ids);
		if ($noteId === null) {
			return ['outcome' => 'absent', 'noteId' => null];
		}

		if (($note['sync'] ?? false) !== true || isset($this->gone[$noteId]) === true) {
			return ['outcome' => 'present', 'noteId' => $noteId];
		}

		$this->mark(noteId: $noteId, note: $note);
		$this->gone[$noteId] = true;

		return ['outcome' => 'deleted', 'noteId' => $noteId];
	}//end retire()

	/**
	 * The id of the note the source note is posted as, or null when it is not there.
	 *
	 * @param array<string, mixed> $note The source's note.
	 * @param array<string, mixed> $ids  The posted note ids, by external id.
	 *
	 * @return int|null
	 */
	private function presentNoteId(array $note, array $ids): ?int {
		$noteId = ($ids[$note['externalId'] ?? ''] ?? null);
		if (is_int($noteId) === false || $noteId <= 0) {
			return null;
		}

		return $noteId;
	}//end presentNoteId()

	/**
	 * Write the note's source link with `sourceDeleted`; nothing is written in a dry run.
	 *
	 * @param int   $noteId The note.
	 * @param array $note   The source's note, with its source link or source id.
	 *
	 * @return void
	 */
	private function mark(int $noteId, array $note): void {
		$raw = ['externalId' => $note['externalId']];
		if (($note['source'] ?? null) instanceof NoteSource) {
			$raw = $note['source']->toArray();
		}

		$raw['metadata'] = [self::SOURCE_DELETED => 'true'] + (array) ($raw['metadata'] ?? []);
		$source = NoteSource::fromArray(raw: $raw);
		if ($source !== null && $this->simulate === false) {
			$this->notes->linkNote(noteId: $noteId, source: $source);
		}
	}//end mark()
}//end class
