<?php

/**
 * OpenRegister sanitization counts of hidden spreadsheet content
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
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
 * What a spreadsheet hid and the sanitiser took out: hidden sheets, and the cells of hidden rows and columns. Counts only, never content (ADR-005).
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */
final class SpreadsheetHiddenCounts {
	/**
	 * Bundle the counts.
	 *
	 * @param int $sheetsRemoved  Hidden and very hidden sheets removed.
	 * @param int $rowsCleared    Hidden rows whose cells were cleared.
	 * @param int $columnsCleared Hidden columns whose cells were cleared.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public function __construct(
		public readonly int $sheetsRemoved = 0,
		public readonly int $rowsCleared = 0,
		public readonly int $columnsCleared = 0,
	) {
	}//end __construct()
}//end class
