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
 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\EntryClosureCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Bundles the timeline collaborators of a note: the visibility flag, the event dispatcher,
 * the closure check and the reader's groups. The last three are optional; without them
 * nothing is announced, nothing is refused and a note for named groups is read by nobody.
 *
 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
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
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	public function __construct(
		public readonly ObjectTimelineInterface $visibility,
		public readonly ?IEventDispatcher $events=null,
		public readonly ?EntryClosureCheckInterface $closures=null,
		public readonly ?AudienceGroupCheckInterface $audience=null,
	) {
	}//end __construct()

	/**
	 * Whether the current reader may read a note, given the groups it is restricted to.
	 *
	 * A note without groups is everyone's who may read the object's notes.
	 * Without the audience service nobody is a member, so a restricted note
	 * is read by nobody rather than by everybody.
	 *
	 * @param array<string, mixed> $note The note as NoteService::commentToArray() returned it.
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
