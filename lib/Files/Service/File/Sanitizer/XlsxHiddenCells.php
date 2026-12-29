<?php

/**
 * Clears the cells of hidden rows and hidden columns of a sheet for XlsxSanitizer.
 *
 * The rows and columns stay, so the layout of the sheet does not change; only
 * the cells in them are taken out.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File\Sanitizer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Sanitizer;

use DOMDocument;
use DOMElement;

/**
 * Clears the cells of hidden rows and hidden columns of a sheet.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */
class XlsxHiddenCells {

	/**
	 * The SpreadsheetML namespace.
	 */
	private const NS_S = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

	/**
	 * Clear the cells of a sheet's hidden rows and hidden columns.
	 *
	 * @param OoxmlPackage $package The package.
	 * @param string       $sheet   The worksheet part.
	 *
	 * @return array{0: int, 1: int} The hidden rows and the hidden columns cleared.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public function clear(OoxmlPackage $package, string $sheet): array {
		$dom = $package->dom(name: $sheet);
		if ($dom === null) {
			return [0, 0];
		}

		$ranges  = $this->hiddenColumnRanges(dom: $dom);
		$columns = array_sum(array_map(static fn (array $range): int => max(0, ($range[1] - $range[0] + 1)), $ranges));
		$rows    = $this->clearHiddenRows(dom: $dom, ranges: $ranges);

		$package->putDom(name: $sheet, dom: $dom);

		return [$rows, $columns];
	}//end clear()

	/**
	 * The column ranges of a sheet's hidden `col` elements.
	 *
	 * @param DOMDocument $dom The worksheet.
	 *
	 * @return array<int, array{0: int, 1: int}> Inclusive column ranges.
	 */
	private function hiddenColumnRanges(DOMDocument $dom): array {
		$ranges = [];
		foreach (iterator_to_array($dom->getElementsByTagNameNS(self::NS_S, 'col')) as $col) {
			assert($col instanceof DOMElement);
			if ($this->isOn(value: $col->getAttribute('hidden')) === true) {
				$ranges[] = [(int) $col->getAttribute('min'), (int) $col->getAttribute('max')];
			}
		}

		return $ranges;
	}//end hiddenColumnRanges()

	/**
	 * Remove every cell of a hidden row or in a hidden column range.
	 *
	 * @param DOMDocument                       $dom    The worksheet.
	 * @param array<int, array{0: int, 1: int}> $ranges The hidden column ranges.
	 *
	 * @return int The number of hidden rows.
	 */
	private function clearHiddenRows(DOMDocument $dom, array $ranges): int {
		$rows = 0;
		foreach (iterator_to_array($dom->getElementsByTagNameNS(self::NS_S, 'row')) as $row) {
			assert($row instanceof DOMElement);
			$hiddenRow = $this->isOn(value: $row->getAttribute('hidden'));
			$rows     += (int) $hiddenRow;
			foreach (iterator_to_array($row->getElementsByTagNameNS(self::NS_S, 'c')) as $cell) {
				assert($cell instanceof DOMElement);
				if ($hiddenRow === true || $this->inRanges(column: $this->columnOf(reference: $cell->getAttribute('r')), ranges: $ranges) === true) {
					$row->removeChild($cell);
				}
			}
		}

		return $rows;
	}//end clearHiddenRows()

	/**
	 * Whether a boolean attribute is set.
	 *
	 * @param string $value The attribute value.
	 *
	 * @return bool
	 */
	private function isOn(string $value): bool {
		return in_array(strtolower($value), ['1', 'true'], true);
	}//end isOn()

	/**
	 * The 1-based column number of a cell reference (`C7` is 3), 0 without one.
	 *
	 * @param string $reference The cell reference.
	 *
	 * @return int
	 */
	private function columnOf(string $reference): int {
		$letters = strtoupper((string) preg_replace('/[^A-Za-z]/', '', $reference));
		$column  = 0;
		foreach (str_split($letters) as $letter) {
			if ($letter !== '') {
				$column = ($column * 26 + (ord($letter) - 64));
			}
		}

		return $column;
	}//end columnOf()

	/**
	 * Whether a column falls in one of the ranges.
	 *
	 * @param int                               $column The column number.
	 * @param array<int, array{0: int, 1: int}> $ranges Inclusive column ranges.
	 *
	 * @return bool
	 */
	private function inRanges(int $column, array $ranges): bool {
		foreach ($ranges as [$min, $max]) {
			if ($column >= $min && $column <= $max) {
				return true;
			}
		}

		return false;
	}//end inRanges()
}//end class
