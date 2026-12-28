<?php

/**
 * PdfStructureMeter
 *
 * Measures a PDF's structure tree around a text replacement and builds the
 * `structurePreservation` result block (REQ-ORTPR-001/002/003/005). Split
 * from PdfTextReplacer so the replacer stays under phpmd's coupling limit;
 * the behaviour is unchanged.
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
use Throwable;

/**
 * Counts `/StructElem` objects before and after a redaction and attests the result.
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
class PdfStructureMeter {

	/**
	 * Structure-tree inspector used to detect taggedness and count `/StructElem` objects.
	 *
	 * @var PdfStructureInspector
	 */
	private readonly PdfStructureInspector $structureInspector;

	/**
	 * Constructor.
	 *
	 * @param PdfStructureInspector|null $structureInspector Structure-tree inspector; a default instance
	 *                                                       is created when omitted (test seam only).
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function __construct(?PdfStructureInspector $structureInspector = null) {
		$this->structureInspector = $structureInspector ?? new PdfStructureInspector();
	}//end __construct()

	/**
	 * The number of `/StructElem` objects in a loaded document.
	 *
	 * @param PDFDoc $doc The loaded document.
	 *
	 * @return int The element count.
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function tagCount(PDFDoc $doc): int {
		return $this->structureInspector->countStructElements(doc: $doc);
	}//end tagCount()

	/**
	 * The caller's structure option and the `/StructElem` count of a document before its text is replaced.
	 *
	 * @param PDFDoc    $doc               The loaded document, not yet changed.
	 * @param bool|null $preserveStructure The caller-supplied tri-state preserveStructure option.
	 *
	 * @return StructureBaseline The option and the element count before replacement.
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function baseline(PDFDoc $doc, ?bool $preserveStructure): StructureBaseline {
		return new StructureBaseline(rawOption: $preserveStructure, tagCountBefore: $this->tagCount(doc: $doc));
	}//end baseline()

	/**
	 * Attest the structure of a document after its text was replaced.
	 *
	 * Re-measures on the SAME in-memory document: `replace_text_in_document`
	 * mutates content streams only, and the structure-tree objects are not
	 * content streams, so this reflects what a rebuild serialises. Any loss
	 * surfaces in the block whatever the caller's option (REQ-ORTPR-002).
	 *
	 * The caller attests the measurement with the content streams its
	 * replacement modified.
	 *
	 * @param PDFDoc            $doc    The document after replacement.
	 * @param StructureBaseline $before The option and element count measured before replacement.
	 *
	 * @return StructureMeasurement The counts before and after.
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function measureReplaced(PDFDoc $doc, StructureBaseline $before): StructureMeasurement {
		return new StructureMeasurement(
			rawOption: $before->rawOption,
			tagCountBefore: $before->tagCountBefore,
			tagCountAfter: $this->structureInspector->countStructElements(doc: $doc),
			structureIntactAfter: $this->structureInspector->isTagged(doc: $doc)
		);
	}//end measureReplaced()

	/**
	 * Build the `structurePreservation` block for the empty-substitutions no-op path.
	 *
	 * Output bytes are identical to the input (REQ-ORTPR-005), so
	 * `tagCountAfter` trivially equals `tagCountBefore` and nothing was modified.
	 *
	 * @param string    $pdfBytes          The (unchanged) input bytes.
	 * @param bool|null $preserveStructure Caller-supplied tri-state option.
	 *
	 * @return StructurePreservation The result block for this no-op run.
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function attestUnchanged(string $pdfBytes, ?bool $preserveStructure): StructurePreservation {
		$tagCountBefore = $this->structElementCount(pdfBytes: $pdfBytes);
		$measurement    = new StructureMeasurement(
			rawOption: $preserveStructure,
			tagCountBefore: $tagCountBefore,
			tagCountAfter: $tagCountBefore,
			structureIntactAfter: true
		);

		return $measurement->attest(streamsModified: 0);
	}//end attestUnchanged()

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
				return $this->structureInspector->countStructElements(doc: $doc);
			}
		} catch (Throwable $e) {
			// Measurement-only failure on a no-op call: fall back to 0
			// rather than letting an inspection error mask the (successful)
			// no-op — the caller still gets its bytes back unchanged.
			return 0;
		}

		return 0;
	}//end structElementCount()
}//end class
