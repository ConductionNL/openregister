<?php

/**
 * OpenRegister NoteAttribution.
 *
 * Who an existing note is attributed to: its actor and, for an author without an account,
 * the name the note shows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

/**
 * The actor an adopted note is filed under, with the name shown for an author without an account.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */
final class NoteAttribution {

	/**
	 * Constructor.
	 *
	 * @param NoteAuthor  $author The actor.
	 * @param string|null $name   The name shown for an external author; null for an account.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function __construct(
		public readonly NoteAuthor $author,
		public readonly ?string $name=null,
	) {
	}//end __construct()
}//end class
