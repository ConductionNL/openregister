<?php

/**
 * Removes the hidden and very hidden sheets of a workbook for XlsxSanitizer.
 *
 * A removed sheet takes the parts only it used with it; the defined names that
 * point into it or are scoped to it are dropped, the local scopes after it
 * shift down, and the active tab moves back to the first sheet.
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
 * Removes the hidden and very hidden sheets of a workbook.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */
class XlsxHiddenSheets {

	/**
	 * The SpreadsheetML namespace.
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
	public function remove(OoxmlPackage $package): int {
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
	}//end remove()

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
}//end class
