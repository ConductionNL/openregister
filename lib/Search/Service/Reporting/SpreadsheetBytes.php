<?php

/**
 * The bytes of a report workbook in CSV, XLSX or ODS.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Service\Export\SpreadsheetCell;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\IWriter;
use PhpOffice\PhpSpreadsheet\Writer\Ods;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Saves the workbook SpreadsheetReportWriter built in the format the report asked for.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */
final class SpreadsheetBytes {

	/**
	 * Write the workbook to the chosen format; anything but csv and ods is xlsx.
	 *
	 * @param Spreadsheet $spreadsheet Workbook.
	 * @param string $format csv|xlsx|ods.
	 *
	 * @return string Rendered bytes.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md
	 */
	public function writeFormat(Spreadsheet $spreadsheet, string $format): string {
		if ($format === 'csv') {
			return $this->writeCsv(spreadsheet: $spreadsheet);
		}

		$writer = new Xlsx($spreadsheet);
		if ($format === 'ods') {
			$writer = new Ods($spreadsheet);
		}

		return $this->captured(writer: $writer);
	}//end writeFormat()

	/**
	 * CSV is single-sheet, so every sheet is written in turn, each after a
	 * `# Sheet: <title>` line, to capture the full content.
	 *
	 * @param Spreadsheet $spreadsheet Workbook.
	 *
	 * @return string Rendered bytes.
	 */
	private function writeCsv(Spreadsheet $spreadsheet): string {
		$writer = new Csv(SpreadsheetCell::forCsv(spreadsheet: $spreadsheet));
		$writer->setUseBOM(true);
		$bytes = '';
		$sheetCount = $spreadsheet->getSheetCount();
		for ($i = 0; $i < $sheetCount; $i++) {
			$writer->setSheetIndex($i);
			$bytes .= "\r\n# Sheet: " . $spreadsheet->getSheet($i)->getTitle() . "\r\n" . $this->captured(writer: $writer);
		}

		return $bytes;
	}//end writeCsv()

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
