<?php
/**
 * ObjectNoteAsRightsInterface: whether a user may file a note on one object under another account.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The object-level `noteAs` check, for an area that files notes on objects it does not own.
 *
 * Processes asks it before the object-note step files a note under an `author`
 * other than the run identity. Only a block that declares `noteAs` admits
 * anybody; an absent or empty `noteAs` leaves the right to administrators.
 *
 * @spec openspec/changes/note-as-another-author-right/specs/flow-object-notes-and-follows/spec.md
 */
interface ObjectNoteAsRightsInterface {

	/**
	 * The verb.
	 *
	 * @var string
	 */
	public const VERB = 'noteAs';

	/**
	 * Whether the user may file a note on the object with this uuid under another account.
	 *
	 * @param string $uuid   The object uuid.
	 * @param string $userId The user the check is for.
	 *
	 * @return bool True when the object loads, its block declares `noteAs` and the user holds it; false otherwise.
	 *
	 * @throws \Throwable When loading the object, its schema or its block fails.
	 *
	 * @spec openspec/changes/note-as-another-author-right/specs/flow-object-notes-and-follows/spec.md
	 */
	public function mayNoteAsOnObject(string $uuid, string $userId): bool;
}//end interface
