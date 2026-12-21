<?php

/**
 * OpenRegister XLSX sanitiser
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
use OCA\OpenRegister\Files\Service\File\SanitizationHiddenCounts;
use OCA\OpenRegister\Files\Service\File\SanitizationReport;
use OCA\OpenRegister\Files\Service\File\SanitizationRevisionCounts;
use OCA\OpenRegister\Files\Service\File\SanitizationStructureCounts;

/**
 * Takes out of a workbook what a reader of the visible sheets does not see.
 *
 * Hidden and very hidden sheets are removed with the parts only they used.
 * The cells of hidden rows and hidden columns are cleared, keeping the
 * layout. Comments, threaded comments and their authors, the shared-workbook
 * revision log, custom XML and the calculation chain are removed, and the
 * package metadata is scrubbed.
 *
 * Removing a cell does not remove its text: a string cell points into
 * `xl/sharedStrings.xml`. So every shared string no remaining cell points to
 * is emptied at the end, in place, so the indexes of the others stay valid.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */
final class XlsxSanitizer implements MetadataMaskingSanitizerInterface {

	/**
	 * The XLSX MIME type.
	 */
	private const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

	/**
	 * SpreadsheetML main namespace.
	 */
	private const NS_S = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

	/**
	 * The workbook part.
	 */
	private const WORKBOOK = 'xl/workbook.xml';

	/**
	 * Relationship types (by their last path segment) whose parts hold comments.
	 */
	private const COMMENT_TYPES = ['comments', 'threadedComment', 'person'];

	/**
	 * The shared package steps, built with this sanitiser's sentinel.
	 *
	 * @var OoxmlCommonParts
	 */
	private readonly OoxmlCommonParts $common;

	/**
	 * Reads the package off disk.
	 *
	 * @var OoxmlPackageReader
	 */
	private readonly OoxmlPackageReader $reader;

	/**
	 * Removes the hidden sheets and clears the hidden rows and columns.
	 *
	 * @var XlsxHiddenContent
	 */
	private readonly XlsxHiddenContent $hidden;

	/**
	 * Constructor.
	 *
	 * @param string $sentinel The sentinel applied to scrubbed metadata.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public function __construct(
		private readonly string $sentinel = 'DocuDesk Anonymisation',
	) {
		$this->common       = new OoxmlCommonParts(surgery: new OfficePartSurgery(sentinel: $sentinel));
		$this->reader       = new OoxmlPackageReader();
		$this->hidden = new XlsxHiddenContent();
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @param string $mimeType The file MIME type.
	 *
	 * @return bool True for the XLSX MIME type.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	#[\Override]
	public function supports(string $mimeType): bool {
		return $mimeType === self::MIME;
	}//end supports()

	/**
	 * {@inheritDoc}
	 *
	 * @param string $sourcePath Path to the source .xlsx.
	 * @param string $destPath   Path to write the sanitised .xlsx.
	 *
	 * @return SanitizationReport Per-category counts.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	#[\Override]
	public function sanitize(string $sourcePath, string $destPath): SanitizationReport {
		return $this->sanitizeMasked(sourcePath: $sourcePath, destPath: $destPath, mask: MetadataMask::none());
	}//end sanitize()

	/**
	 * {@inheritDoc}
	 *
	 * @param string       $sourcePath Path to the source .xlsx.
	 * @param string       $destPath   Path to write the sanitised .xlsx.
	 * @param MetadataMask $mask       The run's substitution map.
	 *
	 * @return SanitizationReport Per-category counts.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 */
	#[\Override]
	public function sanitizeMasked(string $sourcePath, string $destPath, MetadataMask $mask): SanitizationReport {
		$package = $this->reader->read(path: $sourcePath);
		$counts  = ['sheets' => $this->hidden->removeHiddenSheets(package: $package)];
		$sheets  = $this->sheetParts(package: $package);
		$counts += $this->cleanSheets(package: $package, sheets: $sheets);

		// The threaded comments' author list names people; the revision log
		// keeps every edit with its author; the calculation chain lists the
		// cells of removed sheets.
		$counts['revisions'] = count($package->names(pattern: '#^xl/revisions/revisionLog\d*\.xml$#'));
		$this->removeWorkbookParts(package: $package, types: ['person', 'revisionHeaders', 'usernames', 'calcChain']);
		$counts['customXml'] = $this->common->removeCustomXml(package: $package);
		$counts['metadata']  = $this->common->scrubMetadata(package: $package, mask: $mask);
		$this->emptyUnreferencedStrings(package: $package, sheets: $sheets);

		$package->write(path: $destPath);

		return $this->report(counts: $counts, mask: $mask);
	}//end sanitizeMasked()

	/**
	 * Remove each sheet's comments and clear its hidden rows and columns.
	 *
	 * @param OoxmlPackage       $package The package.
	 * @param array<int, string> $sheets  The worksheet parts.
	 *
	 * @return array{comments: int, rows: int, columns: int} What was removed and cleared.
	 */
	private function cleanSheets(OoxmlPackage $package, array $sheets): array {
		$counts = ['comments' => 0, 'rows' => 0, 'columns' => 0];
		foreach ($sheets as $sheet) {
			$counts['comments'] += $this->removeSheetComments(package: $package, sheet: $sheet);
			[$rows, $columns]    = $this->hidden->clearHiddenCells(package: $package, sheet: $sheet);
			$counts['rows']     += $rows;
			$counts['columns']  += $columns;
		}

		return $counts;
	}//end cleanSheets()

	/**
	 * The report of one run from its counts.
	 *
	 * @param array<string, int> $counts Sheets, rows, columns, comments, revisions, customXml and metadata counts.
	 * @param MetadataMask       $mask   The run's substitution map, for the fields it could not mask.
	 *
	 * @return SanitizationReport Per-category counts.
	 */
	private function report(array $counts, MetadataMask $mask): SanitizationReport {
		return new SanitizationReport(
			revisions: new SanitizationRevisionCounts(commentsRemoved: $counts['comments'], trackedChangesDropped: $counts['revisions']),
			structure: new SanitizationStructureCounts(metadataFieldsScrubbed: $counts['metadata'], customXmlPartsDropped: $counts['customXml']),
			sentinelApplied: $this->sentinel,
			hidden: new SanitizationHiddenCounts(
				hiddenSheetsRemoved: $counts['sheets'],
				hiddenRowsCleared: $counts['rows'],
				hiddenColumnsCleared: $counts['columns']
			),
			unmaskableFields: $mask->reported()
		);
	}//end report()

	/**
	 * The worksheet parts the workbook still lists.
	 *
	 * @param OoxmlPackage $package The package.
	 *
	 * @return array<int, string>
	 */
	private function sheetParts(OoxmlPackage $package): array {
		$parts = [];
		foreach ($package->relationships(part: self::WORKBOOK) as $relationship) {
			$target = $relationship['target'];
			if (str_ends_with($relationship['type'], '/worksheet') === true && $target !== null && $package->has(name: $target) === true) {
				$parts[] = $relationship['target'];
			}
		}

		return $parts;
	}//end sheetParts()

	/**
	 * Remove a sheet's comments, threaded comments and the drawing that shows them.
	 *
	 * @param OoxmlPackage $package The package.
	 * @param string       $sheet   The worksheet part.
	 *
	 * @return int The number of comments removed.
	 */
	private function removeSheetComments(OoxmlPackage $package, string $sheet): int {
		$relationships = $this->commentRelationships(package: $package, sheet: $sheet);
		if ($relationships === []) {
			return 0;
		}

		$count = $this->commentCount(package: $package, relationships: $relationships);
		$this->removeLegacyDrawings(package: $package, sheet: $sheet);
		$package->removeRelationships(part: $sheet, ids: array_column($relationships, 'id'));
		$this->removeUnreferencedParts(
			package: $package,
			parts: array_filter(array_column($relationships, 'target'), static fn (?string $target): bool => $target !== null)
		);

		return $count;
	}//end removeSheetComments()

	/**
	 * The comments the given comment relationships hold, summed.
	 *
	 * @param OoxmlPackage                                                   $package       The package.
	 * @param list<array{id: string, type: string, target: string|null}> $relationships The sheet's comment relationships.
	 *
	 * @return int The number of comments.
	 */
	private function commentCount(OoxmlPackage $package, array $relationships): int {
		$count = 0;
		foreach ($relationships as $relationship) {
			$count += $this->commentsIn(package: $package, type: basename($relationship['type']), target: $relationship['target']);
		}

		return $count;
	}//end commentCount()

	/**
	 * A sheet's relationships to comments, threaded comments, their authors and the comment drawing.
	 *
	 * @param OoxmlPackage $package The package.
	 * @param string       $sheet   The worksheet part.
	 *
	 * @return list<array{id: string, type: string, target: string|null}>
	 */
	private function commentRelationships(OoxmlPackage $package, string $sheet): array {
		$types = [...self::COMMENT_TYPES, 'vmlDrawing'];

		return array_values(
			array_filter(
				$package->relationships(part: $sheet),
				static fn (array $relationship): bool => in_array(basename($relationship['type']), $types, true)
			)
		);
	}//end commentRelationships()

	/**
	 * Remove each of the given parts that nothing references any more.
	 *
	 * @param OoxmlPackage       $package The package.
	 * @param array<int, string> $parts   The candidate parts.
	 *
	 * @return void
	 */
	private function removeUnreferencedParts(OoxmlPackage $package, array $parts): void {
		foreach ($parts as $part) {
			if ($package->isReferenced(name: $part) === false) {
				$package->removeTree(name: $part);
			}
		}
	}//end removeUnreferencedParts()

	/**
	 * Remove the `legacyDrawing` elements that point a sheet at its comment drawing.
	 *
	 * @param OoxmlPackage $package The package.
	 * @param string       $sheet   The worksheet part.
	 *
	 * @return void
	 */
	private function removeLegacyDrawings(OoxmlPackage $package, string $sheet): void {
		$dom = $package->dom(name: $sheet);
		if ($dom === null) {
			return;
		}

		foreach (iterator_to_array($dom->getElementsByTagNameNS(self::NS_S, 'legacyDrawing')) as $legacy) {
			$legacy->parentNode?->removeChild($legacy);
		}

		$package->putDom(name: $sheet, dom: $dom);
	}//end removeLegacyDrawings()

	/**
	 * How many comments a related comments part holds; 0 for any other part.
	 *
	 * @param OoxmlPackage $package The package.
	 * @param string       $type    The relationship type's last segment.
	 * @param string|null  $target  The related part.
	 *
	 * @return int
	 */
	private function commentsIn(OoxmlPackage $package, string $type, ?string $target): int {
		if ($type !== 'comments' || $target === null) {
			return 0;
		}

		return ($package->dom(name: $target)?->getElementsByTagNameNS(self::NS_S, 'comment')->length ?? 0);
	}//end commentsIn()

	/**
	 * Remove the workbook's parts of the given relationship types.
	 *
	 * @param OoxmlPackage       $package The package.
	 * @param array<int, string> $types   Relationship types, by their last path segment.
	 *
	 * @return int The number of relationships removed.
	 */
	private function removeWorkbookParts(OoxmlPackage $package, array $types): int {
		$matching = $this->workbookRelationshipsOf(package: $package, types: $types);
		$ids      = array_column($matching, 'id');
		$package->removeRelationships(part: self::WORKBOOK, ids: $ids);
		foreach (array_column($matching, 'target') as $part) {
			if ($part !== null) {
				$package->removeTree(name: $part);
			}
		}

		return count($ids);
	}//end removeWorkbookParts()

	/**
	 * The workbook's relationships of the given types, in their order.
	 *
	 * @param OoxmlPackage       $package The package.
	 * @param array<int, string> $types   Relationship types, by their last path segment.
	 *
	 * @return list<array{id: string, type: string, target: string|null}>
	 */
	private function workbookRelationshipsOf(OoxmlPackage $package, array $types): array {
		return array_values(
			array_filter(
				$package->relationships(part: self::WORKBOOK),
				static fn (array $relationship): bool => in_array(basename($relationship['type']), $types, true)
			)
		);
	}//end workbookRelationshipsOf()

	/**
	 * Empty every shared string no remaining cell points to, keeping the indexes.
	 *
	 * @param OoxmlPackage       $package The package.
	 * @param array<int, string> $sheets  The remaining worksheet parts.
	 *
	 * @return void
	 */
	private function emptyUnreferencedStrings(OoxmlPackage $package, array $sheets): void {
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
	}//end emptyUnreferencedStrings()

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
