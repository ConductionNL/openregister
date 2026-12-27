<?php

/**
 * PdfStructureMeasure
 *
 * Measures a PDF's structure tree around a redaction and attests the result block.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File\Pdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Pdf;

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Kernel\Contracts\StructurePreservation;
use OCA\OpenRegister\Support\Pdf\PdfPageTreeGuard;
use Throwable;

/**
 * The structure-tree measurement of a PDF redaction (REQ-ORTPR-001 to 005).
 *
 * Counts `/StructElem` objects before and after text replacement on the same
 * loaded document, and turns the counts into the contracted
 * `structurePreservation` block. Never a silent flatten: any loss surfaces in
 * the block whatever the caller's `preserveStructure` option.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File\Pdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/tag-preserving-redaction/spec.md
 */
class PdfStructureMeasure {

	/**
	 * Constructor.
	 *
	 * @param PdfStructureInspector $inspector Structure-tree inspector.
	 */
	public function __construct(
		private readonly PdfStructureInspector $inspector,
	) {
	}//end __construct()

	/**
	 * The structure elements of a loaded document, measured before it is changed.
	 *
	 * @param PDFDoc $doc The loaded document.
	 *
	 * @return int The element count.
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function tagCount(PDFDoc $doc): int {
		return $this->inspector->countStructElements(doc: $doc);
	}//end tagCount()

	/**
	 * Re-measure a document after its text was replaced and attest the result block.
	 *
	 * `replace_text_in_document` mutates content streams only; the structure-tree
	 * objects (`/StructTreeRoot`, `/MarkInfo`, `/StructElem`) are not content
	 * streams, so this reflects what `to_pdf_file_s(rebuild: true)` serialises.
	 *
	 * @param PDFDoc    $doc             The document after replacement.
	 * @param bool|null $rawOption       The caller's tri-state `preserveStructure` option.
	 * @param int       $tagCountBefore  The element count before replacement.
	 * @param int       $streamsModified The number of content streams the replacement changed.
	 *
	 * @return StructurePreservation The result block (REQ-ORTPR-002/003).
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function attestAfter(PDFDoc $doc, ?bool $rawOption, int $tagCountBefore, int $streamsModified): StructurePreservation {
		$measurement = new StructureMeasurement(
			rawOption: $rawOption,
			tagCountBefore: $tagCountBefore,
			tagCountAfter: $this->inspector->countStructElements(doc: $doc),
			structureIntactAfter: $this->inspector->isTagged(doc: $doc)
		);

		return $measurement->attest(streamsModified: $streamsModified);
	}//end attestAfter()

	/**
	 * Build the `structurePreservation` block for the empty-substitutions
	 * no-op path (REQ-ORTPR-005): output bytes are identical to the input,
	 * so `tagCountAfter` trivially equals `tagCountBefore` and nothing was
	 * modified.
	 *
	 * @param string $pdfBytes The (unchanged) input bytes.
	 * @param bool|null $preserveStructure Caller-supplied tri-state option.
	 *
	 * @return StructurePreservation The result block for this no-op run.
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function unchanged(string $pdfBytes, ?bool $preserveStructure): StructurePreservation {
		$tagCountBefore = $this->structElementCount(pdfBytes: $pdfBytes);
		$measurement    = new StructureMeasurement(
			rawOption: $preserveStructure,
			tagCountBefore: $tagCountBefore,
			tagCountAfter: $tagCountBefore,
			structureIntactAfter: true
		);

		return $measurement->attest(streamsModified: 0);
	}//end unchanged()
	/**
	 * The structure elements of an unmodified PDF; 0 when it cannot be loaded or inspected.
	 *
	 * @param string $pdfBytes The PDF.
	 *
	 * @return int The element count.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) sapp only offers document loading as a static factory.
	 */
	private function structElementCount(string $pdfBytes): int {
		try {
			$doc = PdfPageTreeGuard::load(bytes: $pdfBytes);
			if ($doc !== false) {
				return $this->inspector->countStructElements(doc: $doc);
			}
		} catch (Throwable $e) {
			// Measurement-only failure on a no-op call: fall back to 0
			// rather than letting an inspection error mask the (successful)
			// no-op — the caller still gets $pdfBytes back unchanged.
			return 0;
		}

		return 0;
	}//end structElementCount()
}//end class
