<?php

/**
 * PdfReachableSerialiser on the edges: no catalog, an unreadable version
 * string, a trailer /ID, an /Info that is no single reference and an object
 * reached along two paths.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use PHPUnit\Framework\Attributes\CoversClass;
use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfReachableSerialiser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfReachableSerialiser::class)]
final class PdfReachableSerialiserEdgesTest extends TestCase {

	/**
	 * A PDF built from object bodies keyed by object number, catalog at 1.
	 *
	 * @param array<int, string> $objects      Object bodies.
	 * @param string             $trailerExtra Extra trailer entries.
	 *
	 * @return PDFDoc
	 */
	private static function document(array $objects, string $trailerExtra = ''): PDFDoc {
		ksort($objects);
		$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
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

		$pdf .= "trailer\n<<\n  /Size " . ($maxOid + 1) . "\n  /Root 1 0 R\n" . $trailerExtra . ">>\nstartxref\n" . $xrefStart . "\n%%EOF\n";

		$doc = PDFDoc::from_string($pdf);
		self::assertNotFalse($doc);

		return $doc;
	}//end document()

	/**
	 * The three-object page tree, with the page reached from both the catalog and the pages node.
	 *
	 * @return array<int, string>
	 */
	private static function tree(): array {
		return [
			1 => '<< /Type /Catalog /Pages 2 0 R /Extra 3 0 R >>',
			2 => '<< /Type /Pages /Kids [ 3 0 R ] /Count 1 >>',
			3 => '<< /Type /Page /MediaBox [ 0 0 10 10 ] >>',
			4 => '<< /Orphan true >>',
		];
	}//end tree()

	/**
	 * A document whose trailer is gone has no catalog to serialise from.
	 *
	 * @return void
	 */
	public function testADocumentWithoutTrailerIsRefused(): void {
		$doc = self::document(self::tree());
		(new ReflectionProperty(PDFDoc::class, '_pdf_trailer_object'))->setValue($doc, null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The PDF has no catalog to serialise from');

		(new PdfReachableSerialiser())->serialise($doc);
	}//end testADocumentWithoutTrailerIsRefused()

	/**
	 * Each reachable object is written once, the orphan is dropped, and the trailer /ID is kept.
	 *
	 * @return void
	 */
	public function testSharedObjectIsWrittenOnceAndTheIdIsKept(): void {
		$doc = self::document(self::tree(), "  /ID [ <0123abcd> <0123abcd> ]\n");

		$out = (new PdfReachableSerialiser())->serialise($doc);

		$this->assertStringStartsWith("%PDF-1.4\n", $out);
		$this->assertSame(1, substr_count($out, "\n3 0 obj"));
		$this->assertStringNotContainsString('/Orphan', $out);
		$this->assertMatchesRegularExpression('#/ID \[\s*<0123abcd>\s*<0123abcd>\s*\]#', $out);
		$this->assertStringContainsString('/Size 4 /Root 1 0 R', $out);
	}//end testSharedObjectIsWrittenOnceAndTheIdIsKept()

	/**
	 * The startxref offset points at the xref table, every in-use xref entry at
	 * its own object, and the dropped orphan's id is free.
	 *
	 * @return void
	 */
	public function testTheCrossReferenceOffsetsPointAtWhatTheyName(): void {
		$out = (new PdfReachableSerialiser())->serialise(self::document(self::tree()));

		$this->assertSame(1, preg_match('/startxref\n(\d+)\n%%EOF\n$/', $out, $start));
		$xref = (int) $start[1];
		$this->assertSame("xref\n0 4\n", substr($out, $xref, 9));
		$lines = explode("\n", substr($out, ($xref + 9), (20 * 4)));
		$this->assertSame('0000000000 65535 f ', $lines[0]);
		foreach ([1, 2, 3] as $oid) {
			$this->assertStringStartsWith($oid . ' 0 obj', substr($out, (int) substr($lines[$oid], 0, 10)));
		}

		$reread = PDFDoc::from_string($out);
		$this->assertNotFalse($reread);
		$this->assertNotFalse($reread->get_object(3));
	}//end testTheCrossReferenceOffsetsPointAtWhatTheyName()

	/**
	 * A version string that does not read as PDF-x.y is written as PDF-1.7.
	 *
	 * @return void
	 */
	public function testAnUnreadableVersionFallsBackToPdf17(): void {
		$doc = self::document(self::tree());
		(new ReflectionProperty(PDFDoc::class, '_pdf_version_string'))->setValue($doc, 'garbage');

		$this->assertStringStartsWith("%PDF-1.7\n", (new PdfReachableSerialiser())->serialise($doc));
	}//end testAnUnreadableVersionFallsBackToPdf17()

	/**
	 * An /Info that is a list of references, not one reference, is not written to the trailer.
	 *
	 * @return void
	 */
	public function testAnInfoThatIsNoSingleReferenceIsDropped(): void {
		$doc = self::document(self::tree(), "  /Info [ 4 0 R 3 0 R ]\n");

		$out = (new PdfReachableSerialiser())->serialise($doc);

		$this->assertStringNotContainsString('/Info', $out);
		$this->assertStringNotContainsString('/Orphan', $out);
	}//end testAnInfoThatIsNoSingleReferenceIsDropped()

	/**
	 * A reference to an object the document does not hold is skipped, not written.
	 *
	 * @return void
	 */
	public function testADanglingReferenceIsSkipped(): void {
		$tree = self::tree();
		$tree[1] = '<< /Type /Catalog /Pages 2 0 R /Missing 9 0 R >>';
		$doc = self::document($tree);

		$out = (new PdfReachableSerialiser())->serialise($doc);

		$this->assertStringNotContainsString("\n9 0 obj", $out);
		$this->assertStringContainsString('/Size 4 /Root 1 0 R', $out);
	}//end testADanglingReferenceIsSkipped()

	/**
	 * An /Info that is one reference is followed, written and named in the trailer.
	 *
	 * @return void
	 */
	public function testASingleInfoReferenceIsKept(): void {
		$doc = self::document(self::tree(), "  /Info 4 0 R\n");

		$out = (new PdfReachableSerialiser())->serialise($doc);

		$this->assertStringContainsString('/Orphan', $out);
		$this->assertStringContainsString('/Size 5 /Root 1 0 R /Info 4 0 R >>', $out);
	}//end testASingleInfoReferenceIsKept()
}//end class
