<?php

/**
 * OpenRegister sanitization hidden-content counts
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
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

namespace OCA\OpenRegister\Files\Service\File;

/**
 * What a spreadsheet or presentation hid and the sanitiser took out: hidden
 * sheets, the cells of hidden rows and columns, hidden slides and speaker
 * notes. Counts only, never content (ADR-005).
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */
final class SanitizationHiddenCounts {
	/**
	 * Hidden and very hidden sheets removed.
	 *
	 * @var integer
	 */
	public readonly int $hiddenSheetsRemoved;

	/**
	 * Hidden rows whose cells were cleared.
	 *
	 * @var integer
	 */
	public readonly int $hiddenRowsCleared;

	/**
	 * Hidden columns whose cells were cleared.
	 *
	 * @var integer
	 */
	public readonly int $hiddenColumnsCleared;

	/**
	 * Hidden slides removed.
	 *
	 * @var integer
	 */
	public readonly int $hiddenSlidesRemoved;

	/**
	 * Speaker notes removed.
	 *
	 * @var integer
	 */
	public readonly int $speakerNotesRemoved;

	/**
	 * Bundle the counts of a spreadsheet and of a presentation; a sanitiser fills the one it handles.
	 *
	 * @param SpreadsheetHiddenCounts  $spreadsheet  Hidden sheets removed, and hidden rows and columns cleared.
	 * @param PresentationHiddenCounts $presentation Hidden slides and speaker notes removed.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public function __construct(
		SpreadsheetHiddenCounts $spreadsheet = new SpreadsheetHiddenCounts(),
		PresentationHiddenCounts $presentation = new PresentationHiddenCounts(),
	) {
		$this->hiddenSheetsRemoved  = $spreadsheet->sheetsRemoved;
		$this->hiddenRowsCleared    = $spreadsheet->rowsCleared;
		$this->hiddenColumnsCleared = $spreadsheet->columnsCleared;
		$this->hiddenSlidesRemoved  = $presentation->slidesRemoved;
		$this->speakerNotesRemoved  = $presentation->speakerNotesRemoved;
	}//end __construct()

	/**
	 * The counts as the report's extra keys, in a fixed order.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public function toArray(): array {
		return [
			'hiddenSheetsRemoved' => $this->hiddenSheetsRemoved,
			'hiddenRowsCleared' => $this->hiddenRowsCleared,
			'hiddenColumnsCleared' => $this->hiddenColumnsCleared,
			'hiddenSlidesRemoved' => $this->hiddenSlidesRemoved,
			'speakerNotesRemoved' => $this->speakerNotesRemoved,
		];
	}//end toArray()
}//end class
