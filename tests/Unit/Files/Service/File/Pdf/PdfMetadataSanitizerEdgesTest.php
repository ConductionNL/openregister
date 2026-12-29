<?php

/**
 * PdfMetadataSanitizer on the edges: no trailer, an /Info that is no
 * dictionary under a mask, a /Metadata that is a list and a /Metadata
 * object without a stream.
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
use PHPUnit\Framework\Attributes\UsesClass;
use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfMetadataSanitizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfMetadataSanitizer::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask::class)]
final class PdfMetadataSanitizerEdgesTest extends TestCase {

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
	 * The sanitiser with a logger that expects the one diagnostic line.
	 *
	 * @param array{info_fields_stripped: int, xmp_stripped: bool} $expected The diagnostic it should log.
	 *
	 * @return PdfMetadataSanitizer
	 */
	private function sanitizer(array $expected): PdfMetadataSanitizer {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with('[PdfMetadataSanitizer] PDF metadata sanitised', $expected);

		return new PdfMetadataSanitizer(logger: $logger);
	}//end sanitizer()

	/**
	 * A document whose trailer cannot be read has nothing to sanitise.
	 *
	 * @return void
	 */
	public function testNoTrailerMeansNothingIsSanitised(): void {
		$doc = self::document([1 => '<< /Type /Catalog /Metadata 2 0 R >>', 2 => '<< /Length 0 >>']);
		(new ReflectionProperty(PDFDoc::class, '_pdf_trailer_object'))->setValue($doc, null);

		$expected = ['info_fields_stripped' => 0, 'xmp_stripped' => false];
		$this->assertSame($expected, $this->sanitizer($expected)->sanitize($doc));
	}//end testNoTrailerMeansNothingIsSanitised()

	/**
	 * An /Info that is not a dictionary has no fields to mask.
	 *
	 * @return void
	 */
	public function testAnInfoThatIsNoDictionaryMasksNothing(): void {
		$doc  = self::document([1 => '<< /Type /Catalog >>', 2 => '(just a string)'], "  /Info 2 0 R\n");
		$mask = new MetadataMask(substitutions: ['Alice' => '[NAAM]']);

		$expected = ['info_fields_stripped' => 0, 'xmp_stripped' => false];
		$this->assertSame($expected, $this->sanitizer($expected)->sanitize($doc, $mask));
	}//end testAnInfoThatIsNoDictionaryMasksNothing()

	/**
	 * A /Metadata entry that is a list of references resolves to no object.
	 *
	 * @return void
	 */
	public function testAMetadataListIsNotFollowed(): void {
		$doc = self::document(
			[
				1 => '<< /Type /Catalog /Metadata [ 2 0 R 2 0 R ] >>',
				2 => "<< /Type /Metadata /Subtype /XML /Length 20 >>\nstream\n<dc:title>A</dc:title>\nendstream",
			]
		);

		$expected = ['info_fields_stripped' => 0, 'xmp_stripped' => false];
		$this->assertSame($expected, $this->sanitizer($expected)->sanitize($doc));
	}//end testAMetadataListIsNotFollowed()

	/**
	 * A /Metadata object without a stream body is left alone.
	 *
	 * @return void
	 */
	public function testAMetadataObjectWithoutStreamIsLeftAlone(): void {
		$doc = self::document([1 => '<< /Type /Catalog /Metadata 2 0 R >>', 2 => '<< /Type /Metadata /Subtype /XML >>']);

		$expected = ['info_fields_stripped' => 0, 'xmp_stripped' => false];
		$this->assertSame($expected, $this->sanitizer($expected)->sanitize($doc));
	}//end testAMetadataObjectWithoutStreamIsLeftAlone()

	/**
	 * When PCRE gives up on the XMP packet (here: a long element under a
	 * backtrack limit that sapp's own small patterns still fit in), the packet
	 * is kept as it was instead of being emptied.
	 *
	 * @return void
	 */
	public function testAPcreFailureKeepsTheXmpPacket(): void {
		$xmp = '<dc:creator>' . str_repeat('Jan Smit ', 500) . '</dc:creator>';
		$doc = self::document(
			[
				1 => '<< /Type /Catalog /Metadata 2 0 R >>',
				2 => '<< /Type /Metadata /Subtype /XML /Length ' . strlen($xmp) . " >>\nstream\n" . $xmp . "\nendstream",
			]
		);

		$limit = ini_get('pcre.backtrack_limit');
		ini_set('pcre.backtrack_limit', '100');
		try {
			$expected = ['info_fields_stripped' => 0, 'xmp_stripped' => false];
			$this->assertSame($expected, $this->sanitizer($expected)->sanitize($doc));
		} finally {
			ini_set('pcre.backtrack_limit', (string) $limit);
		}

		$this->assertSame($xmp, $doc->get_object(2)->get_stream(false));
	}//end testAPcreFailureKeepsTheXmpPacket()
}//end class
