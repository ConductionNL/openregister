<?php
/**
 * SyncedNoteParts: what SyncedNoteTimeline reads and writes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Timeline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Timeline;

use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;

/**
 * The stored notes and the timeline records a synced note's record is written from and to.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
 */
final readonly class SyncedNoteParts {

	/**
	 * Constructor.
	 *
	 * @param NoteServiceInterface  $notes   Reads the stored note.
	 * @param TimelineEntryService  $entries Writes the record.
	 */
	public function __construct(
		public NoteServiceInterface $notes,
		public TimelineEntryService $entries,
	) {
	}//end __construct()
}//end class
