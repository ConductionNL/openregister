<?php

/**
 * How a note sits on its object's timeline: who reads it, whether the object still takes
 * notes, and the announcement of a new one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use OCA\OpenRegister\Event\AddedNote;
use OCA\OpenRegister\Event\ObjectNoteAddedEvent;
use OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\EntryClosureCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCP\Comments\IComment;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Bundles the timeline collaborators of a note: the visibility flag, the event dispatcher,
 * the closure check and the reader's groups. The last three are optional; without them
 * nothing is announced, nothing is refused and a note for named groups is read by nobody.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class NoteTimeline {

	/**
	 * Constructor.
	 *
	 * @param ObjectTimelineInterface      $visibility Normalises the internal/public flag.
	 * @param ?IEventDispatcher            $events     Announces a saved note (ObjectNoteAddedEvent); none is announced without it.
	 * @param ?EntryClosureCheckInterface  $closures   Refuses a note on an object closed to new entries; none is refused without it.
	 * @param ?AudienceGroupCheckInterface $audience   The reader's groups; without it a note for named groups is read by nobody.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function __construct(
		public readonly ObjectTimelineInterface $visibility,
		public readonly ?IEventDispatcher $events=null,
		public readonly ?EntryClosureCheckInterface $closures=null,
		public readonly ?AudienceGroupCheckInterface $audience=null,
	) {
	}//end __construct()
	/**
	 * Announce a stored note, when an event dispatcher is wired.
	 *
	 * Called after the save, so a listener never sees a note that is not stored.
	 *
	 * @param NoteDraft    $draft    The draft the note was written from.
	 * @param NoteAuthor   $author   Who wrote it.
	 * @param IComment     $comment  The stored comment.
	 * @param NoteMetadata $metadata Reads the visibility and audience stored on the comment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function announceAdded(NoteDraft $draft, NoteAuthor $author, IComment $comment, NoteMetadata $metadata): void {
		$this->events?->dispatchTyped(
			new ObjectNoteAddedEvent(
				objectUuid: $draft->objectUuid,
				note: self::addedNote(comment: $comment, draft: $draft, metadata: $metadata),
				actorType: trim($author->type),
				actorId: trim($author->id)
			)
		);
	}//end announceAdded()

	/**
	 * The stored note as the added-note event carries it: its id, visibility, audience and text.
	 *
	 * @param IComment     $comment  The stored comment.
	 * @param NoteDraft    $draft    The draft it was stored from, for the text as written.
	 * @param NoteMetadata $metadata Reads the visibility and audience stored on the comment.
	 *
	 * @return AddedNote The note for the event.
	 *
	 * @spec openspec/changes/archive/2026-12-05-notifications-new-notes-and-referrers/design.md
	 */
	private static function addedNote(IComment $comment, NoteDraft $draft, NoteMetadata $metadata): AddedNote {
		return new AddedNote(
			noteId: (string) $comment->getId(),
			visibility: $metadata->readVisibility(comment: $comment),
			audienceGroups: $metadata->readAudience(comment: $comment),
			message: $draft->message
		);
	}//end addedNote()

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
	public function mayReadNote(array $note): bool {
		$groups = ($note['audienceGroups'] ?? []);
		if ($groups === []) {
			return true;
		}

		return $this->audience?->mayReadGroups(audience: $groups) === true;
	}//end mayReadNote()
}//end class
