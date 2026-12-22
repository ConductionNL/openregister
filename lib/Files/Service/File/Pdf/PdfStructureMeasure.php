<?php

/**
 * PdfStructureMeasure
 *
 * Measures a PDF's structure tree around a redaction run, for the
 * `structurePreservation` result block (tag-preserving-redaction spec).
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
 * Counts `/StructElem` objects before and after a redaction and builds the measurement.
 *
 * Split out of {@see PdfTextReplacer}, which hands it the loaded document.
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
	 * Structure-tree inspector used to detect taggedness and count
	 * `/StructElem` objects before/after redaction (REQ-ORTPR-001/002).
	 *
	 * @var PdfStructureInspector
	 */
	private readonly PdfStructureInspector $inspector;

	/**
	 * Constructor.
	 *
	 * @param PdfStructureInspector|null $inspector Structure-tree inspector; a default instance
	 *                                              is created when omitted (test seam only).
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function __construct(?PdfStructureInspector $inspector=null) {
		$this->inspector = $inspector ?? new PdfStructureInspector();
	}//end __construct()

	/**
	 * Take the structure count of a loaded document before it is mutated.
	 *
	 * Measures on this same loaded $doc, so no second parse (REQ-ORTPR-001).
	 *
	 * @param PDFDoc    $doc       The loaded document, not yet mutated.
	 * @param bool|null $rawOption Caller-supplied tri-state structure option.
	 *
	 * @return array{option: bool|null, count: int} The option and the count before.
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function before(PDFDoc $doc, ?bool $rawOption): array {
		return ['option' => $rawOption, 'count' => $this->inspector->countStructElements(doc: $doc)];
	}//end before()

	/**
	 * Measure the same document again after the mutation and build the measurement.
	 *
	 * `replace_text_in_document` mutates content streams only; the
	 * structure-tree objects are not content streams, so this reflects what
	 * `to_pdf_file_s(rebuild: true)` will serialise. Never a silent flatten:
	 * any loss surfaces via the structure report regardless of the option
	 * (REQ-ORTPR-002).
	 *
	 * @param PDFDoc                              $doc    The mutated document.
	 * @param array{option: bool|null, count: int} $before The result of {@see before()}.
	 *
	 * @return StructureMeasurement The measurement to attest.
	 *
	 * @spec openspec/specs/tag-preserving-redaction/spec.md
	 */
	public function after(PDFDoc $doc, array $before): StructureMeasurement {
		return new StructureMeasurement(
			rawOption: $before['option'],
			tagCountBefore: $before['count'],
			tagCountAfter: $this->inspector->countStructElements(doc: $doc),
			structureIntactAfter: $this->inspector->isTagged(doc: $doc)
		);
	}//end after()

	/**
	 * Build the `structurePreservation` block for the empty-substitutions
	 * no-op path (REQ-ORTPR-005): output bytes are identical to the input,
	 * so `tagCountAfter` trivially equals `tagCountBefore` and nothing was
	 * modified.
	 *
	 * @param string    $pdfBytes          The (unchanged) input bytes.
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
