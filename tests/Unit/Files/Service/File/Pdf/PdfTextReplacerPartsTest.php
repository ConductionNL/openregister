<?php

/**
 * Tests for the parts PdfTextReplacer is split into.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf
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

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfDocumentCodec;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfResidualCheck;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureInspector;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeasure;
use OCA\OpenRegister\Files\Service\File\Pdf\RedactionPlan;
use OCA\OpenRegister\Files\Service\File\Pdf\SerialisedPdf;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * @covers \OCA\OpenRegister\Files\Service\File\Pdf\PdfDocumentCodec
 * @covers \OCA\OpenRegister\Files\Service\File\Pdf\PdfResidualCheck
 * @covers \OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeasure
 */
class PdfTextReplacerPartsTest extends TestCase {

	/**
	 * Bytes that are not a PDF are refused at the load stage.
	 *
	 * @return void
	 */
	public function testTheCodecRefusesBytesThatAreNotAPdf(): void {
		try {
			(new PdfDocumentCodec(logger: new NullLogger()))->load(pdfBytes: 'not a pdf');
			$this->fail('Expected a PdfAnonymisationException');
		} catch (PdfAnonymisationException $e) {
			$this->assertSame(PdfAnonymisationException::REASON_INTERNAL_ERROR, $e->getReason());
			$this->assertSame(['stage' => 'load'], $e->getDiagnostic());
		}
	}//end testTheCodecRefusesBytesThatAreNotAPdf()

	/**
	 * Serialising returns SAPP's rebuilt bytes, and an empty result is refused.
	 *
	 * @return void
	 */
	public function testTheCodecSerialisesAndRefusesAnEmptyResult(): void {
		$codec = new PdfDocumentCodec(logger: new NullLogger());

		$doc = $this->createMock(PDFDoc::class);
		$doc->method('to_pdf_file_s')->with(true)->willReturn('%PDF-1.4 rebuilt');
		$this->assertSame('%PDF-1.4 rebuilt', $codec->serialise(doc: $doc));

		$empty = $this->createMock(PDFDoc::class);
		$empty->method('to_pdf_file_s')->willReturn('');
		$this->expectException(PdfAnonymisationException::class);
		$codec->serialise(doc: $empty);
	}//end testTheCodecSerialisesAndRefusesAnEmptyResult()

	/**
	 * Stripping metadata from bytes that cannot be reparsed fails closed.
	 *
	 * @return void
	 */
	public function testTheCodecRefusesMetadataOfAnUnreadablePdf(): void {
		try {
			(new PdfDocumentCodec(logger: new NullLogger()))->withoutMetadata(pdfBytes: 'not a pdf');
			$this->fail('Expected a PdfAnonymisationException');
		} catch (PdfAnonymisationException $e) {
			$this->assertSame(['stage' => 'sanitize.reparse'], $e->getDiagnostic());
		}
	}//end testTheCodecRefusesMetadataOfAnUnreadablePdf()

	/**
	 * An unreadable output gives no residuals in a lenient run and is refused in a strict one.
	 *
	 * @return void
	 */
	public function testTheResidualCheckOnAnUnreadableOutput(): void {
		$check  = new PdfResidualCheck(logger: new NullLogger());
		$output = new SerialisedPdf(bytes: 'not a pdf: Jan Jansen');

		$this->assertSame([], $check->residualEntities(output: $output, plan: new RedactionPlan(['Jan Jansen' => '[P: 1]'], false)));

		try {
			$check->residualEntities(output: $output, plan: new RedactionPlan(['Jan Jansen' => '[P: 1]'], true));
			$this->fail('Expected a PdfAnonymisationException');
		} catch (PdfAnonymisationException $e) {
			$this->assertSame(PdfAnonymisationException::REASON_VALIDATION_FAILED, $e->getReason());
			$this->assertSame('validate.extract', $e->getDiagnostic()['stage']);
		}
	}//end testTheResidualCheckOnAnUnreadableOutput()

	/**
	 * Unchanged bytes that cannot be loaded report zero elements and an untagged input.
	 *
	 * @return void
	 */
	public function testTheStructureOfUnchangedUnreadableBytesCountsZero(): void {
		$inspector = $this->createMock(PdfStructureInspector::class);
		$inspector->expects($this->never())->method('countStructElements');

		$result = (new PdfStructureMeasure(inspector: $inspector))->unchanged(pdfBytes: 'not a pdf', preserveStructure: null);

		$this->assertSame(0, $result->tagCountBefore);
		$this->assertSame(0, $result->tagCountAfter);
		$this->assertSame(['input-not-tagged'], $result->lossReasons);
	}//end testTheStructureOfUnchangedUnreadableBytesCountsZero()

	/**
	 * The counts before and after a replacement land in the attested block.
	 *
	 * @return void
	 */
	public function testTheStructureIsMeasuredBeforeAndAfter(): void {
		$doc       = $this->createMock(PDFDoc::class);
		$inspector = $this->createMock(PdfStructureInspector::class);
		$inspector->method('countStructElements')->with($doc)->willReturnOnConsecutiveCalls(12, 9);
		$inspector->method('isTagged')->with($doc)->willReturn(true);
		$measure = new PdfStructureMeasure(inspector: $inspector);

		$before = $measure->tagCount(doc: $doc);
		$result = $measure->attestAfter(doc: $doc, rawOption: true, tagCountBefore: $before, streamsModified: 1);

		$this->assertSame(12, $result->tagCountBefore);
		$this->assertSame(9, $result->tagCountAfter);
		$this->assertTrue($result->requested);
		$this->assertFalse($result->preserved);
	}//end testTheStructureIsMeasuredBeforeAndAfter()
}//end class
