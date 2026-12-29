<?php

/**
 * The note an ObjectNoteAddedEvent announces: its id, who may see it and its text.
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
 * @link https://OpenRegister.app
 * @spec openspec/changes/archive/2026-12-05-notifications-new-notes-and-referrers/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

/**
 * A saved note: its id, its visibility, the groups it is restricted to and its text.
 *
 * @spec openspec/changes/archive/2026-12-05-notifications-new-notes-and-referrers/design.md
 */
final readonly class AddedNote {
	/**
	 * Constructor.
	 *
	 * @param string             $noteId         The saved note's id.
	 * @param string             $visibility     The note's normalised visibility, e.g. `public` or `internal`.
	 * @param array<int, string> $audienceGroups The groups the note is restricted to; empty for none.
	 * @param string             $message        The note's text, so a flow can act on it without reading the note again.
	 */
	public function __construct(
		public string $noteId,
		public string $visibility,
		public array $audienceGroups=[],
		public string $message='',
	) {
	}//end __construct()
}//end class
