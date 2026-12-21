<?php

/**
 * Writes an object export for a signed-in caller in the requested format, and records it.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Exception\ExportTooLargeException;
use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The formats of a signed-in export: csv, tsv, json, xml, pdf and the spreadsheets.
 *
 * @spec openspec/specs/data-import-export/spec.md
 * @spec openspec/specs/export-pdf-format/spec.md
 */
final class ObjectExportFormats {

	/**
	 * The spreadsheet formats.
	 *
	 * @var SpreadsheetExportFormats
	 */
	private SpreadsheetExportFormats $spreadsheets;

	/**
	 * Constructor.
	 *
	 * @param ObjectExporterInterface $exporter Writes the rows in each format.
	 * @param ObjectExportBookkeeping $books    Records the served export.
	 */
	public function __construct(
		private readonly ObjectExporterInterface $exporter,
		private readonly ObjectExportBookkeeping $books,
	) {
		$this->spreadsheets = new SpreadsheetExportFormats(exporter: $exporter, books: $books);
	}//end __construct()

	/**
	 * These formats for one caller: their export runs name that caller.
	 *
	 * @param ExportCall $call The caller.
	 *
	 * @return self The writer for that caller.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function forCaller(ExportCall $call): self {
		return new self(exporter: $this->exporter, books: $this->books->forActor(actor: $call->actor()));
	}//end forCaller()

	/**
	 * The export written in the call's format; excel when none matches.
	 *
	 * Call it on the writer forCaller() gave, so the run names the caller.
	 *
	 * @param ObjectExport $export What to export.
	 * @param ExportCall   $call   The caller and the requested format.
	 *
	 * @return DataDownloadResponse|JSONResponse The file, or a 400/office refusal for pdf.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function write(ObjectExport $export, ExportCall $call): DataDownloadResponse|JSONResponse {
		$request = self::request(export: $export, call: $call);
		return match ($call->format()) {
			'csv' => $this->csv(export: $export, request: $request),
			'tsv' => $this->tsv(export: $export, request: $request),
			'json' => $this->json(export: $export, request: $request),
			'xml' => $this->xml(export: $export, request: $request),
			'pdf' => $this->pdf(export: $export, request: $request),
			'ods' => $this->spreadsheets->ods(export: $export, request: $request),
			default => $this->spreadsheets->excel(export: $export, request: $request),
		};
	}//end write()

	/**
	 * The export request read as the caller, with RBAC.
	 *
	 * @param ObjectExport $export What to export.
	 * @param ExportCall   $call   The caller.
	 *
	 * @return ObjectExportRequest The request.
	 */
	private static function request(ObjectExport $export, ExportCall $call): ObjectExportRequest {
		return new ObjectExportRequest(
			register: $export->register,
			schema: $export->schema,
			filters: $export->filters,
			currentUser: $call->user,
		);
	}//end request()

	/**
	 * The export as CSV.
	 *
	 * @param ObjectExport        $export  What to export.
	 * @param ObjectExportRequest $request The caller's export request.
	 *
	 * @return DataDownloadResponse The file.
	 */
	private function csv(ObjectExport $export, ObjectExportRequest $request): DataDownloadResponse {
		$content = $this->exporter->exportToCsv(request: $request);
		$served = new ServedExport(format: 'csv', rowCount: (new ExportRowCount())->csv(csv: $content));
		$this->books->completed(export: $export, served: $served);
		return $export->download(format: 'csv', content: $content);
	}//end csv()

	/**
	 * The export as TSV.
	 *
	 * @param ObjectExport        $export  What to export.
	 * @param ObjectExportRequest $request The caller's export request.
	 *
	 * @return DataDownloadResponse The file.
	 */
	private function tsv(ObjectExport $export, ObjectExportRequest $request): DataDownloadResponse {
		$content = $this->exporter->exportToTsv(request: $request);
		$served = new ServedExport(format: 'tsv', rowCount: (new ExportRowCount())->csv(csv: $content));
		$this->books->completed(export: $export, served: $served);
		return $export->download(format: 'tsv', content: $content);
	}//end tsv()

	/**
	 * The export as JSON.
	 *
	 * @param ObjectExport        $export  What to export.
	 * @param ObjectExportRequest $request The caller's export request.
	 *
	 * @return DataDownloadResponse The file.
	 */
	private function json(ObjectExport $export, ObjectExportRequest $request): DataDownloadResponse {
		$content = $this->exporter->exportToJson(request: $request);
		$served = new ServedExport(format: 'json', rowCount: (new ExportRowCount())->json(json: $content));
		$this->books->completed(export: $export, served: $served);
		return $export->download(format: 'json', content: $content);
	}//end json()

	/**
	 * The export as XML.
	 *
	 * @param ObjectExport        $export  What to export.
	 * @param ObjectExportRequest $request The caller's export request.
	 *
	 * @return DataDownloadResponse The file.
	 */
	private function xml(ObjectExport $export, ObjectExportRequest $request): DataDownloadResponse {
		$content = $this->exporter->exportToXml(request: $request);
		$served = new ServedExport(format: 'xml', rowCount: (new ExportRowCount())->xml(xml: $content));
		$this->books->completed(export: $export, served: $served);
		return $export->download(format: 'xml', content: $content);
	}//end xml()

	/**
	 * The export as PDF; a too-large export or a missing office server answers JSON.
	 *
	 * @param ObjectExport        $export  What to export.
	 * @param ObjectExportRequest $request The caller's export request.
	 *
	 * @return DataDownloadResponse|JSONResponse The file, or the refusal.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md
	 */
	private function pdf(ObjectExport $export, ObjectExportRequest $request): DataDownloadResponse|JSONResponse {
		try {
			$content = $this->exporter->exportToPdf(request: $request);
		} catch (ExportTooLargeException $e) {
			return self::tooLarge(exception: $e);
		} catch (OfficeServerRequiredException $e) {
			return new JSONResponse(data: $e->toResponseData(), statusCode: OfficeServerRequiredException::HTTP_STATUS);
		}

		$rowCount = $this->exporter->countExportRows(request: $request);
		$served = new ServedExport(format: 'pdf', rowCount: $rowCount);
		$this->books->completed(export: $export, served: $served);
		return $export->download(format: 'pdf', content: $content);
	}//end pdf()

	/**
	 * The 400 answer to a PDF export over the row cap.
	 *
	 * @param ExportTooLargeException $exception The refusal.
	 *
	 * @return JSONResponse The answer.
	 */
	private static function tooLarge(ExportTooLargeException $exception): JSONResponse {
		return new JSONResponse(
			data: [
				'error'    => 'export_too_large',
				'message'  => $exception->getMessage(),
				'rowCount' => $exception->getRowCount(),
				'maxRows'  => $exception->getMaxRows(),
			],
			statusCode: ExportTooLargeException::HTTP_STATUS
		);
	}//end tooLarge()
}//end class
