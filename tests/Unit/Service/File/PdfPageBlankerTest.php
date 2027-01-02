<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Service\File\FileRegions;
use OCA\OpenRegister\Service\File\ImageBurner;
use OCA\OpenRegister\Service\File\ImageRegion;
use OCA\OpenRegister\Service\File\RegionFinding;
use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Service\File\PdfImageBurner;
use OCA\OpenRegister\Service\File\PdfPageBlanker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A full-page region blanks its page, whatever the page holds (openregister#11367).
 *
 * The fixture's content streams are uncompressed, so a value that survives
 * anywhere in the rebuilt file is found in its bytes.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
#[CoversClass(PdfPageBlanker::class)]
#[CoversClass(PdfImageBurner::class)]
#[UsesClass(ImageBurner::class)]
#[UsesClass(ImageRegion::class)]
#[UsesClass(ImageRegionNotBurnableException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\PdfImageDecoder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\PdfImageUnreadableException::class)]
#[UsesClass(FileRegions::class)]
final class PdfPageBlankerTest extends TestCase {

	private const FILL = 'q 0 g -100000 -100000 200000 200000 re f Q';

	private static function fullPage(int $page): ImageRegion {
		return new ImageRegion(page: $page, box: ['x' => 0.0, 'y' => 0.0, 'w' => 1.0, 'h' => 1.0], entityType: 'SCOPE', finding: new RegionFinding(confidence: 1.0, source: 'filinq-scope:5.1.2e'));
	}//end fullPage()

	private static function partial(int $page): ImageRegion {
		return new ImageRegion(page: $page, box: ['x' => 0.1, 'y' => 0.1, 'w' => 0.2, 'h' => 0.2], entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'));
	}//end partial()

	private static function burn(string $pdf, array $regions): string {
		return (new PdfImageBurner(new ImageBurner()))->burn($pdf, new FileRegions($regions, 'letter.pdf'));
	}//end burn()

	/**
	 * A born-digital three-page PDF: text on every page in one shared font; page 2
	 * also has a form XObject with text, an image, an annotation and a thumbnail.
	 *
	 * @param string       $pageOneContents The Contents entry of page 1.
	 * @param list<string> $extra           Objects appended after the fixture's own, numbered from 14.
	 *
	 * @return string The PDF.
	 */
	private static function bornDigital(string $pageOneContents = '6 0 R', array $extra = []): string {
		return PdfImageFixture::pdf(
			array_merge(
				[
					'<< /Type /Catalog /Pages 2 0 R >>',
					'<< /Type /Pages /Kids [3 0 R 4 0 R 5 0 R] /Count 3 /MediaBox [0 0 200 300] >>',
					'<< /Type /Page /Parent 2 0 R /Resources << /Font << /F1 9 0 R >> >> /Contents ' . $pageOneContents . ' >>',
					'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Rotate 90'
						. ' /Resources << /Font << /F1 9 0 R >> /XObject << /Fm1 10 0 R /Im1 11 0 R >> >>'
						. ' /Contents 7 0 R /Annots [12 0 R] /Thumb 13 0 R >>',
					'<< /Type /Page /Parent 2 0 R /Resources << /Font << /F1 9 0 R >> >> /Contents 8 0 R >>',
					PdfImageFixture::stream('', 'BT /F1 12 Tf 10 50 Td (Page one keeps) Tj ET'),
					PdfImageFixture::stream('', 'BT /F1 12 Tf 10 50 Td (Jan Jansen BSN 123456782) Tj ET q /Fm1 Do Q q 10 0 0 10 0 0 cm /Im1 Do Q'),
					PdfImageFixture::stream('', 'BT /F1 12 Tf 10 50 Td (Page three keeps) Tj ET'),
					'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
					PdfImageFixture::stream(
						'/Type /XObject /Subtype /Form /BBox [0 0 100 100] /Resources << /Font << /F1 9 0 R >> >>',
						'BT /F1 9 Tf (Piet Form) Tj ET'
					),
					PdfImageFixture::rawImage('/DeviceRGB', 3, false),
					'<< /Type /Annot /Subtype /Text /Rect [0 0 10 10] /Contents (Annotated secret) /P 4 0 R >>',
					PdfImageFixture::stream('/Width 1 /Height 1 /ColorSpace /DeviceGray /BitsPerComponent 8', 'THUMBSECRET'),
				],
				$extra
			)
		);
	}//end bornDigital()

	public function testABoxReachingEveryEdgeCoversThePage(): void {
		$this->assertTrue(PdfPageBlanker::coversThePage(self::fullPage(1)));
		$this->assertTrue(
			PdfPageBlanker::coversThePage(new ImageRegion(page: 1, box: ['x' => 0.0005, 'y' => 0.0, 'w' => 0.9995, 'h' => 1.0], entityType: 'SCOPE', finding: new RegionFinding(confidence: 1.0, source: 'scope'))),
			'Rounding at the edge still covers the page.'
		);
		$this->assertFalse(PdfPageBlanker::coversThePage(new ImageRegion(page: 1, box: ['x' => 0.0, 'y' => 0.0, 'w' => 1.0, 'h' => 0.9], entityType: 'SCOPE', finding: new RegionFinding(confidence: 1.0, source: 'scope'))));
		$this->assertFalse(PdfPageBlanker::coversThePage(self::partial(1)));
	}//end testABoxReachingEveryEdgeCoversThePage()

	public function testABornDigitalPageIsBlankedAndNothingOfItSurvives(): void {
		$out = self::burn(self::bornDigital(), [self::fullPage(2)]);

		foreach (['Jan Jansen', '123456782', 'Piet Form', 'Annotated secret', 'THUMBSECRET', PdfImageFixture::samples(3)] as $value) {
			$this->assertStringNotContainsString($value, $out, 'Nothing of the blanked page survives in the file.');
		}

		$doc = PDFDoc::from_string($out);
		$this->assertSame(3, $doc->get_page_count(), 'The document keeps its pages.');
		$page = $doc->get_page(1);
		$this->assertSame('[0 0 595 842]', preg_replace('/\s+/', ' ', trim((string)$page['MediaBox'])), 'The page keeps its size.');
		$this->assertSame('90', trim((string)$page['Rotate']));
		$this->assertSame([], (array)$page['Resources']->get_keys(), 'The page has no resources left.');
		$this->assertFalse(isset($page['Annots']));
		$this->assertFalse(isset($page['Thumb']));
		$content = $doc->get_object($page['Contents']->get_object_referenced());
		$this->assertSame(self::FILL, (string)$content->get_stream(false), 'The page is one opaque fill.');
	}//end testABornDigitalPageIsBlankedAndNothingOfItSurvives()

	public function testTheOtherPagesAndTheSharedFontAreUntouched(): void {
		$out = self::burn(self::bornDigital(), [self::fullPage(2)]);

		$this->assertStringContainsString('(Page one keeps)', $out);
		$this->assertStringContainsString('(Page three keeps)', $out);
		$this->assertMatchesRegularExpression('#/BaseFont\s*/Helvetica#', $out, 'A font the other pages use is kept.');
		$doc = PDFDoc::from_string($out);
		$this->assertSame('6 0 R', trim((string)$doc->get_page(0)['Contents']));
		$this->assertSame('8 0 R', trim((string)$doc->get_page(2)['Contents']));
	}//end testTheOtherPagesAndTheSharedFontAreUntouched()

	public function testAContentStreamAnotherPageSharesIsKeptForThatPage(): void {
		$out = self::burn(self::bornDigital('7 0 R'), [self::fullPage(2)]);

		$doc = PDFDoc::from_string($out);
		$this->assertSame('7 0 R', trim((string)$doc->get_page(0)['Contents']), 'Page 1 still shows what it showed.');
		$this->assertStringContainsString('(Jan Jansen BSN 123456782)', $out, 'Page 1 still shows it, so it is not emptied.');
		$this->assertStringNotContainsString('Annotated secret', $out);
	}//end testAContentStreamAnotherPageSharesIsKeptForThatPage()

	public function testSeveralPagesAreBlankedInOneRun(): void {
		$out = self::burn(self::bornDigital(), [self::fullPage(2), self::fullPage(3)]);

		$this->assertStringNotContainsString('Page three keeps', $out);
		$this->assertStringNotContainsString('Jan Jansen', $out);
		$this->assertStringContainsString('(Page one keeps)', $out);
	}//end testSeveralPagesAreBlankedInOneRun()

	public function testAPartialRegionBesideAFullPageOneOnTheSamePageIsCoveredByTheFill(): void {
		$out = self::burn(self::bornDigital(), [self::partial(2), self::fullPage(2)]);

		$this->assertStringNotContainsString('Jan Jansen', $out);
	}//end testAPartialRegionBesideAFullPageOneOnTheSamePageIsCoveredByTheFill()

	public function testAScannedPageIsBlankedWithItsTextLayer(): void {
		$source = PdfImageFixture::onePage(PdfImageFixture::jpegImage(), 'Hidden OCR layer');

		$out = self::burn($source, [self::fullPage(1)]);

		$this->assertStringNotContainsString(PdfImageFixture::jpeg(), $out);
		$layer = "q 100 0 0 100 0 0 cm /Im1 Do Q\nBT\n/F1 12 Tf\n10 50 Td\n(Hidden OCR layer) Tj\nET\n";
		$this->assertStringNotContainsString((string)gzcompress($layer), $out, 'The text layer goes too.');
		$this->assertSame(1, PDFDoc::from_string($out)->get_page_count());
	}//end testAScannedPageIsBlankedWithItsTextLayer()

	public function testAnObjectStreamDoesNotCarryTheOriginalObjectsOver(): void {
		$objects = '14 0 ';
		$body = '<< /Type /Annot /Subtype /Text /Contents (Hidden in an object stream) >>';
		$stream = PdfImageFixture::stream('/Type /ObjStm /N 1 /First ' . strlen($objects), $objects . $body);

		$out = self::burn(self::bornDigital('6 0 R', [$stream]), [self::fullPage(2)]);

		$this->assertStringNotContainsString('Hidden in an object stream', $out);
	}//end testAnObjectStreamDoesNotCarryTheOriginalObjectsOver()

	public function testWithoutAFullPageRegionNothingIsBlanked(): void {
		$doc = PDFDoc::from_string(self::bornDigital());
		$blanker = new PdfPageBlanker();

		[$blanked, $burned] = $blanker->split([1 => [self::partial(1)], 2 => [self::fullPage(2)]]);
		$this->assertSame([2], $blanked);
		$this->assertSame([1], array_keys($burned));

		$blanker->blank($doc, []);
		$this->assertStringContainsString('(Jan Jansen BSN 123456782)', (string)$doc->to_pdf_file_s(true));
	}//end testWithoutAFullPageRegionNothingIsBlanked()

	public function testNothingIsWrittenWhenAnotherRegionCannotBeBurned(): void {
		$this->expectException(ImageRegionNotBurnableException::class);
		$this->expectExceptionMessage('page 1 holds 0 images');

		self::burn(self::bornDigital(), [self::fullPage(2), self::partial(1)]);
	}//end testNothingIsWrittenWhenAnotherRegionCannotBeBurned()
}//end class
