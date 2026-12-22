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

use Closure;
use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;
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
	 * @var array<string, array{ids: array<string, true>, messages: array<string, int>, unlinked: array<int, string>}>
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
	 * Post one note unless the object already has it; the author is resolved only for a note to post.
	 *
	 * @param array{uuid: string, message: string, externalId: ?string, visibility: ?string, dedupe: string, source?: ?NoteSource, createdAt?: ?DateTimeImmutable, authorName?: ?string} $note   The note and its dedupe mode (`externalId`, `message` or `none`).
	 * @param Closure(): NoteAuthor                                                                                                                                        $author Who the note is filed under.
	 *
	 * @return array{outcome: string, noteId: int|null} `created` with the new note's id, or `present`.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function post(array $note, Closure $author): array {
		if ($note['dedupe'] !== 'none' && $this->consume(note: $note, dedupe: $note['dedupe']) === true) {
			return ['outcome' => 'present', 'noteId' => null];
		}

		$adopted = $this->adopted(note: $note);
		if ($adopted !== null) {
			return $adopted;
		}

		$writer = $author();
		$saved  = $this->notes->postNote(draft: $this->draftOf(note: $note, author: $writer), author: $writer);

		if ($note['externalId'] !== null && isset($this->present[$note['uuid']]) === true) {
			$this->present[$note['uuid']]['ids'][$note['externalId']] = true;
		}

		return ['outcome' => 'created', 'noteId' => (int)($saved['id'] ?? 0)];
	}//end post()

	/**
	 * With `adopt`, link the one un-linked note the comment matches instead of writing a new one.
	 *
	 * Null when the step does not adopt, or nothing matches and `adopt` is not `only` (the note is
	 * then written). `ambiguous` leaves two or more matching notes alone; `unmatched` is returned
	 * only for `adopt: only`, which never writes a note.
	 *
	 * @param array $note The note, with `adopt` (`true`, `only` or absent) and its source link.
	 *
	 * @return array{outcome: string, noteId: int|null}|null The outcome, or null to write the note.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	private function adopted(array $note): ?array {
		if (in_array(($note['adopt'] ?? false), [true, 'only'], true) === false || $note['externalId'] === null) {
			return null;
		}

		$ids = (new ObjectNoteAdoption())->matches(unlinked: $this->presentOn(uuid: $note['uuid'])['unlinked'], message: $note['message']);
		if (count($ids) === 1) {
			return $this->adopt(note: $note, noteId: $ids[0]);
		}

		$outcomes = [0 => ['outcome' => 'unmatched', 'noteId' => null]];
		if (count($ids) === 0 && $note['adopt'] === true) {
			return null;
		}

		return ($outcomes[count($ids)] ?? ['outcome' => 'ambiguous', 'noteId' => null]);
	}//end adopted()

	/**
	 * Link one existing note to the comment's source; it counts as present from now on.
	 *
	 * @param array $note   The note, with its source link.
	 * @param int   $noteId The note to link.
	 *
	 * @return array{outcome: string, noteId: int} `adopted` with the note's id.
	 */
	private function adopt(array $note, int $noteId): array {
		$source = (($note['source'] ?? null) ?? NoteSource::fromArray(raw: ['externalId' => $note['externalId']]));
		$this->notes->linkNote(noteId: $noteId, source: $source);
		unset($this->present[$note['uuid']]['unlinked'][$noteId]);
		$this->present[$note['uuid']]['ids'][$note['externalId']] = true;

		return ['outcome' => 'adopted', 'noteId' => $noteId];
	}//end adopt()

	/**
	 * The draft of a note: its text, visibility, source link and time, and the name of an external author.
	 *
	 * @param array      $note   The note.
	 * @param NoteAuthor $author Who it is filed under.
	 *
	 * @return NoteDraft The draft.
	 */
	private function draftOf(array $note, NoteAuthor $author): NoteDraft {
		$draft = new NoteDraft(
			objectUuid: $note['uuid'],
			message: $note['message'],
			visibility: $note['visibility'],
			audienceGroups: ($note['audienceGroups'] ?? [])
		);
		if (($note['source'] ?? null) instanceof NoteSource) {
			$draft = $draft->withSource(source: $note['source']);
		} else if ($note['externalId'] !== null) {
			$draft = $draft->withExternalId(externalId: $note['externalId']);
		}

		if (($note['createdAt'] ?? null) instanceof DateTimeImmutable) {
			$draft = $draft->withCreatedAt(createdAt: $note['createdAt']);
		}

		if ($author->type === NoteAuthor::EXTERNAL) {
			$draft = $draft->withAuthorName(authorName: (string)($note['authorName'] ?? $author->id));
		}

		return $draft;
	}//end draftOf()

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
	 * @return array{ids: array<string, true>, messages: array<string, int>, unlinked: array<int, string>} What is there.
	 */
	private function presentOn(string $uuid): array {
		if (isset($this->present[$uuid]) === true) {
			return $this->present[$uuid];
		}

		$present = ['ids' => [], 'messages' => [], 'unlinked' => []];
		$offset  = 0;
		do {
			$query = new ObjectNotesQuery(objectUuid: $uuid, page: new ListQuery(limit: self::PAGE, offset: $offset));
			$page  = array_values($this->notes->listNotes(query: $query));
			foreach ($page as $existing) {
				$message = (string)($existing['message'] ?? '');
				$present['messages'][$message] = (($present['messages'][$message] ?? 0) + 1);
				if (is_string($existing['externalId'] ?? null) === true) {
					$present['ids'][$existing['externalId']] = true;
					continue;
				}

				$present['unlinked'][(int) ($existing['id'] ?? 0)] = $message;
			}

			$offset += self::PAGE;
			$full    = (count($page) === self::PAGE);
		} while ($full === true);

		$this->present[$uuid] = $present;

		return $present;
	}//end presentOn()
}//end class
