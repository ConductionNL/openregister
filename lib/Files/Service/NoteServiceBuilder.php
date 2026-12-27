<?php

/**
 * Builds NoteService from its collaborators.
 *
 * NoteService is a facade over NoteReading, NotePosting and NoteEditing, which
 * share one NoteComments. This builds that graph from the four collaborators
 * NoteService used to take itself, paired as a NoteStore and a NoteContext,
 * for the DI registrar and the tests.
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
 * Builds a NoteService and the role classes behind it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class NoteServiceBuilder {

	/**
	 * Build a NoteService.
	 *
	 * @param NoteStore   $store   The comments manager and the note's earlier versions
	 * @param NoteContext $context The accounts, and the timeline flags and hooks
	 *
	 * @return NoteService The service.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function build(NoteStore $store, NoteContext $context): NoteService {
		$comments = new NoteComments(store: $store, context: $context);

		return new NoteService(
			reading: new NoteReading(comments: $comments),
			posting: new NotePosting(comments: $comments),
			editing: new NoteEditing(comments: $comments)
		);
	}//end build()
}//end class
