<?php

/**
 * OpenRegister XLSX sanitiser: hidden sheets, rows and columns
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
 * Takes out of a workbook what is hidden from a reader of the visible sheets.
 *
 * Hidden and very hidden sheets are removed, each with the parts only it used
 * and the defined names scoped to it or naming it; the local scopes of the
 * sheets after it shift down, and the workbook view points at the first sheet
 * again. In the remaining sheets the cells of hidden rows and hidden columns
 * are cleared; the row and column elements stay, so the layout is kept.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */
final class XlsxHiddenContent {

	/**
	 * SpreadsheetML main namespace.
	 */
	private const NS_S = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

	/**
	 * The workbook part.
	 */
	private const WORKBOOK = 'xl/workbook.xml';

	/**
	 * Remove every hidden and very hidden sheet, with the parts only it used.
	 *
	 * A defined name scoped to a removed sheet, or naming it in its formula,
	 * goes with it; the local scopes of the sheets after it shift down by one.
	 *
	 * @param OoxmlPackage $package The package.
	 *
	 * @return int The number of sheets removed.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public function removeHiddenSheets(OoxmlPackage $package): int {
		$workbook = $package->dom(name: self::WORKBOOK);
		if ($workbook === null) {
			return 0;
		}

		$hidden = $this->hiddenSheets(workbook: $workbook);
		if ($hidden === []) {
			return 0;
		}

		$removed = $this->removeSheets(package: $package, hidden: $hidden);
		$this->dropDefinedNames(workbook: $workbook, removed: $removed);
		$this->resetActiveTab(workbook: $workbook);
		$package->putDom(name: self::WORKBOOK, dom: $workbook);

		return count($removed);
	}//end removeHiddenSheets()

	/**
	 * Remove the given sheet elements, their relationships and the parts only they used.
	 *
	 * @param OoxmlPackage $package The package.
	 * @param array        $hidden  The sheet elements to remove, by their index in the workbook.
	 *
	 * @return array<int, string> The removed sheets' names, by index.
	 */
	private function removeSheets(OoxmlPackage $package, array $hidden): array {
		$targets = $this->relationshipTargets(package: $package, part: self::WORKBOOK);
		$removed = [];
		foreach ($hidden as $index => $sheet) {
			$removed[$index] = $sheet->getAttribute('name');
			$id              = $sheet->getAttributeNS(OoxmlPackage::NS_R, 'id');
			$sheet->parentNode?->removeChild($sheet);
			$package->removeRelationships(part: self::WORKBOOK, ids: [$id]);
			$this->removeTargetTree(package: $package, target: ($targets[$id] ?? null));
		}

		return $removed;
	}//end removeSheets()

	/**
	 * The workbook's hidden and very hidden sheet elements, by their index.
	 *
	 * @param DOMDocument $workbook The workbook.
	 *
	 * @return array<int, DOMElement>
	 */
	private function hiddenSheets(DOMDocument $workbook): array {
		$hidden = [];
		foreach (iterator_to_array($workbook->getElementsByTagNameNS(self::NS_S, 'sheet')) as $index => $sheet) {
			assert($sheet instanceof DOMElement);
			if (in_array($sheet->getAttribute('state'), ['hidden', 'veryHidden'], true) === true) {
				$hidden[$index] = $sheet;
			}
		}

		return $hidden;
	}//end hiddenSheets()

	/**
	 * Remove a related part and its own parts, when there is one.
	 *
	 * @param OoxmlPackage $package The package.
	 * @param string|null  $target  The related part, null when the relationship had none.
	 *
	 * @return void
	 */
	private function removeTargetTree(OoxmlPackage $package, string|null $target): void {
		if ($target !== null) {
			$package->removeTree(name: $target);
		}
	}//end removeTargetTree()

	/**
	 * Drop the defined names of removed sheets and renumber the local scopes of the rest.
	 *
	 * @param DOMDocument           $workbook The workbook.
	 * @param array<int, string>    $removed  The removed sheets' names, by their former index.
	 *
	 * @return void
	 */
	private function dropDefinedNames(DOMDocument $workbook, array $removed): void {
		foreach (iterator_to_array($workbook->getElementsByTagNameNS(self::NS_S, 'definedName')) as $name) {
			assert($name instanceof DOMElement);
			if ($this->belongsToRemoved(name: $name, removed: $removed) === true) {
				$name->parentNode?->removeChild($name);
				continue;
			}

			$this->shiftLocalScope(name: $name, removed: $removed);
		}
	}//end dropDefinedNames()

	/**
	 * Whether a defined name is scoped to a removed sheet or names one in its formula.
	 *
	 * @param DOMElement         $name    The defined name.
	 * @param array<int, string> $removed The removed sheets' names, by their former index.
	 *
	 * @return bool
	 */
	private function belongsToRemoved(DOMElement $name, array $removed): bool {
		$scope = $name->getAttribute('localSheetId');
		if ($scope !== '' && isset($removed[(int) $scope]) === true) {
			return true;
		}

		return $this->namesASheet(formula: $name->textContent, sheets: $removed);
	}//end belongsToRemoved()

	/**
	 * Lower a defined name's local scope by the number of removed sheets before it.
	 *
	 * @param DOMElement         $name    The defined name.
	 * @param array<int, string> $removed The removed sheets' names, by their former index.
	 *
	 * @return void
	 */
	private function shiftLocalScope(DOMElement $name, array $removed): void {
		$scope = $name->getAttribute('localSheetId');
		if ($scope === '') {
			return;
		}

		$before = count(array_filter(array_keys($removed), static fn (int $index): bool => $index < (int) $scope));
		$name->setAttribute('localSheetId', (string) ((int) $scope - $before));
	}//end shiftLocalScope()

	/**
	 * Whether a formula refers to one of the given sheets.
	 *
	 * @param string             $formula The defined name's formula.
	 * @param array<int, string> $sheets  Sheet names.
	 *
	 * @return bool
	 */
	private function namesASheet(string $formula, array $sheets): bool {
		foreach ($sheets as $sheet) {
			$quoted = "'" . str_replace("'", "''", $sheet) . "'!";
			if (str_contains($formula, $quoted) === true || str_contains($formula, $sheet . '!') === true) {
				return true;
			}
		}

		return false;
	}//end namesASheet()

	/**
	 * Point the workbook view at the first sheet, since the active one may be gone.
	 *
	 * @param DOMDocument $workbook The workbook.
	 *
	 * @return void
	 */
	private function resetActiveTab(DOMDocument $workbook): void {
		foreach (iterator_to_array($workbook->getElementsByTagNameNS(self::NS_S, 'workbookView')) as $view) {
			assert($view instanceof DOMElement);
			$view->removeAttribute('activeTab');
			$view->removeAttribute('firstSheet');
		}
	}//end resetActiveTab()

	/**
	 * The workbook's relationship targets, by id.
	 *
	 * @param OoxmlPackage $package The package.
	 * @param string       $part    The source part.
	 *
	 * @return array<string, string>
	 */
	private function relationshipTargets(OoxmlPackage $package, string $part): array {
		$targets = [];
		foreach ($package->relationships(part: $part) as $relationship) {
			if ($relationship['target'] !== null) {
				$targets[$relationship['id']] = $relationship['target'];
			}
		}

		return $targets;
	}//end relationshipTargets()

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
	public function clearHiddenCells(OoxmlPackage $package, string $sheet): array {
		$dom = $package->dom(name: $sheet);
		if ($dom === null) {
			return [0, 0];
		}

		$ranges  = $this->hiddenColumnRanges(dom: $dom);
		$columns = array_sum(array_map(static fn (array $range): int => max(0, ($range[1] - $range[0] + 1)), $ranges));
		$rows    = $this->clearHiddenRows(dom: $dom, ranges: $ranges);

		$package->putDom(name: $sheet, dom: $dom);

		return [$rows, $columns];
	}//end clearHiddenCells()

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
