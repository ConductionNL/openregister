<?php

/**
 * OpenRegister sanitization: hidden content and unmaskable fields a run removed.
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
 * @spec openspec/specs/office-document-sanitization/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

/**
 * What a run removed beyond the document counts: the hidden content of a
 * spreadsheet or presentation, and the metadata fields it could not mask
 * (name and reason, never the value). Both stay null for a run that has none.
 *
 * @spec openspec/specs/office-document-sanitization/spec.md
 */
final class SanitizationRemovedContent {
	/**
	 * Constructor.
	 *
	 * @param SanitizationHiddenCounts|null                   $hidden           Hidden sheets, rows, columns, slides and notes
	 *                                                                          removed (spreadsheets and presentations only).
	 * @param list<array{field: string, reason: string}>|null $unmaskableFields Fields removed because they could not be masked (masked runs only).
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	public function __construct(
		public readonly ?SanitizationHiddenCounts $hidden = null,
		public readonly ?array $unmaskableFields = null,
	) {
	}//end __construct()
}//end class
