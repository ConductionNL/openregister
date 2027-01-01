<?php

/**
 * Puts the notes an object-note firing wrote on their objects' timelines.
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
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\Notifications\SyncedNoteTimelineInterface;

/**
 * A note the step created, synced or adopted gets its timeline record; a dry run records nothing.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
 */
final class ObjectNoteRecorder {

	/**
	 * The outcomes whose note gets a record: the note's text or author changed.
	 */
	private const RECORDED = ['created', 'updated', 'adopted'];

	/**
	 * Constructor.
	 *
	 * @param SyncedNoteTimelineInterface|null $timeline The timeline; without it nothing is recorded.
	 * @param string                           $mode     ObjectNotePosting::WRITE, or ::SIMULATE in a dry run.
	 */
	public function __construct(
		private readonly ?SyncedNoteTimelineInterface $timeline,
		private readonly string $mode,
	) {
	}//end __construct()

	/**
	 * Record the note of one outcome when it was written, and hand the outcome back.
	 *
	 * @param string                                   $objectUuid The object the note is on.
	 * @param array{outcome: string, noteId: int|null} $outcome    The note's outcome.
	 *
	 * @return array{outcome: string, noteId: int|null} The same outcome.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
	 */
	public function recorded(string $objectUuid, array $outcome): array {
		if ($this->timeline !== null && $this->mode === ObjectNotePosting::WRITE && in_array($outcome['outcome'] ?? null, self::RECORDED, true) === true) {
			$this->timeline->recordSyncedNote(objectUuid: $objectUuid, noteId: (int)$outcome['noteId']);
		}

		return $outcome;
	}//end recorded()
}//end class
