<?php

/**
 * NotesController
 *
 * REST controller for note operations on OpenRegister objects.
 * Follows the FilesController pattern for sub-resource endpoints.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Notifications\Controller\Support\NoteObjectRoute;
use OCA\OpenRegister\Notifications\Controller\Support\NotePath;
use OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices;
use OCA\OpenRegister\Notifications\Controller\Support\NoteSteps;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * NotesController handles note operations for objects in registers.
 *
 * Provides REST API endpoints for managing notes (comments)
 * associated with OpenRegister objects.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class NotesController extends Controller {

	/**
	 * Resolves the object a route names and runs a step on it.
	 *
	 * @var NoteObjectRoute
	 */
	private readonly NoteObjectRoute $route;

	/**
	 * The step each endpoint runs on the object.
	 *
	 * @var NoteSteps
	 */
	private readonly NoteSteps $steps;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request object
	 * @param NotesControllerServices $services The notes controller services.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		NotesControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->route = new NoteObjectRoute(services: $services);
		$this->steps = new NoteSteps(services: $services);
	}//end __construct()

	/**
	 * List all notes for a specific object.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object
	 *
	 * @return JSONResponse JSON response with notes list
	 *
	 * A caller without `update` on the object is served the public view even
	 * when it asks for none: the flag is what makes a single timeline safe to
	 * show a citizen, and a filter a caller can drop is no filter at all.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 *
	 * @no-admin-idor-exempt Guarded downstream: onObject() resolves the object through ObjectService (read RBAC + multitenancy), 404 otherwise;
	 *   notes are filtered by the visibility the caller may see (visibility->effectiveFilter).
	 */
	public function index(
		string $register,
		string $schema,
		string $id,
	): JSONResponse {
		$path = new NotePath(register: $register, schema: $schema, id: $id);

		return $this->route->run(path: $path, step: $this->steps->list(params: $this->request->getParams()));
	}//end index()

	/**
	 * Download an object's notes as a journal sheet, oldest first: Markdown, or PDF with `?format=pdf`.
	 *
	 * The sheet holds exactly the notes the caller may list: the same
	 * visibility filter as {@see index()} applies, so a caller without
	 * `update` on the object gets the public view.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema   The schema slug or identifier
	 * @param string $id       The ID of the object
	 *
	 * @return DataDownloadResponse|JSONResponse The Markdown or PDF file, or the refusal
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-an-objects-notes-export-as-a-journal-sheet
	 *
	 * @no-admin-idor-exempt Guarded downstream, as index(): validateObject() resolves the object through ObjectService (read RBAC +
	 *   multitenancy), 404 otherwise; the sheet holds only the notes the caller may see (everyVisibleNote).
	 */
	public function journal(
		string $register,
		string $schema,
		string $id,
	): DataDownloadResponse|JSONResponse {
		$path = new NotePath(register: $register, schema: $schema, id: $id);

		return $this->route->journal(path: $path, format: $this->request->getParam('format'));
	}//end journal()

	/**
	 * Create a new note on a specific object.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object
	 *
	 * @return JSONResponse JSON response with the created note
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	public function create(
		string $register,
		string $schema,
		string $id,
	): JSONResponse {
		$path = new NotePath(register: $register, schema: $schema, id: $id);

		return $this->route->run(path: $path, step: $this->steps->create(path: $path, data: $this->request->getParams()));
	}//end create()

	/**
	 * Update a note.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object
	 * @param string $noteId The ID of the note to update
	 *
	 * @return JSONResponse JSON response with the updated note
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function update(
		string $register,
		string $schema,
		string $id,
		string $noteId,
	): JSONResponse {
		$path = new NotePath(register: $register, schema: $schema, id: $id);

		return $this->route->run(path: $path, step: $this->steps->update(noteId: (int)$noteId, data: $this->request->getParams()));
	}//end update()

	/**
	 * Update a note, reached over PATCH.
	 *
	 * The canonical verb for changing part of a note: a caller sends only the
	 * message, or only the visibility, and leaves the rest alone. The PUT
	 * route stays where it is so no existing client breaks, and both land on
	 * the same handler so the two verbs can never drift apart.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object
	 * @param string $noteId The ID of the note to update
	 *
	 * @return JSONResponse JSON response with the updated note
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function patch(
		string $register,
		string $schema,
		string $id,
		string $noteId,
	): JSONResponse {
		return $this->update(register: $register, schema: $schema, id: $id, noteId: $noteId);
	}//end patch()

	/**
	 * List what a note used to say.
	 *
	 * Reading the history is reading the note: the list is served to anyone
	 * the note list itself would serve, which for a caller without `update` on
	 * the object means the note has to be a public one.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object
	 * @param string $noteId The ID of the note whose history is read
	 *
	 * @return JSONResponse JSON response with the versions, newest first
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function versions(
		string $register,
		string $schema,
		string $id,
		string $noteId,
	): JSONResponse {
		$path = new NotePath(register: $register, schema: $schema, id: $id);

		return $this->route->run(path: $path, step: $this->steps->versions(noteId: (int)$noteId));
	}//end versions()

	/**
	 * Delete a note.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object
	 * @param string $noteId The ID of the note to delete
	 *
	 * @return JSONResponse JSON response confirming deletion
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function destroy(
		string $register,
		string $schema,
		string $id,
		string $noteId,
	): JSONResponse {
		$path = new NotePath(register: $register, schema: $schema, id: $id);

		return $this->route->run(path: $path, step: $this->steps->destroy(noteId: (int)$noteId));
	}//end destroy()

	/**
	 * Lock a note, so that nobody can edit or delete it any more.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object
	 * @param string $noteId The ID of the note to lock
	 *
	 * @return JSONResponse The locked note, or the refusal
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-a-note-can-be-locked-and-a-locked-note-is-immutable
	 */
	public function lock(
		string $register,
		string $schema,
		string $id,
		string $noteId,
	): JSONResponse {
		$path = new NotePath(register: $register, schema: $schema, id: $id);

		return $this->route->run(path: $path, step: $this->steps->lock(noteId: (int)$noteId));
	}//end lock()
}//end class
