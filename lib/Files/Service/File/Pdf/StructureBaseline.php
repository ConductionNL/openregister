<?php

/**
 * StructureBaseline
 *
 * What is known about a PDF's structure tree before its text is replaced:
 * the caller's raw preserveStructure option and the element count measured
 * on the input.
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
 * The option and the tag count before a replacement, for measuring it afterwards.
 *
 * @spec openspec/specs/tag-preserving-redaction/spec.md
 */
final readonly class StructureBaseline {
	/**
	 * Hold the option and the count.
	 *
	 * @param bool|null $rawOption      The raw caller-supplied tri-state preserveStructure option.
	 * @param int       $tagCountBefore `/StructElem` count of the input.
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function __construct(
		public ?bool $rawOption,
		public int $tagCountBefore,
	) {
	}//end __construct()
}//end class
