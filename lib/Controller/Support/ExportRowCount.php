<?php

/**
 * Counts the rows an export served, per format, for the audit trail and the run record.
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

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use XMLReader;

/**
 * The row count of a written export.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ExportRowCount {

	/**
	 * The data rows of a CSV or TSV export: its non-empty lines less the header.
	 *
	 * @param string $csv The written file.
	 *
	 * @return int The row count.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function csv(string $csv): int {
		$lines = array_filter(explode("\n", $csv), static fn ($line) => trim($line) !== '');
		return max(0, (count($lines) - 1));
	}//end csv()

	/**
	 * The objects of a JSON export: its `results` list, else its top-level list.
	 *
	 * @param string $json The written file.
	 *
	 * @return int The row count.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function json(string $json): int {
		$decoded = json_decode($json, true);
		if (is_array($decoded) === false) {
			return 0;
		}

		if (isset($decoded['results']) === true && is_array($decoded['results']) === true) {
			return count($decoded['results']);
		}

		return count($decoded);
	}//end json()

	/**
	 * The `object` elements directly under the root of an XML export; 0 for unreadable XML.
	 *
	 * @param string $xml The written file.
	 *
	 * @return int The row count.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function xml(string $xml): int {
		$previous = libxml_use_internal_errors(true);
		$reader   = new XMLReader();
		$count    = 0;
		if ($reader->XML($xml) === true) {
			$count = $this->rootObjects(reader: $reader);
			$reader->close();
		}

		libxml_clear_errors();
		libxml_use_internal_errors($previous);
		return $count;
	}//end xml()

	/**
	 * The data rows of every sheet: each sheet's highest row less its header.
	 *
	 * @param Spreadsheet $spreadsheet The written workbook.
	 *
	 * @return int The row count.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function spreadsheet(Spreadsheet $spreadsheet): int {
		$rows = 0;
		foreach ($spreadsheet->getAllSheets() as $sheet) {
			$rows += max(0, ($sheet->getHighestRow() - 1));
		}

		return $rows;
	}//end spreadsheet()

	/**
	 * Counts the depth-1 `object` elements the reader passes.
	 *
	 * @param XMLReader $reader The opened reader.
	 *
	 * @return int The count.
	 */
	private function rootObjects(XMLReader $reader): int {
		$count = 0;
		while ($reader->read() === true) {
			if ($reader->nodeType === XMLReader::ELEMENT && $reader->depth === 1 && $reader->name === 'object') {
				$count++;
			}
		}

		return $count;
	}//end rootObjects()
}//end class
