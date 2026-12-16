<?php

/**
 * Direct calls of PdfPayloadStripper::strip and PdfReachableSerialiser::serialise / ::trailerOf.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfPayloadStripper;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfReachableSerialiser;
use PHPUnit\Framework\TestCase;

/**
 * A PDF with an open action, document and page actions, JavaScript names and a link annotation,
 * stripped and written back with only what the catalog still reaches.
 */
final class PdfStripAndSerialiseDirectTest extends TestCase {

	/**
	 * A PDF built from object bodies keyed by object number, catalog at 1.
	 *
	 * @param array<int, string> $objects Object bodies.
	 *
	 * @return string
	 */
	private static function buildPdf(array $objects): string {
		ksort($objects);
		$pdf     = "%PDF-1.6\n%\xE2\xE3\xCF\xD3\n";
		$offsets = [];
		foreach ($objects as $oid => $body) {
			$offsets[$oid] = strlen($pdf);
			$pdf          .= $oid . " 0 obj\n" . $body . "\nendobj\n";
		}

		$maxOid    = max(array_keys($objects));
		$xrefStart = strlen($pdf);
		$pdf      .= "xref\n0 " . ($maxOid + 1) . "\n0000000000 65535 f \n";
		for ($oid = 1; $oid <= $maxOid; $oid++) {
			$pdf .= sprintf("%010d 00000 n \n", ($offsets[$oid] ?? 0));
		}

		$pdf .= "trailer\n<<\n  /Size " . ($maxOid + 1) . "\n  /Root 1 0 R\n>>\nstartxref\n" . $xrefStart . "\n%%EOF\n";

		return $pdf;
	}//end buildPdf()

	/**
	 * The loaded PDF with active content.
	 *
	 * @return PDFDoc
	 */
	private static function activeDocument(): PDFDoc {
		$doc = PDFDoc::from_string(
			self::buildPdf(
				[
					1 => '<< /Type /Catalog /Pages 2 0 R /OpenAction 5 0 R /AA << /WC 5 0 R >> /Names << /JavaScript << /Names [ (first) 5 0 R (second) 5 0 R ] >> >> >>',
					2 => '<< /Type /Pages /Kids [ 3 0 R ] /Count 1 >>',
					3 => '<< /Type /Page /Parent 2 0 R /MediaBox [ 0 0 10 10 ] /AA << /O 5 0 R >> /Annots [ 4 0 R ] >>',
					4 => '<< /Type /Annot /Subtype /Link /Rect [ 0 0 1 1 ] >>',
					5 => '<< /S /JavaScript /JS (app.alert\(1\)) >>',
					6 => '<< /Orphan true >>',
				]
			)
		);
		self::assertNotFalse($doc);

		return $doc;
	}//end activeDocument()

	public function testStripRemovesActionsJavaScriptAndAnnotationsAndCountsThem(): void {
		$counts = (new PdfPayloadStripper())->strip(self::activeDocument(), false);

		$this->assertSame(1, $counts['openActionsRemoved']);
		// One on the catalog, one on the page.
		$this->assertSame(2, $counts['additionalActionsRemoved']);
		$this->assertSame(2, $counts['javascriptRemoved']);
		$this->assertSame(1, $counts['annotationsRemoved']);
		$this->assertSame(0, $counts['embeddedFilesRemoved']);
		$this->assertSame([], $counts['preservedAttachments']);
	}//end testStripRemovesActionsJavaScriptAndAnnotationsAndCountsThem()

	public function testAPdfWithoutActiveContentIsLeftAlone(): void {
		$doc = PDFDoc::from_string(
			self::buildPdf(
				[
					1 => '<< /Type /Catalog /Pages 2 0 R >>',
					2 => '<< /Type /Pages /Kids [ 3 0 R ] /Count 1 >>',
					3 => '<< /Type /Page /Parent 2 0 R /MediaBox [ 0 0 10 10 ] >>',
				]
			)
		);

		$counts = (new PdfPayloadStripper())->strip($doc, true);

		$this->assertSame(0, ($counts['openActionsRemoved'] + $counts['additionalActionsRemoved'] + $counts['javascriptRemoved'] + $counts['annotationsRemoved'] + $counts['embeddedFilesRemoved']));
	}//end testAPdfWithoutActiveContentIsLeftAlone()

	public function testTheTrailerNamesTheCatalog(): void {
		$trailer = (new PdfReachableSerialiser())->trailerOf(self::activeDocument());

		$this->assertStringContainsString('1 0 R', (string) $trailer['Root']);
	}//end testTheTrailerNamesTheCatalog()

	public function testASerialisedStrippedPdfHoldsOnlyWhatTheCatalogStillReaches(): void {
		$doc = self::activeDocument();
		(new PdfPayloadStripper())->strip($doc, false);

		$out = (new PdfReachableSerialiser())->serialise($doc);

		$this->assertStringStartsWith("%PDF-1.6\n", $out);
		$this->assertStringEndsWith("%%EOF\n", $out);
		$this->assertStringNotContainsString('OpenAction', $out);
		$this->assertStringNotContainsString('JavaScript', $out);
		$this->assertStringNotContainsString('app.alert', $out);
		$this->assertStringNotContainsString('Orphan', $out);
		$this->assertStringNotContainsString('/Annots', $out);
		$this->assertMatchesRegularExpression('#trailer\n<< /Size \d+ /Root 1 0 R >>#', $out);

		// What it writes is a PDF again, with its catalog, pages and page.
		$again = PDFDoc::from_string($out);
		$this->assertNotFalse($again);
		$this->assertNotFalse($again->get_object(3));
		$this->assertFalse($again->get_object(6));
	}//end testASerialisedStrippedPdfHoldsOnlyWhatTheCatalogStillReaches()
}//end class
