<?php

/**
 * The comment side of a note: storing a draft, its visibility and audience metadata, and the ids on an object.
 *
 * Split off NoteService, which keeps the reads, the edit and lock rules and
 * the shape a note is returned in; this holds what is written onto and read
 * off the Nextcloud comment itself.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\Comments\NotFoundException as CommentsNotFoundException;

/**
 * Writes a note onto its comment and reads the note's metadata back off it.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class NoteComments {

	/**
	 * The key the visibility flag is stored under in the comment's metadata.
	 *
	 * A note is a Nextcloud comment, and a comment carries its own metadata
	 * array, so the flag needs no second table and no join. Other keys in that
	 * array are preserved on every write.
	 *
	 * @var string
	 */
	private const VISIBILITY_KEY = 'visibility';

	/**
	 * The key the groups a note is restricted to are stored under in the comment's metadata.
	 *
	 * @var string
	 */
	private const AUDIENCE_KEY = 'audienceGroups';

	/**
	 * How many notes are read per page when every note on an object is walked.
	 *
	 * `deleteNotesForObject()` has to name the comments before they go, and
	 * `getForObject()` is paged, so an object with four hundred notes would
	 * otherwise leave three hundred and fifty histories behind.
	 *
	 * @var integer
	 */
	private const SWEEP_PAGE = 100;

	/**
	 * Constructor.
	 *
	 * @param ICommentsManager        $commentsManager The comments store notes live in.
	 * @param NoteTimeline            $timeline        The visibility flag and the reader's groups.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ICommentsManager $commentsManager,
		private readonly NoteTimeline $timeline,
	) {
	}//end __construct()

	/**
	 * Create and save the comment a draft describes.
	 *
	 * @param NoteDraft  $draft  The note.
	 * @param NoteAuthor $author Its author.
	 *
	 * @throws InvalidArgumentException If a note for named groups is asked to be public.
	 *
	 * @return IComment The saved comment.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function store(NoteDraft $draft, NoteAuthor $author): IComment {
		$comment = $this->commentsManager->create(trim($author->type), trim($author->id), NoteService::OBJECT_TYPE, $draft->objectUuid);
		$this->applyDraft(comment: $comment, draft: $draft);
		$this->commentsManager->save($comment);

		return $comment;
	}//end store()

	/**
	 * Write a draft's place in its conversation, text, visibility and audience onto a new comment.
	 *
	 * @param IComment  $comment The new comment.
	 * @param NoteDraft $draft   The note.
	 *
	 * @throws InvalidArgumentException If a note for named groups is asked to be public.
	 *
	 * @return void
	 */
	private function applyDraft(IComment $comment, NoteDraft $draft): void {
		$visibility = $draft->visibility;
		if ($draft->parentId !== null) {
			$visibility = $this->replies()->attach(reply: $comment, draft: $draft);
		}

		$comment->setMessage($draft->message);
		$comment->setVerb('comment');
		$this->writeVisibility(comment: $comment, visibility: $visibility);
		$audience = $this->audienceOf(draft: $draft);
		if ($audience !== [] && $this->timeline->visibility->normalise(value: $visibility) === NoteDraft::PUBLIC_VISIBILITY) {
			throw new InvalidArgumentException('A note for named groups is internal and cannot be public');
		}

		$this->applyAudience(comment: $comment, groups: $audience);
		(new NoteExternalId())->apply(comment: $comment, externalId: $draft->externalId());
	}//end applyDraft()

	/**
	 * Write the flag onto a comment, leaving the rest of its metadata alone.
	 *
	 * @param IComment $comment The comment being written
	 * @param string|null $visibility The requested value; anything unknown lands as internal
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function writeVisibility(IComment $comment, ?string $visibility): void {
		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false) {
			$metaData = [];
		}

		$metaData[self::VISIBILITY_KEY] = $this->timeline->visibility->normalise(value: $visibility);
		$comment->setMetaData($metaData);
	}//end writeVisibility()

	/**
	 * The groups a new note is restricted to: the ones named, else its parent's.
	 *
	 * A reply to a note for named groups stays inside those groups, so a
	 * conversation never leaks out of its audience one reply at a time.
	 *
	 * @param NoteDraft $draft The note being written.
	 *
	 * @return array<int, string> The groups, empty for none.
	 */
	private function audienceOf(NoteDraft $draft): array {
		if ($draft->audienceGroups !== [] || $draft->parentId === null) {
			return $draft->audienceGroups;
		}

		try {
			$parent = $this->commentsManager->get((string)$draft->parentId);
		} catch (CommentsNotFoundException $e) {
			return [];
		}

		return $this->groupsOf(comment: $parent);
	}//end audienceOf()

	/**
	 * Write the groups onto a comment's metadata; nothing is written for none.
	 *
	 * @param IComment           $comment The comment being written.
	 * @param array<int, string> $groups  The groups, checked by the caller.
	 *
	 * @return void
	 */
	private function applyAudience(IComment $comment, array $groups): void {
		if ($groups === []) {
			return;
		}

		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false) {
			$metaData = [];
		}

		$metaData[self::AUDIENCE_KEY] = array_values($groups);
		$comment->setMetaData($metaData);
	}//end applyAudience()

	/**
	 * Read the groups a comment is restricted to.
	 *
	 * @param IComment $comment The comment being read.
	 *
	 * @return array<int, string> The groups, empty for none.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function groupsOf(IComment $comment): array {
		$metaData = $comment->getMetaData();
		if (is_array($metaData) === false || is_array($metaData[self::AUDIENCE_KEY] ?? null) === false) {
			return [];
		}

		return array_values(array_filter(array_map('strval', $metaData[self::AUDIENCE_KEY]), fn (string $group): bool => $group !== ''));
	}//end groupsOf()

	/**
	 * Read the flag off a comment, defaulting to internal.
	 *
	 * @param IComment $comment The comment being read
	 *
	 * @return string Either `internal` or `public`
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function visibilityOf(IComment $comment): string {
		$metaData = $comment->getMetaData();
		$stored = null;
		if (is_array($metaData) === true && isset($metaData[self::VISIBILITY_KEY]) === true
			&& is_string($metaData[self::VISIBILITY_KEY]) === true
		) {
			$stored = $metaData[self::VISIBILITY_KEY];
		}

		return $this->timeline->visibility->normalise(value: $stored);
	}//end visibilityOf()

	/**
	 * Every note id on an object, walked page by page.
	 *
	 * @param string $objectUuid The UUID of the OpenRegister object
	 *
	 * @return int[] The note ids
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function noteIds(string $objectUuid): array {
		$ids = [];
		$offset = 0;

		do {
			$page = $this->noteIdsOnPage(objectUuid: $objectUuid, offset: $offset);
			$ids = array_merge($ids, $page);
			$offset += self::SWEEP_PAGE;
			$fullPage = (count($page) === self::SWEEP_PAGE);
		} while ($fullPage === true);

		return $ids;
	}//end noteIds()

	/**
	 * The note ids on one sweep page of an object.
	 *
	 * @param string $objectUuid The UUID of the OpenRegister object
	 * @param int    $offset     The first note of the page.
	 *
	 * @return int[] The note ids
	 */
	private function noteIdsOnPage(string $objectUuid, int $offset): array {
		$comments = $this->commentsManager->getForObject(
			NoteService::OBJECT_TYPE,
			$objectUuid,
			self::SWEEP_PAGE,
			$offset
		);

		return array_map(static fn (IComment $comment): int => (int) $comment->getId(), $comments);
	}//end noteIdsOnPage()

	/**
	 * Whether the current reader may read a note, given the groups it is restricted to.
	 *
	 * A note without groups is everyone's who may read the object's notes.
	 * Without the audience service nobody is a member, so a restricted note
	 * is read by nobody rather than by everybody.
	 *
	 * @param array<string, mixed> $note The note as commentToArray() returned it.
	 *
	 * @return boolean True when the reader may read it.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function mayRead(array $note): bool {
		$groups = ($note['audienceGroups'] ?? []);
		if ($groups === []) {
			return true;
		}

		return $this->timeline->audience?->mayReadGroups(audience: $groups) === true;
	}//end mayRead()

	/**
	 * Where a note sits in a conversation, and the checks a reply passes.
	 *
	 * @return NoteReplies
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function replies(): NoteReplies {
		return new NoteReplies(commentsManager: $this->commentsManager, visibility: $this->timeline->visibility);
	}//end replies()

}//end class
