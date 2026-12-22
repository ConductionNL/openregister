<?php

/**
 * OpenRegister note source linking
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Links an existing note to the source it was copied from, for an administrator only.
 *
 * Its text and author stay as they are. A plain user never sets a source
 * link: the link is what a sync trusts when it rewrites a note.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) NoteSource::fromArray is the value's named constructor.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-an-administrator-links-a-note-to-its-source-through-the-note-api-req-syn-008
 */
final class NoteSourceLinking {
	/**
	 * Constructor.
	 *
	 * @param NotesControllerServices $services The notes services.
	 */
	public function __construct(
		private readonly NotesControllerServices $services,
	) {
	}//end __construct()

	/**
	 * Link the note to the source the payload names, or refuse.
	 *
	 * @param ObjectNote $target The object and the note on it.
	 * @param mixed      $raw    The payload's `sourceLink`.
	 *
	 * @return JSONResponse The linked note, 403 for a non-administrator, 400 for a link without an id.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-an-administrator-links-a-note-to-its-source-through-the-note-api-req-syn-008
	 */
	public function link(ObjectNote $target, mixed $raw): JSONResponse {
		if ($this->services->administrators?->callerIsAdministrator() !== true) {
			return new JSONResponse(data: ['error' => 'Only an administrator may link a note to its source'], statusCode: 403);
		}

		$source = $this->sourceOf(raw: $raw);
		if ($source === null) {
			return new JSONResponse(data: ['error' => 'A source link needs an externalId'], statusCode: 400);
		}

		return new JSONResponse(data: $this->services->noteService->linkNote(noteId: $target->noteId, source: $source));
	}//end link()

	/**
	 * The source link of the payload, or null when it names no source id.
	 *
	 * @param mixed $raw The payload's `sourceLink`.
	 *
	 * @return NoteSource|null The link.
	 */
	private function sourceOf(mixed $raw): ?NoteSource {
		if (is_array($raw) === false) {
			return null;
		}

		$source = NoteSource::fromArray(raw: $raw);
		if ($source?->externalId() === null) {
			return null;
		}

		return $source;
	}//end sourceOf()
}//end class
