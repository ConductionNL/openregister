<?php

/**
 * What the object-note step writes through: the notes, and the timeline records of the notes it writes.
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
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;

/**
 * The notes the step lists and writes, and the timeline the notes it writes are recorded on.
 *
 * Without a timeline the notes are written as before and get no record.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
 */
final class ObjectNoteWriters {

	/**
	 * Constructor.
	 *
	 * @param NoteServiceInterface             $notes    Lists the notes an object has and writes new ones.
	 * @param SyncedNoteTimelineInterface|null $timeline Records a written note on its object's timeline.
	 */
	public function __construct(
		public readonly NoteServiceInterface $notes,
		public readonly ?SyncedNoteTimelineInterface $timeline=null,
	) {
	}//end __construct()
}//end class
