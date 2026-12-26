<?php

/**
 * The two sync writes of a note, as the NoteSyncing trait implements them.
 *
 * The trait marks its methods #[\Override], so a class that uses it must
 * declare them in a parent: NoteServiceInterface does for NoteService, and
 * this interface does for NoteEditing, which hosts the trait since the split.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\NoteAttribution;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;

/**
 * Bring a synced note in line with its source, and set who wrote it there.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
interface NoteSyncWrites {

	/**
	 * Rewrite a synced note from its source.
	 *
	 * @param int       $noteId The note id.
	 * @param NoteDraft $draft  The source's version of the note.
	 *
	 * @return array<string, mixed> The note, with `synced` telling whether it changed.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function syncNote(int $noteId, NoteDraft $draft): array;

	/**
	 * Record the author a note had in its source.
	 *
	 * @param int             $noteId      The note id.
	 * @param NoteAttribution $attribution The author.
	 *
	 * @return array<string, mixed> The note.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function attributeNote(int $noteId, NoteAttribution $attribution): array;
}//end interface
