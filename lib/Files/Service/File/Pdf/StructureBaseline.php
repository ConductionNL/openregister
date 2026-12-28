<?php

/**
 * StructureBaseline
 *
 * What is known about a PDF's structure tree before its text is replaced:
 * the caller's tri-state preserveStructure option and the element count.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File\Pdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/tag-preserving-redaction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Pdf;

/**
 * The structure of a document before a redaction run.
 *
 * @spec openspec/specs/tag-preserving-redaction/spec.md
 */
final readonly class StructureBaseline {
	/**
	 * Constructor.
	 *
	 * @param bool|null $rawOption      The caller-supplied tri-state preserveStructure option.
	 * @param int       $tagCountBefore `/StructElem` count measured before replacement.
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function __construct(
		public ?bool $rawOption,
		public int $tagCountBefore,
	) {
	}//end __construct()
}//end class
