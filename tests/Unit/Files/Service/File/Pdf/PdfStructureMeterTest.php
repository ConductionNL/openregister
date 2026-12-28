<?php

/**
 * PdfStructureMeter: the structure tree measured around a replacement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureInspector;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeter;
use OCA\OpenRegister\Files\Service\File\Pdf\StructureBaseline;
use OCA\OpenRegister\Kernel\Contracts\StructurePreservation;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeter
 * @uses   \OCA\OpenRegister\Files\Service\File\Pdf\StructureMeasurement
 * @uses   \OCA\OpenRegister\Kernel\Contracts\StructurePreservation
 * @uses   \OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard
 */
class PdfStructureMeterTest extends TestCase {

	/**
	 * The tag count is the inspector's count of the loaded document.
	 *
	 * @return void
	 */
	public function testTheTagCountComesFromTheInspector(): void {
		$doc       = $this->createMock(PDFDoc::class);
		$inspector = $this->createMock(PdfStructureInspector::class);
		$inspector->expects($this->once())->method('countStructElements')->with($doc)->willReturn(5);

		$this->assertSame(5, (new PdfStructureMeter(structureInspector: $inspector))->tagCount(doc: $doc));
	}//end testTheTagCountComesFromTheInspector()

	/**
	 * The baseline carries the caller's option and the count measured on the document before replacement.
	 *
	 * @return void
	 */
	public function testTheBaselineHoldsTheOptionAndTheCountBefore(): void {
		$doc       = $this->createMock(PDFDoc::class);
		$inspector = $this->createMock(PdfStructureInspector::class);
		$inspector->expects($this->once())->method('countStructElements')->with($doc)->willReturn(7);

		$baseline = (new PdfStructureMeter(structureInspector: $inspector))->baseline(doc: $doc, preserveStructure: false);

		$this->assertFalse($baseline->rawOption);
		$this->assertSame(7, $baseline->tagCountBefore);
	}//end testTheBaselineHoldsTheOptionAndTheCountBefore()

	/**
	 * A tagged document whose streams were not modified is attested as preserved.
	 *
	 * @return void
	 */
	public function testAnUntouchedTaggedDocumentIsPreserved(): void {
		$meter = new PdfStructureMeter(structureInspector: $this->inspector(count: 4, tagged: true));

		$before = new StructureBaseline(rawOption: true, tagCountBefore: 4);
		$result = $meter->measureReplaced(doc: $this->createMock(PDFDoc::class), before: $before)->attest(streamsModified: 0);

		$this->assertInstanceOf(StructurePreservation::class, $result);
		$this->assertTrue($result->requested);
		$this->assertTrue($result->preserved);
		$this->assertSame(4, $result->tagCountBefore);
		$this->assertSame(4, $result->tagCountAfter);
		$this->assertSame([], $result->lossReasons);
	}//end testAnUntouchedTaggedDocumentIsPreserved()

	/**
	 * A tagged document whose streams were modified reports a loss, never a silent preserve.
	 *
	 * @return void
	 */
	public function testAModifiedTaggedDocumentReportsTheLoss(): void {
		$meter = new PdfStructureMeter(structureInspector: $this->inspector(count: 3, tagged: true));

		$before = new StructureBaseline(rawOption: true, tagCountBefore: 3);
		$result = $meter->measureReplaced(doc: $this->createMock(PDFDoc::class), before: $before)->attest(streamsModified: 2);

		$this->assertFalse($result->preserved);
		$this->assertNotSame([], $result->lossReasons);
		$this->assertSame(3, $result->tagCountAfter);
	}//end testAModifiedTaggedDocumentReportsTheLoss()

	/**
	 * The after count is measured on the document, not copied from the before count.
	 *
	 * @return void
	 */
	public function testTheAfterCountIsMeasuredAgain(): void {
		$meter = new PdfStructureMeter(structureInspector: $this->inspector(count: 0, tagged: false));

		$before = new StructureBaseline(rawOption: null, tagCountBefore: 6);
		$result = $meter->measureReplaced(doc: $this->createMock(PDFDoc::class), before: $before)->attest(streamsModified: 1);

		$this->assertSame(6, $result->tagCountBefore);
		$this->assertSame(0, $result->tagCountAfter);
		$this->assertFalse($result->preserved);
	}//end testTheAfterCountIsMeasuredAgain()

	/**
	 * An unchanged run on bytes that cannot be loaded measures zero tags and never asks the inspector.
	 *
	 * @return void
	 */
	public function testUnloadableUnchangedBytesMeasureZero(): void {
		$inspector = $this->createMock(PdfStructureInspector::class);
		$inspector->expects($this->never())->method('countStructElements');

		$result = (new PdfStructureMeter(structureInspector: $inspector))->attestUnchanged(pdfBytes: 'not a pdf', preserveStructure: false);

		$this->assertSame(0, $result->tagCountBefore);
		$this->assertSame(0, $result->tagCountAfter);
		$this->assertFalse($result->requested);
	}//end testUnloadableUnchangedBytesMeasureZero()

	/**
	 * An unchanged run counts the tags once and reports the same count after.
	 *
	 * @return void
	 */
	public function testUnchangedBytesKeepTheirTagCount(): void {
		$inspector = $this->createMock(PdfStructureInspector::class);
		$inspector->expects($this->once())->method('countStructElements')->willReturn(3);

		$result = (new PdfStructureMeter(structureInspector: $inspector))->attestUnchanged(pdfBytes: self::minimalPdf(), preserveStructure: true);

		$this->assertSame(3, $result->tagCountBefore);
		$this->assertSame(3, $result->tagCountAfter);
		$this->assertTrue($result->requested);
	}//end testUnchangedBytesKeepTheirTagCount()

	/**
	 * An inspection failure on an unchanged run falls back to zero instead of failing the run.
	 *
	 * @return void
	 */
	public function testAnInspectionFailureOnUnchangedBytesMeasuresZero(): void {
		$inspector = $this->createMock(PdfStructureInspector::class);
		$inspector->method('countStructElements')->willThrowException(new RuntimeException('broken tree'));

		$result = (new PdfStructureMeter(structureInspector: $inspector))->attestUnchanged(pdfBytes: self::minimalPdf(), preserveStructure: null);

		$this->assertSame(0, $result->tagCountBefore);
		$this->assertSame(0, $result->tagCountAfter);
	}//end testAnInspectionFailureOnUnchangedBytesMeasuresZero()

	/**
	 * An inspector that reports a fixed count and taggedness.
	 *
	 * @param int  $count  The element count.
	 * @param bool $tagged Whether the document is tagged.
	 *
	 * @return PdfStructureInspector The stub.
	 */
	private function inspector(int $count, bool $tagged): PdfStructureInspector {
		$inspector = $this->createMock(PdfStructureInspector::class);
		$inspector->method('countStructElements')->willReturn($count);
		$inspector->method('isTagged')->willReturn($tagged);

		return $inspector;
	}//end inspector()

	/**
	 * A minimal one-page PDF that SAPP loads.
	 *
	 * @return string The PDF bytes.
	 */
	private static function minimalPdf(): string {
		$objects = [
			1 => "<< /Type /Catalog /Pages 2 0 R >>",
			2 => "<< /Type /Pages /Kids [ 3 0 R ] /Count 1 >>",
			3 => "<< /Type /Page /Parent 2 0 R /MediaBox [ 0 0 612 792 ] >>",
		];

		$pdf     = "%PDF-1.4\n";
		$offsets = [];
		foreach ($objects as $oid => $body) {
			$offsets[$oid] = strlen($pdf);
			$pdf          .= $oid . " 0 obj\n" . $body . "\nendobj\n";
		}

		$xrefStart = strlen($pdf);
		$pdf      .= "xref\n0 4\n0000000000 65535 f \n";
		foreach ($offsets as $offset) {
			$pdf .= sprintf("%010d 00000 n \n", $offset);
		}

		return $pdf . "trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n" . $xrefStart . "\n%%EOF\n";
	}//end minimalPdf()
}//end class
