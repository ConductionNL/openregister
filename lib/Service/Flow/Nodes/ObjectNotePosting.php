<?php

/**
 * Posts the notes of one object-note firing, skipping the ones the object already has.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;

/**
 * Remembers, per object, the notes already there, and posts the missing ones.
 *
 * Dedupe by `externalId` skips a note whose source id the object already
 * carries. Dedupe by `message` counts: an object that holds the same text once
 * takes a second copy when the source has it twice, so two identical comments
 * in the source stay two notes. With `none` every note is posted.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
final class ObjectNotePosting {

	/**
	 * Notes read per page when the existing notes are listed.
	 *
	 * @var integer
	 */
	private const PAGE = 100;

	/**
	 * Per object uuid, the external ids and message counts already present.
	 *
	 * @var array<string, array{ids: array<string, true>, messages: array<string, int>}>
	 */
	private array $present = [];

	/**
	 * Constructor.
	 *
	 * @param NoteServiceInterface $notes Lists the notes an object has and writes new ones.
	 */
	public function __construct(
		private readonly NoteServiceInterface $notes,
	) {
	}//end __construct()

	/**
	 * Post one note unless the object already has it.
	 *
	 * @param array{uuid: string, message: string, externalId: ?string, visibility: ?string} $note   The note.
	 * @param NoteAuthor                                                                        $author Who the note is filed under.
	 * @param string                                                                            $dedupe `externalId`, `message` or `none`.
	 *
	 * @return array{outcome: string, noteId: int|null} `created` with the new note's id, or `present`.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function post(array $note, NoteAuthor $author, string $dedupe): array {
		if ($dedupe !== 'none' && $this->consume(note: $note, dedupe: $dedupe) === true) {
			return ['outcome' => 'present', 'noteId' => null];
		}

		$draft = new NoteDraft(objectUuid: $note['uuid'], message: $note['message'], visibility: $note['visibility']);
		if ($note['externalId'] !== null) {
			$draft = $draft->withExternalId(externalId: $note['externalId']);
		}

		$saved = $this->notes->postNote(draft: $draft, author: $author);

		if ($note['externalId'] !== null && isset($this->present[$note['uuid']]) === true) {
			$this->present[$note['uuid']]['ids'][$note['externalId']] = true;
		}

		return ['outcome' => 'created', 'noteId' => (int)($saved['id'] ?? 0)];
	}//end post()

	/**
	 * Whether the object already has the note; a message match is used up by the check.
	 *
	 * @param array{uuid: string, message: string, externalId: ?string} $note   The note.
	 * @param string                                                    $dedupe `externalId` or `message`.
	 *
	 * @return bool True when the object has it.
	 */
	private function consume(array $note, string $dedupe): bool {
		$present = $this->presentOn(uuid: $note['uuid']);
		if ($dedupe === 'externalId') {
			return $note['externalId'] !== null && isset($present['ids'][$note['externalId']]) === true;
		}

		if (($present['messages'][$note['message']] ?? 0) > 0) {
			$this->present[$note['uuid']]['messages'][$note['message']]--;
			return true;
		}

		return false;
	}//end consume()

	/**
	 * The external ids and message counts on an object, read once per firing.
	 *
	 * @param string $uuid The object uuid.
	 *
	 * @return array{ids: array<string, true>, messages: array<string, int>} What is there.
	 */
	private function presentOn(string $uuid): array {
		if (isset($this->present[$uuid]) === true) {
			return $this->present[$uuid];
		}

		$present = ['ids' => [], 'messages' => []];
		$offset  = 0;
		do {
			$query = new ObjectNotesQuery(objectUuid: $uuid, page: new ListQuery(limit: self::PAGE, offset: $offset));
			$page  = array_values($this->notes->listNotes(query: $query));
			foreach ($page as $existing) {
				$message = (string)($existing['message'] ?? '');
				$present['messages'][$message] = (($present['messages'][$message] ?? 0) + 1);
				if (is_string($existing['externalId'] ?? null) === true) {
					$present['ids'][$existing['externalId']] = true;
				}
			}

			$offset += self::PAGE;
			$full    = (count($page) === self::PAGE);
		} while ($full === true);

		$this->present[$uuid] = $present;

		return $present;
	}//end presentOn()
}//end class
