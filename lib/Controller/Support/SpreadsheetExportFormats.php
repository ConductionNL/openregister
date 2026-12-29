<?php

/**
 * Writes an object export as a spreadsheet: Excel (xlsx) or OpenDocument (ods).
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

use OCA\OpenRegister\Kernel\Contracts\SpreadsheetExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest;
use OCP\AppFramework\Http\DataDownloadResponse;
use PhpOffice\PhpSpreadsheet\Writer\IWriter;
use PhpOffice\PhpSpreadsheet\Writer\Ods;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * The spreadsheet formats of an object export.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class SpreadsheetExportFormats {

	/**
	 * Constructor.
	 *
	 * @param SpreadsheetExporterInterface $exporter Builds the workbook.
	 * @param ObjectExportBookkeeping      $books    Records the served export.
	 */
	public function __construct(
		private readonly SpreadsheetExporterInterface $exporter,
		private readonly ObjectExportBookkeeping $books,
	) {
	}//end __construct()

	/**
	 * The export as an xlsx download, recorded.
	 *
	 * @param ObjectExport        $export  What to export.
	 * @param ObjectExportRequest $request The caller's export request.
	 *
	 * @return DataDownloadResponse The file.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function excel(ObjectExport $export, ObjectExportRequest $request): DataDownloadResponse {
		$spreadsheet = $this->exporter->exportToExcel(request: $request);
		$content     = self::written(writer: new Xlsx($spreadsheet));
		$served = new ServedExport(format: 'excel', rowCount: (new ExportRowCount())->spreadsheet(spreadsheet: $spreadsheet));
		$this->books->completed(export: $export, served: $served);
		return $export->download(format: 'excel', content: $content);
	}//end excel()

	/**
	 * The export as an ods download, recorded.
	 *
	 * @param ObjectExport        $export  What to export.
	 * @param ObjectExportRequest $request The caller's export request.
	 *
	 * @return DataDownloadResponse The file.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function ods(ObjectExport $export, ObjectExportRequest $request): DataDownloadResponse {
		$spreadsheet = $this->exporter->exportToExcel(request: $request);
		$content     = self::written(writer: new Ods($spreadsheet));
		$served = new ServedExport(format: 'ods', rowCount: (new ExportRowCount())->spreadsheet(spreadsheet: $spreadsheet));
		$this->books->completed(export: $export, served: $served);
		return $export->download(format: 'ods', content: $content);
	}//end ods()

	/**
	 * What the writer writes, captured from the output buffer.
	 *
	 * @param IWriter $writer The workbook writer.
	 *
	 * @return string The file content.
	 */
	private static function written(IWriter $writer): string {
		ob_start();
		$writer->save('php://output');
		return (string)ob_get_clean();
	}//end written()
}//end class
