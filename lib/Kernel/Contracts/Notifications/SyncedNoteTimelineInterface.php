<?php
/**
 * SyncedNoteTimelineInterface: puts a note a flow wrote on its object's timeline.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Notifications
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Notifications;

/**
 * The timeline record of a note a flow wrote, filed under the note's own author and time.
 *
 * A note written through the notes endpoint gets its record from that endpoint. A note a
 * flow writes (a synced comment) does not pass there, so the flow asks for its record here.
 * The author and time come from the stored note, never from the caller.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
 */
interface SyncedNoteTimelineInterface {

	/**
	 * Write the note's record, or bring an existing record in line with the note.
	 *
	 * Never throws: a note that stands without its record is logged, not undone.
	 *
	 * @param string  $objectUuid The object the note is on.
	 * @param integer $noteId     The note.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
	 */
	public function recordSyncedNote(string $objectUuid, int $noteId): void;
}//end interface
