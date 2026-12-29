<?php

/**
 * OpenRegister note journal download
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\ExportTooLargeException;
use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCA\OpenRegister\Files\Service\NoteJournalExporter;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\TablePdfRendererInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The journal sheet of an object's notes as a download: Markdown, or PDF
 * through the PDF export format, holding only the notes the caller may see.
 *
 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-an-objects-notes-export-as-a-journal-sheet
 */
final class NoteJournalDownload {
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
	 * Constructor.
	 *
	 * @param NotesControllerServices $services The notes services; the note reads, the visibility filter and the PDF renderer are used here.
	 */
	public function __construct(
		private readonly NotesControllerServices $services,
	) {
	}//end __construct()

	/**
	 * The journal sheet of an object, in the format the request asks for.
	 *
	 * @param ObjectEntity $object The object.
	 * @param mixed        $format The requested format; `pdf`, otherwise Markdown.
	 *
	 * @return DataDownloadResponse|JSONResponse The Markdown or PDF file, or the PDF refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-an-objects-notes-export-as-a-journal-sheet
	 */
	public function of(ObjectEntity $object, mixed $format): DataDownloadResponse|JSONResponse {
		if ($format === 'pdf') {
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
	}//end of()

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
		$total = min($this->services->noteService->countNotesForObject(objectUuid: $uuid), self::JOURNAL_MAX_NOTES);
		return $this->pagedNotes(
			first: new ObjectNotesQuery(objectUuid: $uuid, page: new ListQuery(limit: self::JOURNAL_PAGE, offset: 0), visibility: $filter),
			total: $total
		);
	}//end everyVisibleNote()

	/**
	 * Read the notes page by page, from the first page until the total is reached.
	 *
	 * @param ObjectNotesQuery $first The first page: the object, the page size and the visibility filter.
	 * @param int              $total How many notes to walk over.
	 *
	 * @return array<int, array<string, mixed>> The notes.
	 */
	private function pagedNotes(ObjectNotesQuery $first, int $total): array {
		$notes = [];
		for ($offset = 0; $offset < $total; $offset += $first->page->limit) {
			$page = $this->services->noteService->listNotes(
				query: new ObjectNotesQuery(
					objectUuid: $first->objectUuid,
					page: new ListQuery(limit: $first->page->limit, offset: $offset),
					visibility: $first->visibility
				)
			);
			array_push($notes, ...$page);
		}

		return $notes;
	}//end pagedNotes()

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
}//end class
