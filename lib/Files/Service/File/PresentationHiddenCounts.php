<?php

/**
 * OpenRegister sanitization counts of hidden presentation content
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
 * What a presentation hid and the sanitiser took out: hidden slides and speaker notes. Counts only, never content (ADR-005).
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */
final class PresentationHiddenCounts {
	/**
	 * Bundle the counts.
	 *
	 * @param int $slidesRemoved       Hidden slides removed.
	 * @param int $speakerNotesRemoved Speaker notes removed.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public function __construct(
		public readonly int $slidesRemoved = 0,
		public readonly int $speakerNotesRemoved = 0,
	) {
	}//end __construct()
}//end class
