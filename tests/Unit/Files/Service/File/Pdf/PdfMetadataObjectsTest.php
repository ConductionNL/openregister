<?php

/**
 * PdfMetadataObjectsTest
 *
 * Unit tests for {@see \OCA\OpenRegister\Files\Service\File\Pdf\PdfMetadataObjects}:
 * reaching the trailer's /Info object and stripping the XMP /Metadata stream.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfMetadataObjects;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The /Info object is found through the trailer, and only the known XMP namespaces are stripped.
 */
#[CoversClass(PdfMetadataObjects::class)]
final class PdfMetadataObjectsTest extends TestCase {

	private const XMP = '<?xpacket begin="" id="W5M0MpCehiHzreSzNTczkc9d"?>'
		. '<x:xmpmeta xmlns:x="adobe:ns:meta/">'
		. '<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
		. '<rdf:Description rdf:about="" xmlns:dc="http://purl.org/dc/elements/1.1/"'
		. ' xmlns:wcm="https://conduction.nl/ns/workflow/1.0/">'
		. '<dc:title>Vergunningaanvraag 2026</dc:title>'
		. '<wcm:caseId>WCM-2026-12345</wcm:caseId>'
		. '</rdf:Description></rdf:RDF></x:xmpmeta><?xpacket end="w"?>';

	protected function setUp(): void {
		parent::setUp();
		if (class_exists(PDFDoc::class) === false) {
			$this->markTestSkipped('ddn/sapp (PDFDoc) is not installed in this environment.');
		}
	}

	/**
	 * A one-page PDF.
	 *
	 * @param bool        $withInfo Whether the trailer names the /Info object.
	 * @param string|null $xmp      The XMP packet the catalog's /Metadata stream holds, or null for none.
	 *
	 * @return PDFDoc The loaded document.
	 */
	private static function document(bool $withInfo, ?string $xmp): PDFDoc {
		$catalog = '<< /Type /Catalog /Pages 2 0 R >>';
		$trailer = '<< /Size %d /Root 1 0 R >>';
		if ($xmp !== null) {
			$catalog = '<< /Type /Catalog /Pages 2 0 R /Metadata 5 0 R >>';
		}

		if ($withInfo === true) {
			$trailer = '<< /Size %d /Root 1 0 R /Info 4 0 R >>';
		}

		$objs = [
			1 => $catalog,
			2 => '<< /Type /Pages /Kids [ 3 0 R ] /Count 1 >>',
			3 => '<< /Type /Page /Parent 2 0 R /MediaBox [ 0 0 612 792 ] >>',
			4 => '<< /Author (Jan Jansen) /Producer (OpenRegister) >>',
		];
		if ($xmp !== null) {
			$objs[5] = '<< /Type /Metadata /Subtype /XML /Length ' . strlen($xmp) . " >>\nstream\n" . $xmp . "\nendstream";
		}

		$pdf     = "%PDF-1.4\n";
		$offsets = [];
		foreach ($objs as $oid => $body) {
			$offsets[$oid] = strlen($pdf);
			$pdf .= $oid . " 0 obj\n" . $body . "\nendobj\n";
		}

		$xref = strlen($pdf);
		$size = count($objs) + 1;
		$pdf .= "xref\n0 " . $size . "\n0000000000 65535 f \n";
		foreach ($offsets as $offset) {
			$pdf .= sprintf("%010d 00000 n \n", $offset);
		}

		$pdf .= "trailer\n" . sprintf($trailer, $size) . "\nstartxref\n" . $xref . "\n%%EOF\n";

		$doc = PDFDoc::from_string(buffer: $pdf);
		self::assertNotFalse($doc, 'SAPP failed to load the fixture');
		return $doc;
	}

	public function testTheInfoObjectIsTheOneTheTrailerReferences(): void {
		$info = (new PdfMetadataObjects(doc: self::document(withInfo: true, xmp: null)))->info();

		$this->assertNotNull($info);
		$this->assertSame(4, $info->get_oid());
		$this->assertStringContainsString('Jan Jansen', (string) $info->get_value()['Author']);
	}

	public function testThereIsNoInfoObjectWhenTheTrailerNamesNone(): void {
		$this->assertNull((new PdfMetadataObjects(doc: self::document(withInfo: false, xmp: null)))->info());
	}

	public function testNothingIsStrippedWithoutAnXmpStream(): void {
		$this->assertFalse((new PdfMetadataObjects(doc: self::document(withInfo: true, xmp: null)))->stripXmp(sentinel: 'X'));
	}

	public function testTheKnownNamespacesAreStrippedAndCustomOnesKept(): void {
		$doc     = self::document(withInfo: true, xmp: self::XMP);
		$objects = new PdfMetadataObjects(doc: $doc);

		$this->assertTrue($objects->stripXmp(sentinel: 'REDACTED'));
		$output = $doc->to_pdf_file_s(rebuild: true);
		$this->assertMatchesRegularExpression('#<dc:title[^>]*>REDACTED</dc:title>#', $output);
		$this->assertStringNotContainsString('Vergunningaanvraag', $output);
		$this->assertStringContainsString('<wcm:caseId>WCM-2026-12345</wcm:caseId>', $output);

		$this->assertFalse($objects->stripXmp(sentinel: 'REDACTED'), 'An already stripped stream is not changed again');
	}
}
