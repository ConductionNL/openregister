<?php

/**
 * The bytes of a rendered report workbook, as CSV, XLSX or ODS.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-5
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\IWriter;
use PhpOffice\PhpSpreadsheet\Writer\Ods;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Saves a workbook {@see SpreadsheetReportWriter} built with the PhpSpreadsheet writer of
 * the chosen format and answers what it wrote.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-5
 */
final class SpreadsheetBytes {

	/**
	 * The workbook as ODS when asked for, as XLSX otherwise.
	 *
	 * @param Spreadsheet $spreadsheet Workbook.
	 * @param string      $format      ods, or anything else for xlsx.
	 *
	 * @return string Rendered bytes.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-5
	 */
	public function workbook(Spreadsheet $spreadsheet, string $format): string {
		$writer = new Xlsx($spreadsheet);
		if ($format === 'ods') {
			$writer = new Ods($spreadsheet);
		}

		return $this->captured(writer: $writer);
	}//end workbook()

	/**
	 * CSV is single-sheet, so every sheet is written in turn, each after a
	 * `# Sheet: <title>` line, to capture the full content.
	 *
	 * @param Spreadsheet $spreadsheet Workbook, its cells already made safe for CSV.
	 *
	 * @return string Rendered bytes.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-5
	 */
	public function csv(Spreadsheet $spreadsheet): string {
		$writer = new Csv($spreadsheet);
		$writer->setUseBOM(true);
		$bytes = '';
		$sheetCount = $spreadsheet->getSheetCount();
		for ($i = 0; $i < $sheetCount; $i++) {
			$writer->setSheetIndex($i);
			$bytes .= "\r\n# Sheet: " . $spreadsheet->getSheet($i)->getTitle() . "\r\n" . $this->captured(writer: $writer);
		}

		return $bytes;
	}//end csv()

	/**
	 * The bytes a writer saves to php://output.
	 *
	 * @param IWriter $writer The configured writer.
	 *
	 * @return string
	 */
	private function captured(IWriter $writer): string {
		ob_start();
		$writer->save('php://output');
		return (string)ob_get_clean();
	}//end captured()
}//end class
