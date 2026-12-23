<?php

/**
 * Where a note is kept: the comments manager and the note's earlier versions.
 *
 * One of the two halves NoteComments is built from.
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

use OCP\Comments\ICommentsManager;

/**
 * Where a note is kept: the comments manager and the note's earlier versions.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class NoteStore {

	/**
	 * Constructor.
	 *
	 * @param ICommentsManager $commentsManager Comments manager for CRUD operations
	 * @param NoteVersionService $versions Keeps and reads what a note said before
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ICommentsManager $commentsManager,
		public readonly NoteVersionService $versions,
	) {
	}//end __construct()
}//end class
