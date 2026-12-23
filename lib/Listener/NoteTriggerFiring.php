<?php

/**
 * OpenRegister NoteTriggerFiring
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

/**
 * One note trigger to fire: its id and the note's context.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
 */
final class NoteTriggerFiring {
	/**
	 * Constructor.
	 *
	 * @param string               $event   The trigger id, e.g. `object.noteEdited`.
	 * @param array<string, mixed> $context The note's firing context.
	 */
	public function __construct(
		public readonly string $event,
		public readonly array $context,
	) {
	}//end __construct()
}//end class
