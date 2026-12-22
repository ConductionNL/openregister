<?php

/**
 * A note on an object was edited or deleted.
 *
 * Dispatched by NoteService after the change is stored, for an edit through
 * the note API, a sync rewrite and a delete. It is what the
 * `object.noteEdited` and `object.noteDeleted` flow triggers fire on, so a
 * flow can carry the change to the system the note was copied from.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCP\EventDispatcher\Event;

/**
 * A note on an object was edited or deleted.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
 */
class ObjectNoteChangedEvent extends Event {

	/**
	 * The change of an edited note.
	 *
	 * @var string
	 */
	public const EDITED = 'edited';

	/**
	 * The change of a deleted note.
	 *
	 * @var string
	 */
	public const DELETED = 'deleted';

	/**
	 * Constructor.
	 *
	 * @param string                                                  $objectUuid The object the note hangs (or hung) on.
	 * @param array{noteId: string, change: string, visibility: string} $note       The note's id, the change (EDITED or DELETED)
	 *                                                                            and the note's normalised visibility.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
	 */
	public function __construct(
		private readonly string $objectUuid,
		private readonly array $note,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * The object the note hangs on.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
	 */
	public function getObjectUuid(): string {
		return $this->objectUuid;
	}//end getObjectUuid()

	/**
	 * The note's id.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
	 */
	public function getNoteId(): string {
		return $this->note['noteId'];
	}//end getNoteId()

	/**
	 * What happened to the note: EDITED or DELETED.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
	 */
	public function getChange(): string {
		return $this->note['change'];
	}//end getChange()

	/**
	 * The note's normalised visibility.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
	 */
	public function getVisibility(): string {
		return $this->note['visibility'];
	}//end getVisibility()
}//end class
