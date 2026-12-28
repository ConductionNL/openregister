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
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAttribution;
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
 * @SuppressWarnings(PHPMD.StaticAccess) NoteSource::fromArray is the value's named constructor.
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
	 * The mode of a run that writes its notes.
	 *
	 * @var string
	 */
	public const WRITE = 'write';

	/**
	 * The mode of a dry run: nothing is written.
	 *
	 * @var string
	 */
	public const SIMULATE = 'simulate';

	/**
	 * Per object uuid, the external ids and message counts already present.
	 *
	 * @var array<string, array{ids: array<string, int>, messages: array<string, int>, unlinked: array<int, string>, texts: array<int, string>}>
	 */
	private array $present = [];

	/**
	 * Marks the notes of comments the source deleted.
	 *
	 * @var ObjectNoteRetirement
	 */
	private readonly ObjectNoteRetirement $retirement;

	/**
	 * Constructor.
	 *
	 * @param NoteServiceInterface $notes Lists the notes an object has and writes new ones.
	 * @param string               $mode  WRITE, or SIMULATE in a dry run: every outcome is decided, nothing is written.
	 */
	public function __construct(
		private readonly NoteServiceInterface $notes,
		private readonly string $mode=self::WRITE,
	) {
		$this->retirement = new ObjectNoteRetirement(notes: $notes, simulate: $mode === self::SIMULATE);
	}//end __construct()

	/**
	 * Post one note unless the object already has it; the author is resolved only for a note to post.
	 *
	 * @param array                 $note   The note: `uuid`, `message`, `externalId`, `visibility`, `dedupe`
	 *                                      (`externalId`, `message` or `none`) and optionally `audienceGroups`,
	 *                                      `source`, `createdAt`, `authorName` and `adopt`.
	 * @param Closure(): NoteAuthor $author Who the note is filed under.
	 *
	 * @return array{outcome: string, noteId: int|null} `created` with the new note's id, or `present`.
	 *                                                  A comment the source deleted is `deleted` or `absent`.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function post(array $note, Closure $author): array {
		$known = $this->known(note: $note, author: $author);
		if ($known !== null) {
			return $known;
		}

		$writer = $author();
		$saved  = $this->created(draft: $this->draftOf(note: $note, author: $writer), author: $writer);

		if ($note['externalId'] !== null && isset($this->present[$note['uuid']]) === true) {
			$this->present[$note['uuid']]['ids'][$note['externalId']] = (int)($saved['id'] ?? 0);
		}

		return ['outcome' => 'created', 'noteId' => (int)($saved['id'] ?? 0)];
	}//end post()

	/**
	 * The outcome for a note the step does not write: a comment the source deleted
	 * ({@see ObjectNoteRetirement}), a note the object already has, or an adopted note; null to write it.
	 *
	 * @param array                 $note   The note.
	 * @param Closure(): NoteAuthor $author Who the note is filed under.
	 *
	 * @return array{outcome: string, noteId: int|null}|null The outcome, or null.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-marks-a-note-whose-source-was-deleted-req-syn-013
	 */
	private function known(array $note, Closure $author): ?array {
		if (($note['deleted'] ?? false) === true) {
			return $this->retirement->retire(note: $note, ids: $this->idsOf(note: $note));
		}

		if ($note['dedupe'] !== 'none' && $this->consume(note: $note, dedupe: $note['dedupe']) === true) {
			return $this->presentOrSynced(note: $note);
		}

		return $this->adopted(note: $note, author: $author);
	}//end known()

	/**
	 * A note the object already has: with `sync`, its text is brought in line with the source.
	 *
	 * @param array $note The note, with `sync` and its source id.
	 *
	 * @return array{outcome: string, noteId: int|null} `updated` when the text changed, else `present`.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-brings-a-synced-notes-text-in-line-with-its-source-req-syn-007
	 */
	private function presentOrSynced(array $note): array {
		$noteId = ($this->idsOf(note: $note)[$note['externalId'] ?? ''] ?? null);
		if (($note['sync'] ?? false) !== true || is_int($noteId) === false || $noteId <= 0) {
			return ['outcome' => 'present', 'noteId' => $this->namedNote(note: $note)];
		}

		$synced = $this->synced(noteId: $noteId, note: $note);
		$outcome = 'present';
		if (($synced['synced'] ?? false) === true) {
			$outcome = 'updated';
		}

		return ['outcome' => $outcome, 'noteId' => $noteId];
	}//end presentOrSynced()

	/**
	 * With `adopt`, link the one un-linked note the comment matches instead of writing a new one.
	 *
	 * The note is matched on `adoptText` when the step renders one (for a part of a long comment:
	 * the whole comment), else on its text. An adopted note whose text is not the note's own, such
	 * as a cut-off copy adopted as part 1, is rewritten to it.
	 *
	 * Null when the step does not adopt, or nothing matches and `adopt` is not `only` (the note is
	 * then written). `ambiguous` leaves two or more matching notes alone; `unmatched` is returned
	 * only for `adopt: only`, which never writes a note.
	 *
	 * @param array                 $note   The note, with `adopt` (`true`, `only` or absent), `adoptAuthor`
	 *                                      and its source link.
	 * @param Closure(): NoteAuthor $author Who the note is filed under, resolved only for `adoptAuthor`.
	 *
	 * @return array{outcome: string, noteId: int|null}|null The outcome, or null to write the note.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	private function adopted(array $note, Closure $author): ?array {
		$linkable = ($note['externalId'] !== null || ($note['dedupe'] ?? 'none') === 'noteId');
		if (in_array(($note['adopt'] ?? false), [true, 'only'], true) === false || $linkable === false) {
			return null;
		}

		$wanted = ($note['adoptText'] ?? $note['message']);
		$ids    = (new ObjectNoteAdoption())->matches(unlinked: $this->presentOn(uuid: $note['uuid'])['unlinked'], message: $wanted);
		if (count($ids) === 1) {
			$this->attributed(note: ['noteId' => $ids[0]] + $note, author: $author);
			return $this->adopt(note: $note, noteId: $ids[0]);
		}

		return $this->notAdopted(matches: count($ids), mode: $note['adopt']);
	}//end adopted()

	/**
	 * The outcome when no single note matched: `ambiguous` for several, `unmatched` for none with
	 * `adopt: only`, else null so the note is written.
	 *
	 * @param int         $matches How many notes matched.
	 * @param bool|string $mode    The adopt mode.
	 *
	 * @return array{outcome: string, noteId: null}|null The outcome.
	 */
	private function notAdopted(int $matches, bool|string $mode): ?array {
		if ($matches > 1) {
			return ['outcome' => 'ambiguous', 'noteId' => null];
		}

		if ($mode === 'only') {
			return ['outcome' => 'unmatched', 'noteId' => null];
		}

		return null;
	}//end adopted()

	/**
	 * Link one existing note to the comment's source; it counts as present from now on.
	 *
	 * A note that reads otherwise than the comment's text (whitespace collapsed), such as a cut-off
	 * copy adopted as part 1, is rewritten to it through the sync path; a dry run rewrites nothing.
	 *
	 * @param array $note   The note, with its source link.
	 * @param int   $noteId The note to link.
	 *
	 * @return array{outcome: string, noteId: int} `adopted` with the note's id.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-adopts-a-cut-off-note-as-the-first-part-of-a-long-comment-req-syn-015
	 */
	private function adopt(array $note, int $noteId): array {
		unset($this->present[$note['uuid']]['unlinked'][$noteId]);
		if ($note['externalId'] !== null) {
			$source = (($note['source'] ?? null) ?? NoteSource::fromArray(raw: ['externalId' => $note['externalId']]));
			$this->linked(noteId: $noteId, source: $source);
			$this->present[$note['uuid']]['ids'][$note['externalId']] = $noteId;
		}
		if ((new ObjectNoteAdoption())->sameReading(one: ($this->present[$note['uuid']]['texts'][$noteId] ?? ''), other: $note['message']) === false) {
			$this->synced(noteId: $noteId, note: $note);
		}

		return ['outcome' => 'adopted', 'noteId' => $noteId];
	}//end adopt()

	/**
	 * With `adoptAuthor`, file the adopted note under the step's author; nothing changes in a dry run.
	 *
	 * An author without an account keeps the source's name, as a written note does.
	 *
	 * @param array                 $note   The note, with `noteId` (the adopted note) and `adoptAuthor`.
	 * @param Closure(): NoteAuthor $author Who the note is filed under.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-adopting-a-note-can-set-its-author-req-syn-012
	 */
	private function attributed(array $note, Closure $author): void {
		if (($note['adoptAuthor'] ?? false) !== true || $this->mode === self::SIMULATE) {
			return;
		}

		$writer = $author();
		$name   = null;
		if ($writer->type === NoteAuthor::EXTERNAL) {
			$name = (string)($note['authorName'] ?? $writer->id);
		}

		$this->notes->attributeNote(noteId: (int)$note['noteId'], attribution: new NoteAttribution(author: $writer, name: $name));
	}//end attributed()

	/**
	 * The draft of a note: its text, visibility, source link and time, and the name of an external author.
	 *
	 * @param array      $note   The note.
	 * @param NoteAuthor $author Who it is filed under.
	 *
	 * @return NoteDraft The draft.
	 */
	private function draftOf(array $note, NoteAuthor $author): NoteDraft {
		$draft = $this->linkedDraft(note: $note);
		if (($note['createdAt'] ?? null) instanceof DateTimeImmutable) {
			$draft = $draft->withCreatedAt(createdAt: $note['createdAt']);
		}

		if ($author->type === NoteAuthor::EXTERNAL) {
			$draft = $draft->withAuthorName(authorName: (string)($note['authorName'] ?? $author->id));
		}

		return $draft;
	}//end draftOf()

	/**
	 * The draft of a note's text, visibility and audience, with its source link or source id.
	 *
	 * @param array $note The note.
	 *
	 * @return NoteDraft The draft.
	 */
	private function linkedDraft(array $note): NoteDraft {
		$draft = new NoteDraft(
			objectUuid: $note['uuid'],
			message: $note['message'],
			visibility: $note['visibility'],
			audienceGroups: ($note['audienceGroups'] ?? [])
		);
		if (($note['source'] ?? null) instanceof NoteSource) {
			return $draft->withSource(source: $note['source']);
		}

		if ($note['externalId'] !== null) {
			return $draft->withExternalId(externalId: $note['externalId']);
		}

		return $draft;
	}//end linkedDraft()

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

		if ($dedupe === 'noteId') {
			return $this->namedNote(note: $note) !== null;
		}

		if (($present['messages'][$note['message']] ?? 0) > 0) {
			$this->present[$note['uuid']]['messages'][$note['message']]--;
			return true;
		}

		return false;
	}//end consume()

	/**
	 * The source ids of the notes on the object; for `dedupe: noteId` only the note the step names, under its source id.
	 *
	 * @param array $note The note.
	 *
	 * @return array<string, int> Note ids by source id.
	 *
	 * @spec openspec/changes/object-note-by-note-id/specs/flow-object-notes-and-follows/spec.md
	 */
	private function idsOf(array $note): array {
		if (($note['dedupe'] ?? 'none') !== 'noteId') {
			return $this->presentOn(uuid: $note['uuid'])['ids'];
		}

		$named = $this->namedNote(note: $note);
		if ($named === null) {
			return [];
		}

		return [($note['externalId'] ?? '') => $named];
	}//end idsOf()

	/**
	 * The note a `dedupe: noteId` step names, when that note is on the object; null otherwise.
	 *
	 * @param array $note The note.
	 *
	 * @return int|null The note id.
	 *
	 * @spec openspec/changes/object-note-by-note-id/specs/flow-object-notes-and-follows/spec.md
	 */
	private function namedNote(array $note): ?int {
		$noteId = ($note['noteId'] ?? null);
		if (($note['dedupe'] ?? 'none') !== 'noteId' || is_int($noteId) === false) {
			return null;
		}

		if (isset($this->presentOn(uuid: $note['uuid'])['texts'][$noteId]) === false) {
			return null;
		}

		return $noteId;
	}//end namedNote()

	/**
	 * Post a note; in a dry run nothing is posted and the note has no id.
	 *
	 * @param NoteDraft  $draft  The note.
	 * @param NoteAuthor $author Who it is filed under.
	 *
	 * @return array<string, mixed> The posted note.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-dry-run-reports-what-a-note-step-would-do-req-syn-011
	 */
	private function created(NoteDraft $draft, NoteAuthor $author): array {
		if ($this->mode === self::SIMULATE) {
			return ['id' => 0];
		}

		return $this->notes->postNote(draft: $draft, author: $author);
	}//end created()

	/**
	 * Sync a note to its source; in a dry run it would change when its text differs.
	 *
	 * @param int   $noteId The note.
	 * @param array $note   The source's note.
	 *
	 * @return array<string, mixed> The sync, with `synced`.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-dry-run-reports-what-a-note-step-would-do-req-syn-011
	 */
	private function synced(int $noteId, array $note): array {
		if ($this->mode === self::SIMULATE) {
			return ['synced' => ($this->present[$note['uuid']]['texts'][$noteId] ?? null) !== $note['message']];
		}

		return $this->notes->syncNote(noteId: $noteId, draft: $this->linkedDraft(note: $note));
	}//end synced()

	/**
	 * Link a note to its source; nothing is linked in a dry run.
	 *
	 * @param int        $noteId The note.
	 * @param NoteSource $source The source link.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-dry-run-reports-what-a-note-step-would-do-req-syn-011
	 */
	private function linked(int $noteId, NoteSource $source): void {
		if ($this->mode !== self::SIMULATE) {
			$this->notes->linkNote(noteId: $noteId, source: $source);
		}
	}//end linked()

	/**
	 * The external ids and message counts on an object, read once per firing.
	 *
	 * @param string $uuid The object uuid.
	 *
	 * @return array{ids: array<string, int>, messages: array<string, int>, unlinked: array<int, string>, texts: array<int, string>} What is there.
	 */
	private function presentOn(string $uuid): array {
		if (isset($this->present[$uuid]) === true) {
			return $this->present[$uuid];
		}

		$present = ['ids' => [], 'messages' => [], 'unlinked' => [], 'texts' => []];
		$offset  = 0;
		do {
			$query = new ObjectNotesQuery(objectUuid: $uuid, page: new ListQuery(limit: self::PAGE, offset: $offset));
			$page  = array_values($this->notes->listNotes(query: $query));
			foreach ($page as $existing) {
				$present = $this->recorded(present: $present, existing: $existing);
			}

			$offset += self::PAGE;
			$full    = (count($page) === self::PAGE);
		} while ($full === true);

		$this->present[$uuid] = $present;

		return $present;
	}//end presentOn()

	/**
	 * What is there, with one more existing note counted: its text, and its source id or, for a
	 * note without one, its id and text for adoption.
	 *
	 * @param array<string, array<array-key, mixed>> $present  What is there so far: ids, messages, unlinked and texts.
	 * @param array<string, mixed>                  $existing The existing note.
	 *
	 * @return array{ids: array<string, int>, messages: array<string, int>, unlinked: array<int, string>, texts: array<int, string>} What is there.
	 */
	private function recorded(array $present, array $existing): array {
		$message = (string)($existing['message'] ?? '');
		$present['messages'][$message] = (($present['messages'][$message] ?? 0) + 1);
		$present['texts'][(int) ($existing['id'] ?? 0)] = $message;
		if (is_string($existing['externalId'] ?? null) === true) {
			$present['ids'][$existing['externalId']] = (int)($existing['id'] ?? 0);
			$this->retirement->remember(existing: $existing);
			return $present;
		}

		$present['unlinked'][(int) ($existing['id'] ?? 0)] = $message;

		return $present;
	}//end recorded()
}//end class
