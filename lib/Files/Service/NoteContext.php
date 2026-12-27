<?php

/**
 * Around a note: who reads and writes it, and its timeline flags and hooks.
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

/**
 * Around a note: who reads and writes it, and its timeline flags and hooks.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class NoteContext {

	/**
	 * Constructor.
	 *
	 * @param NoteAccounts $accounts User session and user manager
	 * @param NoteTimeline $timeline The visibility flag, and the optional announcement, closure check and reader's groups
	 *
	 * @return void
	 */
	public function __construct(
		public readonly NoteAccounts $accounts,
		public readonly NoteTimeline $timeline,
	) {
	}//end __construct()
}//end class
