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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteEdit;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use Exception;
use OCA\OpenRegister\Notifications\Controller\Support\AddressedObject;
use OCA\OpenRegister\Notifications\Controller\Support\NotePath;
use OCA\OpenRegister\Notifications\Controller\Support\NoteStep;
use OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices;
use OCA\OpenRegister\Notifications\Controller\Support\NoteUpdate;
use OCA\OpenRegister\Notifications\Controller\Support\ObjectNote;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\InvalidNoteParentException;
use OCA\OpenRegister\Files\Service\NoteJournalExporter;
use OCA\OpenRegister\Exception\EntriesClosedException;
use OCA\OpenRegister\Exception\NoteWriteRefusedException;
use OCA\OpenRegister\Exception\ExportTooLargeException;
use OCA\OpenRegister\Kernel\Contracts\TablePdfRendererInterface;
use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Notifications\Service\Timeline\NoteProjection;
use OCA\OpenRegister\Notifications\Service\Timeline\NoteRewrite;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineValidationException;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCA\OpenRegister\Notifications\Service\NoteVisibilityMove;

/**
 * NotesController handles note operations for objects in registers.
 *
 * Provides REST API endpoints for managing notes (comments)
 * associated with OpenRegister objects.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 */
class NotesController extends Controller {

	/**
	 * Note service for comment operations.
	 *
	 * @var NoteServiceInterface
	 */
	private readonly NoteServiceInterface $noteService;

	/**
	 * Object service for object validation.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Notes read per page when a journal is exported.
	 *
	 * @var int
	 */
	private const JOURNAL_PAGE = 100;

	/**
	 * The most notes one journal export holds.
	 *
	 * @var int
	 */
	private const JOURNAL_MAX_NOTES = 5000;

	/**
	 * The controller's injected services.
	 *
	 * @var NotesControllerServices
	 */
	private readonly NotesControllerServices $services;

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
		$this->services = $services;
		$this->noteService = $services->noteService;
		$this->objectService = $services->objectService;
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
		return $this->notesAt(path: new NotePath(register: $register, schema: $schema, id: $id));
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
		return $this->journalAt(path: new NotePath(register: $register, schema: $schema, id: $id));
	}//end journal()

	/**
	 * The journal sheet of the object at a path, or the refusal.
	 *
	 * @param NotePath $path The register, schema and object the request addressed.
	 *
	 * @return DataDownloadResponse|JSONResponse The Markdown or PDF file, or the refusal.
	 */
	private function journalAt(NotePath $path): DataDownloadResponse|JSONResponse {
		try {
			$object = $this->validateObject(path: $path);
			if ($object === null) {
				return $this->notFound(what: 'Object');
			}

			return $this->journalOf(object: $object);
		} catch (DoesNotExistException $e) {
			return $this->notFound(what: 'Object');
		} catch (Exception $e) {
			return ($this->failureWith(status: 500))($e);
		}
	}//end journalAt()

	/**
	 * The journal sheet of an object, in the format the request asks for.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return DataDownloadResponse|JSONResponse The Markdown or PDF file, or the PDF refusal.
	 */
	private function journalOf(ObjectEntity $object): DataDownloadResponse|JSONResponse {
		if ($this->request->getParam('format') === 'pdf') {
			return $this->pdfJournal(object: $object);
		}

		$markdown = (new NoteJournalExporter())->markdown(
			title: $this->journalTitle(object: $object),
			notes: $this->everyVisibleNote(object: $object)
		);

		return new DataDownloadResponse(
			data: $markdown,
			filename: 'journal-' . (string)$object->getUuid() . '.md',
			contentType: 'text/markdown; charset=utf-8'
		);
	}//end journalOf()

	/**
	 * The journal sheet as a PDF, through the PDF export format.
	 *
	 * Refused with 501 when no office server converts to PDF (or none is
	 * wired), and with the export's own refusal when there are too many notes.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return DataDownloadResponse|JSONResponse The PDF file, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-an-objects-notes-export-as-a-journal-sheet
	 */
	private function pdfJournal(ObjectEntity $object): DataDownloadResponse|JSONResponse {
		$export = $this->services->export;
		if ($export === null || $export->isPdfAvailable() === false) {
			$refusal = new OfficeServerRequiredException();
			return new JSONResponse(data: $refusal->toResponseData(), statusCode: OfficeServerRequiredException::HTTP_STATUS);
		}

		return $this->renderedJournal(export: $export, object: $object);
	}//end pdfJournal()

	/**
	 * The journal sheet rendered through an available PDF renderer, or the renderer's refusal.
	 *
	 * @param TablePdfRendererInterface $export The PDF renderer.
	 * @param ObjectEntity              $object The object.
	 *
	 * @return DataDownloadResponse|JSONResponse The PDF file, or the refusal.
	 */
	private function renderedJournal(TablePdfRendererInterface $export, ObjectEntity $object): DataDownloadResponse|JSONResponse {
		try {
			$pdf = $this->journalPdf(export: $export, object: $object);
		} catch (OfficeServerRequiredException $e) {
			return new JSONResponse(data: $e->toResponseData(), statusCode: OfficeServerRequiredException::HTTP_STATUS);
		} catch (ExportTooLargeException $e) {
			return self::tooLargeAnswer(e: $e);
		}

		return new DataDownloadResponse(
			data: $pdf,
			filename: 'journal-' . (string)$object->getUuid() . '.pdf',
			contentType: 'application/pdf'
		);
	}//end renderedJournal()

	/**
	 * Render an object's journal sheet to PDF bytes.
	 *
	 * @param TablePdfRendererInterface $export The PDF renderer.
	 * @param ObjectEntity              $object The object.
	 *
	 * @return string The PDF bytes.
	 *
	 * @throws OfficeServerRequiredException When no office server converts to PDF.
	 * @throws ExportTooLargeException       When the journal holds too many notes.
	 */
	private function journalPdf(TablePdfRendererInterface $export, ObjectEntity $object): string {
		$table = (new NoteJournalExporter())->table(
			title: $this->journalTitle(object: $object),
			notes: $this->everyVisibleNote(object: $object)
		);

		return $export->renderRowsToPdf(
			title: $table['title'],
			columns: $table['columns'],
			rows: $table['rows'],
			wholeCells: $table['wholeCells']
		);
	}//end journalPdf()

	/**
	 * The refusal for a journal too large to export.
	 *
	 * @param ExportTooLargeException $e The refusal the export raised.
	 *
	 * @return JSONResponse The export's own refusal.
	 */
	private static function tooLargeAnswer(ExportTooLargeException $e): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'export_too_large',
				'message' => $e->getMessage(),
				'rowCount' => $e->getRowCount(),
				'maxRows' => $e->getMaxRows(),
			],
			statusCode: ExportTooLargeException::HTTP_STATUS
		);
	}//end tooLargeAnswer()

	/**
	 * Every note on the object the caller may list, page by page up to a cap.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<int, array<string, mixed>> The notes.
	 */
	private function everyVisibleNote(ObjectEntity $object): array {
		$uuid = (string)$object->getUuid();
		$filter = $this->services->visibility->effectiveFilter(object: $object, requested: null);
		// The visibility filter runs after the page is read, so a short page
		// is not the last one: the stored count bounds the walk instead.
		$total = min($this->noteService->countNotesForObject(objectUuid: $uuid), self::JOURNAL_MAX_NOTES);
		$notes = [];
		for ($offset = 0; $offset < $total; $offset += self::JOURNAL_PAGE) {
			$page = $this->noteService->listNotes(
				query: new ObjectNotesQuery(
					objectUuid: $uuid,
					page: new ListQuery(limit: self::JOURNAL_PAGE, offset: $offset),
					visibility: $filter
				)
			);
			array_push($notes, ...$page);
		}

		return $notes;
	}//end everyVisibleNote()

	/**
	 * The heading of an object's journal: its name, else its uuid.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return string
	 */
	private function journalTitle(ObjectEntity $object): string {
		$name = trim((string)$object->getName());
		if ($name !== '') {
			return $name;
		}

		return (string)$object->getUuid();
	}//end journalTitle()

	/**
	 * The notes on the object at a route path.
	 *
	 * @param NotePath $path The register, schema and object id from the route.
	 *
	 * @return JSONResponse The answer, or the refusal for an object that does not resolve.
	 */
	private function notesAt(NotePath $path): JSONResponse {
		return $this->onObject(
			path: $path,
			step: new NoteStep(
				action: fn (ObjectEntity $object): JSONResponse => $this->listNotes(object: $object),
				failure: $this->failureWith(status: 500)
			)
		);
	}//end notesAt()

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
		return $this->createAt(path: new NotePath(register: $register, schema: $schema, id: $id));
	}//end create()

	/**
	 * Add a note to the object at a route path.
	 *
	 * @param NotePath $path The register, schema and object id from the route.
	 *
	 * @return JSONResponse The answer, or the refusal for an object that does not resolve.
	 */
	private function createAt(NotePath $path): JSONResponse {
		return $this->onObject(
			path: $path,
			step: new NoteStep(
				action: fn (ObjectEntity $object): JSONResponse => $this->createOn(target: new AddressedObject(object: $object, path: $path)),
				failure: $this->failureWith(status: 400)
			)
		);
	}//end createAt()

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
		return $this->updateAt(path: new NotePath(register: $register, schema: $schema, id: $id), noteId: $noteId);
	}//end update()

	/**
	 * Update one note on the object at a route path.
	 *
	 * @param NotePath $path   The register, schema and object id from the route.
	 * @param string   $noteId The note id from the route.
	 *
	 * @return JSONResponse The answer, or the refusal for an object that does not resolve.
	 */
	private function updateAt(NotePath $path, string $noteId): JSONResponse {
		return $this->onObject(
			path: $path,
			step: new NoteStep(
				action: fn (ObjectEntity $object): JSONResponse => $this->updateOn(object: $object, noteId: (int)$noteId),
				failure: fn (Exception $e): JSONResponse => $this->updateFailure(e: $e)
			)
		);
	}//end updateAt()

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
		return $this->versionsAt(path: new NotePath(register: $register, schema: $schema, id: $id), noteId: $noteId);
	}//end versions()

	/**
	 * The versions of one note on the object at a route path.
	 *
	 * @param NotePath $path   The register, schema and object id from the route.
	 * @param string   $noteId The note id from the route.
	 *
	 * @return JSONResponse The answer, or the refusal for an object that does not resolve.
	 */
	private function versionsAt(NotePath $path, string $noteId): JSONResponse {
		return $this->onObject(
			path: $path,
			step: new NoteStep(
				action: fn (ObjectEntity $object): JSONResponse => $this->versionsOf(object: $object, noteId: (int)$noteId),
				failure: $this->failureWith(status: 400)
			)
		);
	}//end versionsAt()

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
		return $this->destroyAt(path: new NotePath(register: $register, schema: $schema, id: $id), noteId: $noteId);
	}//end destroy()

	/**
	 * Delete one note on the object at a route path.
	 *
	 * @param NotePath $path   The register, schema and object id from the route.
	 * @param string   $noteId The note id from the route.
	 *
	 * @return JSONResponse The answer, or the refusal for an object that does not resolve.
	 */
	private function destroyAt(NotePath $path, string $noteId): JSONResponse {
		return $this->onObject(
			path: $path,
			step: new NoteStep(
				action: fn (ObjectEntity $object): JSONResponse => $this->destroyOn(object: $object, noteId: (int)$noteId),
				failure: fn (Exception $e): JSONResponse => $this->updateFailure(e: $e)
			)
		);
	}//end destroyAt()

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
		return $this->onObject(
			path: new NotePath(register: $register, schema: $schema, id: $id),
			step: new NoteStep(
				action: fn (ObjectEntity $object): JSONResponse => $this->lockOn(object: $object, noteId: (int)$noteId),
				failure: fn (Exception $e): JSONResponse => $this->updateFailure(e: $e)
			)
		);
	}//end lock()

	/**
	 * Lock one of the object's notes and record it on the object's audit trail.
	 *
	 * The author of the note, or someone who manages the object, may lock it.
	 * Locking a locked note answers it unchanged and writes no second entry.
	 *
	 * @param ObjectEntity $object The object.
	 * @param int          $noteId The note.
	 *
	 * @return JSONResponse The locked note.
	 */
	private function lockOn(ObjectEntity $object, int $noteId): JSONResponse {
		$this->noteService->requireNoteOf(objectUuid: (string)$object->getUuid(), noteId: $noteId);
		$wasLocked = ($this->noteService->getNote(noteId: $noteId)['locked'] ?? false) === true;

		$note = $this->noteService->lockNote(
			noteId: $noteId,
			mayManage: $this->services->visibility->mayManageObject(object: $object)
		);
		if ($wasLocked === false) {
			$this->noteService->auditLock(object: $object, note: $note);
		}

		return new JSONResponse(data: $note);
	}//end lockOn()

	/**
	 * Run an action on the object the path names, translating the shared outcomes.
	 *
	 * An object that cannot be resolved, or that does not exist, answers 404
	 * before the action runs; any other failure is handed to `$failure`. A
	 * `DoesNotExistException` raised by the action itself answers the same 404.
	 *
	 * @param NotePath $path The register, schema and object id.
	 * @param NoteStep $step What to do with the object, and how to answer any other failure.
	 *
	 * @return JSONResponse The answer.
	 */
	private function onObject(NotePath $path, NoteStep $step): JSONResponse {
		try {
			$object = $this->validateObject(path: $path);
			if ($object === null) {
				return $this->notFound(what: 'Object');
			}

			return ($step->action)($object);
		} catch (DoesNotExistException $e) {
			return $this->notFound(what: 'Object');
		} catch (Exception $e) {
			return ($step->failure)($e);
		}
	}//end onObject()

	/**
	 * A 404 naming what was not found.
	 *
	 * @param string $what "Object" or "Note".
	 *
	 * @return JSONResponse The 404.
	 */
	private function notFound(string $what): JSONResponse {
		return new JSONResponse(data: ['error' => $what . ' not found'], statusCode: 404);
	}//end notFound()

	/**
	 * Answers a failure with its message under the given status.
	 *
	 * @param int $status The status.
	 *
	 * @return \Closure(Exception): JSONResponse The answer.
	 */
	private function failureWith(int $status): \Closure {
		return static fn (Exception $e): JSONResponse => new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $status);
	}//end failureWith()

	/**
	 * 404 for a failure that says it is one, 400 for any other.
	 *
	 * @param Exception $e The failure.
	 *
	 * @return int The status.
	 */
	private function statusFor(Exception $e): int {
		if ($e->getCode() === 404) {
			return 404;
		}

		return 400;
	}//end statusFor()

	/**
	 * How an update failure is answered.
	 *
	 * A refused write carries its own status: a locked note answers 423 and a
	 * note the caller may not rewrite answers 403, each legible as what it is
	 * rather than as a bad request. Any other failure is a 404 when it says so,
	 * else a 400.
	 *
	 * @param Exception $e The failure.
	 *
	 * @return JSONResponse The answer.
	 */
	private function updateFailure(Exception $e): JSONResponse {
		if ($e instanceof NoteWriteRefusedException) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $e->getHttpStatus());
		}

		return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $this->statusFor(e: $e));
	}//end updateFailure()

	/**
	 * List the object's notes the caller may read.
	 *
	 * A caller without `update` on the object is served the public view even
	 * when it asks for none: the flag is what makes a single timeline safe to
	 * show a citizen, and a filter a caller can drop is no filter at all.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return JSONResponse The notes.
	 */
	private function listNotes(ObjectEntity $object): JSONResponse {
		$params = $this->request->getParams();
		$mayManage = $this->services->visibility->mayManage(object: $object);
		$filter = $this->services->visibility->effectiveFilter(object: $object, requested: $this->requestedVisibility(params: $params));

		$page  = new ListQuery(limit: (int)($params['limit'] ?? 50), offset: (int)($params['offset'] ?? 0));
		$notes = $this->noteService->listNotes(
			query: new ObjectNotesQuery(objectUuid: (string)$object->getUuid(), page: $page, visibility: $filter)
		);

		return new JSONResponse(data: ['results' => $notes, 'total' => count($notes), 'visibility' => $filter, 'canSetVisibility' => $mayManage]);
	}//end listNotes()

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
	 * Create a note on the object, refusing a visibility the caller may not set.
	 *
	 * @param AddressedObject $target The object, with the path it was addressed by.
	 *
	 * @return JSONResponse The created note, or the refusal.
	 */
	private function createOn(AddressedObject $target): JSONResponse {
		$data = $this->request->getParams();
		if (empty($data['message']) === true) {
			return new JSONResponse(data: ['error' => 'Note message is required'], statusCode: 400);
		}

		$refusal = $this->refuseRequestedVisibility(object: $target->object, data: $data);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->createAddressed(target: $target, data: $data);
	}//end createOn()

	/**
	 * Create a note whose message and visibility passed, once its audience and parent check out.
	 *
	 * @param AddressedObject      $target The object, with the path it was addressed by.
	 * @param array<string, mixed> $data   The request parameters.
	 *
	 * @return JSONResponse The created note, or the refusal.
	 */
	private function createAddressed(AddressedObject $target, array $data): JSONResponse {
		$addressing = $this->addressingOf(object: $target->object, data: $data);
		if ($addressing['refusal'] !== null) {
			return $addressing['refusal'];
		}

		$draft = new NoteDraft(
			objectUuid: (string)$target->object->getUuid(),
			message: $data['message'],
			visibility: $this->visibilityOf(data: $data),
			parentId: $addressing['parentId'],
			readable: $addressing['readable'],
			audienceGroups: $addressing['groups']
		);

		return $this->createDraft(target: $target, draft: $draft);
	}//end createAddressed()

	/**
	 * Who a new note is for and what it answers: its audience groups, its parent, what the writer may read.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param array<string, mixed> $data   The request parameters.
	 *
	 * @return array{groups: array<int, string>, parentId: int|null, readable: string|null, refusal: JSONResponse|null}
	 */
	private function addressingOf(ObjectEntity $object, array $data): array {
		$audience = $this->audienceOf(data: $data);
		if ($audience['refusal'] !== null) {
			return ['groups' => [], 'parentId' => null, 'readable' => null, 'refusal' => $audience['refusal']];
		}

		$reply = $this->replyOf(object: $object, data: $data);

		return ['groups' => $audience['groups'], 'parentId' => $reply['parentId'], 'readable' => $reply['readable'], 'refusal' => $reply['refusal']];
	}//end addressingOf()

	/**
	 * The note a new note replies to, checked against what the writer may read.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param array<string, mixed> $data   The request parameters.
	 *
	 * @return array{parentId: int|null, readable: string|null, refusal: JSONResponse|null}
	 */
	private function replyOf(ObjectEntity $object, array $data): array {
		$parentId = $this->parentIdOf(data: $data);
		if ($parentId === null) {
			return ['parentId' => null, 'readable' => null, 'refusal' => null];
		}

		$readable = $this->services->visibility->effectiveFilter(object: $object, requested: null);
		// A note for groups the writer is not in cannot be answered: to them it does not exist.
		try {
			$this->noteService->requireNoteOf(objectUuid: (string)$object->getUuid(), noteId: $parentId);
		} catch (Exception $e) {
			$refusal = new JSONResponse(data: ['error' => InvalidNoteParentException::MESSAGE], statusCode: 422);
			return ['parentId' => $parentId, 'readable' => $readable, 'refusal' => $refusal];
		}

		return ['parentId' => $parentId, 'readable' => $readable, 'refusal' => null];
	}//end replyOf()

	/**
	 * Create a checked note draft and answer it, translating the refusals the service raises.
	 *
	 * @param AddressedObject $target The object, with the path it was addressed by.
	 * @param NoteDraft       $draft  The note to create.
	 *
	 * @return JSONResponse The created note, or the refusal.
	 */
	private function createDraft(AddressedObject $target, NoteDraft $draft): JSONResponse {
		try {
			$note = $this->noteService->createNote(draft: $draft);
		} catch (InvalidNoteParentException $e) {
			return new JSONResponse(data: ['error' => InvalidNoteParentException::MESSAGE], statusCode: 422);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 400);
		} catch (EntriesClosedException $e) {
			return new JSONResponse(data: $e->toResponseBody(), statusCode: $e->getHttpStatus());
		}

		return $this->projected(target: $target, note: $note);
	}//end createDraft()

	/**
	 * The groups a new note is restricted to, checked, or the refusal.
	 *
	 * The same rules as an entry for named groups: a list of group ids, never
	 * on a public note, and only on an instance that can resolve groups.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return array{groups: array<int, string>, refusal: JSONResponse|null}
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function audienceOf(array $data): array {
		$requested = ($data['audienceGroups'] ?? null);
		if ($requested === null || $requested === [] || $requested === '') {
			return ['groups' => [], 'refusal' => null];
		}

		$audience = $this->services->audience;
		if ($audience === null || $audience->canRestrict() === false) {
			return self::audienceRefusal(error: 'This instance cannot restrict a note to groups');
		}

		return $this->restrictedAudience(audience: $audience, data: $data);
	}//end audienceOf()

	/**
	 * The groups a note restricted to named groups is for, checked against the payload's visibility.
	 *
	 * @param TimelineAudience     $audience The reader's groups.
	 * @param array<string, mixed> $data     The request parameters, naming at least one group.
	 *
	 * @return array{groups: array<int, string>, refusal: JSONResponse|null}
	 */
	private function restrictedAudience(TimelineAudience $audience, array $data): array {
		try {
			$groups = $audience->fromPayload(value: $data['audienceGroups']);
		} catch (TimelineValidationException $e) {
			return self::audienceRefusal(error: 'audienceGroups must be a list of group ids');
		}

		if ($groups === []) {
			return self::audienceRefusal(error: 'This instance cannot restrict a note to groups');
		}

		if ($this->services->visibility->normalise(value: $this->visibilityOf(data: $data)) === TimelineVisibilityService::PUBLIC_ENTRY) {
			return self::audienceRefusal(error: 'A note for named groups is internal and cannot be public');
		}

		return ['groups' => $groups, 'refusal' => null];
	}//end restrictedAudience()

	/**
	 * An audience that refuses the note.
	 *
	 * @param string $error The reason.
	 *
	 * @return array{groups: array<int, string>, refusal: JSONResponse}
	 */
	private static function audienceRefusal(string $error): array {
		return ['groups' => [], 'refusal' => new JSONResponse(data: ['error' => $error], statusCode: 400)];
	}//end audienceRefusal()

	/**
	 * The note a new note replies to, from the request; null for a top-level note.
	 *
	 * Anything that is not a positive whole number names no note, and is refused
	 * as an unknown parent rather than read as a top-level note.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return int|null The parent id; 0 for an unusable id, which no note has.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-note-can-reply-to-another-note-on-the-same-record
	 */
	private function parentIdOf(array $data): ?int {
		$raw = ($data['parentId'] ?? null);
		if ($raw === null || $raw === '') {
			return null;
		}

		if (is_int($raw) === true || (is_string($raw) === true && ctype_digit($raw) === true)) {
			return (int) $raw;
		}

		return 0;
	}//end parentIdOf()

	/**
	 * Refuse the payload's visibility when it carries one the caller may not set.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param array<string, mixed> $data   The payload.
	 *
	 * @return JSONResponse|null The refusal, or null when there is none to make.
	 */
	private function refuseRequestedVisibility(ObjectEntity $object, array $data): ?JSONResponse {
		if (array_key_exists('visibility', $data) === false) {
			return null;
		}

		return $this->refuseVisibility(object: $object, requested: $data['visibility']);
	}//end refuseRequestedVisibility()

	/**
	 * The payload's visibility as text, or null when it carries none.
	 *
	 * @param array<string, mixed> $data The payload.
	 *
	 * @return string|null The visibility, or null.
	 */
	private function visibilityOf(array $data): ?string {
		if (array_key_exists('visibility', $data) === false) {
			return null;
		}

		return (string)$data['visibility'];
	}//end visibilityOf()

	/**
	 * Answer a created note, after giving it a timeline record.
	 *
	 * The one line this endpoint gains. A note written here still behaves
	 * exactly as it did — same payload, same shape, no kind and no fields —
	 * but it now also has a record, so the entry search can find it. Half a
	 * timeline that cannot be searched is worse than none. The projection
	 * never throws.
	 *
	 * @param AddressedObject      $target The object, with the path it was addressed by.
	 * @param array<string, mixed> $note   The created note.
	 *
	 * @return JSONResponse The note, with its `entryId` when it got a record.
	 */
	private function projected(AddressedObject $target, array $note): JSONResponse {
		$entry = $this->services->timeline->projectNote(
			object: $target->object,
			note: new NoteProjection(note: $note, register: $target->path->register, schema: $target->path->schema)
		);
		if ($entry !== null) {
			$note['entryId'] = $entry->getUuid();
		}

		return new JSONResponse(data: $note, statusCode: 201);
	}//end projected()

	/**
	 * Update one of the object's notes.
	 *
	 * @param ObjectEntity $object The object.
	 * @param int          $noteId The note.
	 *
	 * @return JSONResponse The updated note, or the refusal.
	 */
	private function updateOn(ObjectEntity $object, int $noteId): JSONResponse {
		$this->noteService->requireNoteOf(objectUuid: (string)$object->getUuid(), noteId: $noteId);

		$target = new ObjectNote(object: $object, noteId: $noteId);
		$write = $this->resolveNoteWrite(target: $target, data: $this->request->getParams());
		if ($write['refusal'] !== null) {
			return $write['refusal'];
		}

		$update = new NoteUpdate(target: $target, message: $write['message'], visibility: $write['visibility'], previous: $write['previous']);

		return new JSONResponse(data: $this->applyUpdate(update: $update));
	}//end updateOn()

	/**
	 * Edit the note as the update says, then record what changed.
	 *
	 * @param NoteUpdate $update The checked edit.
	 *
	 * @return array<string, mixed> The updated note.
	 */
	private function applyUpdate(NoteUpdate $update): array {
		$mayManage = $this->services->visibility->mayManageObject(object: $update->target->object);
		$note      = $this->noteService->editNote(
			noteId: $update->target->noteId,
			edit: new NoteEdit(message: $update->message, visibility: $update->visibility, mayManage: $mayManage)
		);
		$this->recordUpdate(update: $update, note: $note);

		return $note;
	}//end applyUpdate()

	/**
	 * Record what an update changed: the audit trail, the timeline record, the visibility move.
	 *
	 * The trail records that the note changed and who changed it; the text it
	 * used to carry stays in the versions, which is what keeps the trail small
	 * and readable. The record and its references are kept in step with the
	 * text that was just rewritten: an index answering with yesterday's
	 * sentence is worse than no index, because it looks like a hit.
	 *
	 * @param NoteUpdate           $update The edit made.
	 * @param array<string, mixed> $note   The updated note.
	 *
	 * @return void
	 */
	private function recordUpdate(NoteUpdate $update, array $note): void {
		$object = $update->target->object;
		$noteId = $update->target->noteId;
		if ($update->message !== null) {
			$this->noteService->auditEdit(object: $object, note: $note);
		}

		$this->services->timeline->rewrite(
			object: $object,
			rewrite: new NoteRewrite(commentId: $noteId, message: $update->message, visibility: $update->visibility)
		);

		$this->auditVisibilityMove(update: $update, note: $note);
	}//end recordUpdate()

	/**
	 * Audit the visibility move an update made, when it made one.
	 *
	 * @param NoteUpdate           $update The edit made.
	 * @param array<string, mixed> $note   The updated note.
	 *
	 * @return void
	 */
	private function auditVisibilityMove(NoteUpdate $update, array $note): void {
		if ($update->previous === null) {
			return;
		}

		$to   = (string)($note['visibility'] ?? '');
		$move = new NoteVisibilityMove(noteId: $update->target->noteId, from: $update->previous, to: $to);
		$this->services->visibility->auditNoteMove(object: $update->target->object, move: $move);
	}//end auditVisibilityMove()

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
	 */
	private function versionsOf(ObjectEntity $object, int $noteId): JSONResponse {
		try {
			$this->noteService->requireNoteOf(objectUuid: (string)$object->getUuid(), noteId: $noteId);
			$note = $this->noteService->getNote(noteId: $noteId);
		} catch (Exception $e) {
			return $this->notFound(what: 'Note');
		}

		$filter = $this->services->visibility->effectiveFilter(object: $object, requested: null);
		if (count($this->services->visibility->filterRows(rows: [$note], filter: $filter)) === 0) {
			return $this->notFound(what: 'Note');
		}

		$versions = $this->noteService->noteVersions(noteId: $noteId);

		return new JSONResponse(data: ['results' => $versions, 'total' => count($versions)]);
	}//end versionsOf()

	/**
	 * Delete one of the object's notes and forget its timeline record.
	 *
	 * The record is read BEFORE the note goes, so its references can be
	 * forgotten by id: after the delete there is nothing left to look the
	 * entry up by.
	 *
	 * @param ObjectEntity $object The object.
	 * @param int          $noteId The note.
	 *
	 * @return JSONResponse The confirmation.
	 */
	private function destroyOn(ObjectEntity $object, int $noteId): JSONResponse {
		$this->noteService->requireNoteOf(objectUuid: (string)$object->getUuid(), noteId: $noteId);
		$entry = $this->services->timeline->entryForNote(commentId: $noteId);

		$this->noteService->deleteNote($noteId);
		$this->services->timeline->forgetNote(commentId: $noteId, entryUuid: $entry?->getUuid());

		return new JSONResponse(data: ['success' => true]);
	}//end destroyOn()

	/**
	 * Work out what an update writes, or why it may not be written.
	 *
	 * Pulled out of {@see update()} so that method stays under the complexity
	 * the standard allows. The shape it returns is the whole decision: a
	 * `refusal` response to hand straight back, or the message and visibility
	 * to write, plus the `previous` visibility the audit entry needs.
	 * `previous` is null whenever the caller did not ask to move the flag, so
	 * the caller audits nothing.
	 *
	 * @param ObjectNote          $target The note being updated and the object it hangs on
	 * @param array<string,mixed> $data   The request payload
	 *
	 * @return array{refusal: JSONResponse|null, message: string|null, visibility: string|null, previous: string|null}
	 *         The refusal to return, or the write to make.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	private function resolveNoteWrite(ObjectNote $target, array $data): array {
		$message = $this->messageOf(data: $data);
		$write = ['refusal' => null, 'message' => $message, 'visibility' => null, 'previous' => null];
		if (array_key_exists('visibility', $data) === true) {
			return array_merge($write, $this->visibilityMove(target: $target, requested: $data['visibility']));
		}

		if ($message === null) {
			$write['refusal'] = new JSONResponse(data: ['error' => 'Note message is required'], statusCode: 400);
		}

		return $write;
	}//end resolveNoteWrite()

	/**
	 * The payload's message, or null when it carries none (an empty one counts as none).
	 *
	 * @param array<string, mixed> $data The payload.
	 *
	 * @return string|null The message, or null.
	 */
	private function messageOf(array $data): ?string {
		if (empty($data['message']) === true) {
			return null;
		}

		return (string)$data['message'];
	}//end messageOf()

	/**
	 * The visibility move a write adds, or the refusal of it.
	 *
	 * @param ObjectNote $target    The note being updated and the object it hangs on.
	 * @param mixed      $requested The raw `visibility` value.
	 *
	 * @return array{refusal: JSONResponse}|array{visibility: string, previous: string}
	 *         The refusal, or the visibility to write and the previous one.
	 */
	private function visibilityMove(ObjectNote $target, mixed $requested): array {
		$refusal = $this->refuseVisibility(object: $target->object, requested: $requested);
		if ($refusal !== null) {
			return ['refusal' => $refusal];
		}

		return [
			'visibility' => (string)$requested,
			'previous'   => (string)($this->noteService->getNote(noteId: $target->noteId)['visibility'] ?? ''),
		];
	}//end visibilityMove()

	/**
	 * Refuse a visibility write the caller may not make, or one it spelled wrong.
	 *
	 * Returns null when the write may proceed, so a call site reads as one
	 * guard clause. The permission asked for is `update` on the object: moving
	 * a note across the counter is a write on the object's audience, not on
	 * the note's text, so the author's own right is not enough.
	 *
	 * @param ObjectEntity $object The object the note hangs on
	 * @param mixed $requested The raw `visibility` value from the payload
	 *
	 * @return JSONResponse|null A 400 or 403 response, or null when the write is allowed
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	private function refuseVisibility(ObjectEntity $object, mixed $requested): ?JSONResponse {
		$value = null;
		if (is_string($requested) === true) {
			$value = $requested;
		}

		if ($this->services->visibility->isKnownValue(value: $value) === false) {
			return new JSONResponse(data: ['error' => 'Visibility must be either internal or public'], statusCode: 400);
		}

		if ($this->services->visibility->mayManage(object: $object) === false) {
			$error = 'You do not have permission to set the visibility of this note';
			return new JSONResponse(data: ['error' => $error], statusCode: 403);
		}

		return null;
	}//end refuseVisibility()

	/**
	 * Validate that the object exists and return it.
	 *
	 * @param NotePath $path The register, schema and object id
	 *
	 * @return ObjectEntity|null The object or null
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-4
	 *
	 * @throws DoesNotExistException When no such object exists. Deliberately propagated rather
	 *                               than caught: every call site already wraps this helper and translates it to a 404.
	 *                               Swallowing it here would collapse "no such object" into the same null this method
	 *                               returns for other reasons, which the caller could no longer tell apart.
	 */
	private function validateObject(NotePath $path): ?ObjectEntity {
		// REGISTER FIRST. `setSchema()` scopes its slug lookup to whatever
		// register is currently set, and ObjectService is reused across many
		// operations in one process — so setting the schema first resolves it
		// against a register LEFT BEHIND by an unrelated call. Measured here:
		// `/objects/dossiq/case/{id}/notes` threw `Schema slug "case" is not
		// carried by register "buildiq"`, an app this request never mentioned.
		// Naming the register first makes the boundary the caller's own.
		$this->objectService->setRegister($path->register);
		$this->objectService->setSchema($path->schema);
		$this->objectService->setObject($path->id);

		return $this->objectService->getObject();
	}//end validateObject()
}//end class
