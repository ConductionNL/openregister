<?php

/**
 * Empties the shared strings no remaining cell points to, for XlsxSanitizer.
 *
 * Removing a cell does not remove its text: a string cell points into
 * `xl/sharedStrings.xml`. Every item no remaining cell points to is emptied in
 * place, so the indexes of the others stay valid.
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
 * Empties the shared strings no remaining cell points to,.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */
class XlsxSharedStrings {

	/**
	 * The SpreadsheetML namespace.
	 */
	private const NS_S = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

	/**
	 * Empty every shared string no remaining cell points to, keeping the indexes.
	 *
	 * @param OoxmlPackage       $package The package.
	 * @param array<int, string> $sheets  The remaining worksheet parts.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public function emptyUnreferenced(OoxmlPackage $package, array $sheets): void {
		$name    = 'xl/sharedStrings.xml';
		$strings = $package->dom(name: $name);
		if ($strings === null) {
			return;
		}

		$used = $this->usedStringIndexes(package: $package, sheets: $sheets);
		foreach (iterator_to_array($strings->getElementsByTagNameNS(self::NS_S, 'si')) as $index => $item) {
			assert($item instanceof DOMElement);
			if (isset($used[$index]) === false) {
				$this->emptyStringItem(strings: $strings, item: $item);
			}
		}

		$package->putDom(name: $name, dom: $strings);
	}//end emptyUnreferenced()

	/**
	 * The shared-string indexes the cells of the given sheets point to.
	 *
	 * @param OoxmlPackage       $package The package.
	 * @param array<int, string> $sheets  The worksheet parts.
	 *
	 * @return array<int, true>
	 */
	private function usedStringIndexes(OoxmlPackage $package, array $sheets): array {
		$used = [];
		foreach ($sheets as $sheet) {
			foreach (iterator_to_array($package->dom(name: $sheet)?->getElementsByTagNameNS(self::NS_S, 'c') ?? []) as $cell) {
				assert($cell instanceof DOMElement);
				$used += $this->sharedStringIndex(cell: $cell);
			}
		}

		return $used;
	}//end usedStringIndexes()

	/**
	 * The shared-string index a string cell points to, as a one-entry set; empty for any other cell.
	 *
	 * @param DOMElement $cell The cell.
	 *
	 * @return array<int, true>
	 */
	private function sharedStringIndex(DOMElement $cell): array {
		$value = $cell->getElementsByTagNameNS(self::NS_S, 'v')->item(0);
		if ($cell->getAttribute('t') !== 's' || $value === null) {
			return [];
		}

		return [(int) trim($value->textContent) => true];
	}//end sharedStringIndex()

	/**
	 * Replace a shared string's content with one empty text element.
	 *
	 * @param DOMDocument $strings The shared strings part.
	 * @param DOMElement  $item    The string item.
	 *
	 * @return void
	 */
	private function emptyStringItem(DOMDocument $strings, DOMElement $item): void {
		while ($item->firstChild !== null) {
			$item->removeChild($item->firstChild);
		}

		$item->appendChild($strings->createElementNS(self::NS_S, 't'));
	}//end emptyStringItem()
}//end class
