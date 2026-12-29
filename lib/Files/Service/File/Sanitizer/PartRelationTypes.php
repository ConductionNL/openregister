<?php

/**
 * OpenRegister PartRelationTypes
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

/**
 * A package part and the relationship types of it that a sanitiser removes,
 * each named by the last path segment of its type URI (`notesSlide`, `comments`).
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */
final class PartRelationTypes {

	/**
	 * Build the selection.
	 *
	 * @param string             $part  The source part.
	 * @param array<int, string> $types Relationship types, by their last path segment.
	 */
	public function __construct(
		public readonly string $part,
		public readonly array $types,
	) {
	}//end __construct()

	/**
	 * Whether a relationship of this type URI is one of the selected types.
	 *
	 * @param string $type The relationship's full type URI.
	 *
	 * @return bool True when its last path segment is selected.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public function covers(string $type): bool {
		return in_array(basename($type), $this->types, true) === true;
	}//end covers()
}//end class
