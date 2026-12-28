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
	 * Constructor.
	 *
	 * @param string $sentinel The sentinel applied to scrubbed metadata.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public function __construct(
		private readonly string $sentinel = 'DocuDesk Anonymisation',
	) {
		$this->common = new OoxmlCommonParts(surgery: new OfficePartSurgery(sentinel: $sentinel));
		$this->reader = new OoxmlPackageReader();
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
		$counts  = ['sheets' => $this->removeHiddenSheets(package: $package)];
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
			[$rows, $columns]    = $this->clearHiddenCells(package: $package, sheet: $sheet);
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
	 * Remove every hidden and very hidden sheet, with the parts only it used.
	 *
	 * A defined name scoped to a removed sheet, or naming it in its formula,
	 * goes with it; the local scopes of the sheets after it shift down by one.
	 *
	 * @param OoxmlPackage $package The package.
	 *
	 * @return int The number of sheets removed.
	 */
	private function removeHiddenSheets(OoxmlPackage $package): int {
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
			$count += $this->commentsIn(package: $package, relationship: $relationship);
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
	 * @param OoxmlPackage                                     $package      The package.
	 * @param array{id: string, type: string, target: string|null} $relationship The relationship: its type's last segment must be `comments`.
	 *
	 * @return int
	 */
	private function commentsIn(OoxmlPackage $package, array $relationship): int {
		$target = $relationship['target'];
		if (basename($relationship['type']) !== 'comments' || $target === null) {
			return 0;
		}

		return ($package->dom(name: $target)?->getElementsByTagNameNS(self::NS_S, 'comment')->length ?? 0);
	}//end commentsIn()

	/**
	 * Clear the cells of a sheet's hidden rows and hidden columns.
	 *
	 * @param OoxmlPackage $package The package.
	 * @param string       $sheet   The worksheet part.
	 *
	 * @return array{0: int, 1: int} The hidden rows and the hidden columns cleared.
	 */
	private function clearHiddenCells(OoxmlPackage $package, string $sheet): array {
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
