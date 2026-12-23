<?php

/**
 * OpenRegister note reading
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

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Reads an object's notes and a note's versions, as the caller may read them.
 *
 * Split out of NotesController (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class NoteReading {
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
	 * List the object's notes the caller may read.
	 *
	 * A caller without `update` on the object is served the public view even
	 * when it asks for none: the flag is what makes a single timeline safe to
	 * show a citizen, and a filter a caller can drop is no filter at all.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return JSONResponse The notes.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function list(ObjectEntity $object, array $params): JSONResponse {
		$mayManage = $this->services->visibility->mayManage(object: $object);
		$filter = $this->services->visibility->effectiveFilter(object: $object, requested: $this->requestedVisibility(params: $params));

		$page  = new ListQuery(limit: (int)($params['limit'] ?? 50), offset: (int)($params['offset'] ?? 0));
		$notes = $this->services->noteService->listNotes(
			query: new ObjectNotesQuery(objectUuid: (string)$object->getUuid(), page: $page, visibility: $filter)
		);

		return new JSONResponse(data: ['results' => $notes, 'total' => count($notes), 'visibility' => $filter, 'canSetVisibility' => $mayManage]);
	}//end list()

	/**
	 * The visibility a list request asks for, or null when it names none.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return string|null The visibility, or null.
	 */
	private function requestedVisibility(array $params): ?string {
		if (isset($params['visibility']) === true && is_string($params['visibility']) === true) {
			return $params['visibility'];
		}

		return null;
	}//end requestedVisibility()

	/**
	 * List what one of the object's notes used to say.
	 *
	 * Reading the history is reading the note: a note that is not there is a
	 * 404, and a reader who may not see an internal note may not read the
	 * texts it replaced either — the same filter the note list applies.
	 *
	 * @param ObjectEntity $object The object.
	 * @param int          $noteId The note.
	 *
	 * @return JSONResponse The versions, newest first, or a 404.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function versions(ObjectEntity $object, int $noteId): JSONResponse {
		try {
			$this->services->noteService->requireNoteOf(objectUuid: (string)$object->getUuid(), noteId: $noteId);
			$note = $this->services->noteService->getNote(noteId: $noteId);
		} catch (Exception $e) {
			return new JSONResponse(data: ['error' => 'Note not found'], statusCode: 404);
		}

		$filter = $this->services->visibility->effectiveFilter(object: $object, requested: null);
		if (count($this->services->visibility->filterRows(rows: [$note], filter: $filter)) === 0) {
			return new JSONResponse(data: ['error' => 'Note not found'], statusCode: 404);
		}

		$versions = $this->services->noteService->noteVersions(noteId: $noteId);

		return new JSONResponse(data: ['results' => $versions, 'total' => count($versions)]);
	}//end versions()
}//end class
