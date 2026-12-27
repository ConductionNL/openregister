<?php
/**
 * SyncedNoteTimeline: the Notifications side of SyncedNoteTimelineInterface.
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

use OCA\OpenRegister\Kernel\Contracts\Notifications\SyncedNoteTimelineInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes or refreshes the timeline record of a note a flow wrote.
 *
 * No mention is applied and no reference recorded for such a note: a sync that loads
 * thousands of comments must not notify the people they name.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
 */
final class SyncedNoteTimeline implements SyncedNoteTimelineInterface {

	/**
	 * Constructor.
	 *
	 * @param SyncedNoteParts $parts  The notes and the timeline records.
	 * @param LoggerInterface $logger Logs a note left without its record.
	 */
	public function __construct(
		private readonly SyncedNoteParts $parts,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write the note's record, or bring an existing record in line with the note.
	 *
	 * @param string  $objectUuid The object the note is on.
	 * @param integer $noteId     The note.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
	 */
	#[\Override]
	public function recordSyncedNote(string $objectUuid, int $noteId): void {
		try {
			$byline = new NoteByline(objectUuid: $objectUuid, note: $this->parts->notes->getNote(noteId: $noteId));
			$this->parts->entries->recordByline(byline: $byline);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[SyncedNoteTimeline] Note '.$noteId.' was written but its record was not; it is missing from the timeline',
				['exception' => $e]
			);
		}
	}//end recordSyncedNote()
}//end class
