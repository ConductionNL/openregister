<?php

/**
 * Unit tests for PdfTextLayerWords: a scanned page's OCR text layer placed on its image.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-scans-ocr-text-layer-places-its-findings-on-the-page-image-req-ais-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\OcrWordLocator;
use OCA\OpenRegister\Service\File\OcrWords;
use OCA\OpenRegister\Service\File\PdfTextLayerWords;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;
use Smalot\PdfParser\Page;

/**
 * The fixtures are one 100 x 100 pt page; the scan draws its image over the whole page.
 */
class PdfTextLayerWordsTest extends TestCase {

	/**
	 * A page whose content is the given stream, with one image and Helvetica as F1.
	 *
	 * @param string $content The page content.
	 * @param int    $images  How many image XObjects the page lists.
	 * @param string $box     The page's MediaBox entry.
	 *
	 * @return string The PDF.
	 */
	private static function page(string $content, int $images = 1, string $box = '/MediaBox [0 0 100 100] '): string {
		$xobjects = ['', '/XObject << /Im1 5 0 R >> ', '/XObject << /Im1 5 0 R /Im2 7 0 R >> '][$images];

		return PdfImageFixture::pdf(
			[
				'<< /Type /Catalog /Pages 2 0 R >>',
				'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
				'<< /Type /Page /Parent 2 0 R ' . $box . '/Resources << ' . $xobjects . '/Font << /F1 6 0 R >> >> /Contents 4 0 R >>',
				PdfImageFixture::stream('/Filter /FlateDecode', (string)gzcompress($content)),
				PdfImageFixture::jpegImage(),
				'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
				PdfImageFixture::jpegImage(),
			]
		);
	}//end page()

	/**
	 * An OCR layer the way Tesseract writes it: one run per word, the next placed with Td.
	 *
	 * @param string $placement The image's placement matrix.
	 *
	 * @return string The page content.
	 */
	private static function ocrLayer(string $placement = '100 0 0 100 0 0'): string {
		return 'q ' . $placement . " cm /Im1 Do Q\nBT\n3 Tr\n1 0 0 1 10 50 Tm\n/F1 10 Tf\n(BSN ) Tj\n25 0 Td\n(123456782 ) Tj\nET\n";
	}//end ocrLayer()

	public function testAScannedPagesWordsCarryTheirPlaceOnTheImage(): void {
		$words = (new PdfTextLayerWords())->words(self::page(self::ocrLayer()));

		$this->assertSame(['BSN', '123456782'], array_column($words, 'text'));
		$this->assertSame([1, 1], array_column($words, 'page'));
		$this->assertEqualsWithDelta(['x' => 0.03, 'y' => 0.40, 'w' => 0.32, 'h' => 0.135], $words[0]['box'], 1e-9, 'One character before the word up to the next; one font size above the baseline to a third below.');
		$this->assertEqualsWithDelta(0.28, $words[1]['box']['x'], 1e-9, 'One character (0.7 of the font size) before where the layer puts it.');
		$this->assertGreaterThan(0.25, $words[1]['box']['w'], 'The last word of a line is estimated wide rather than narrow.');
		$this->assertSame($words, OcrWords::normalise($words), 'The words are valid OCR words.');
	}//end testAScannedPagesWordsCarryTheirPlaceOnTheImage()

	public function testTheWordsLocateAFindingTheWayOcrWordsDo(): void {
		$words = (new PdfTextLayerWords())->words(self::page(self::ocrLayer()));

		$places = (new OcrWordLocator())->locate('123456782', $words);

		$this->assertCount(1, $places);
		$this->assertSame(1, $places[0]['page']);
		$this->assertEqualsWithDelta(0.28, $places[0]['box']['x'], 1e-9);
	}//end testTheWordsLocateAFindingTheWayOcrWordsDo()

	/**
	 * Tesseract can place a word at its second glyph: live, a BSN's leading 1 sat
	 * left of its word box and stayed readable after the burn.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-scans-ocr-text-layer-places-its-findings-on-the-page-image-req-ais-006
	 */
	public function testAWordsBoxReachesOneCharacterBeforeWhereTheLayerPutsIt(): void {
		$words = (new PdfTextLayerWords())->words(self::page(self::ocrLayer()));
		$layerX = 0.35;

		$this->assertLessThanOrEqual($layerX - 0.07 + 1e-9, $words[1]['box']['x'], 'A glyph up to one character left of the layer\'s start is covered.');
		$this->assertEqualsWithDelta($layerX, ($words[0]['box']['x'] + $words[0]['box']['w']), 1e-9, 'The word before ends where this one starts.');
	}//end testAWordsBoxReachesOneCharacterBeforeWhereTheLayerPutsIt()

	public function testALineWrittenAsOneRunIsSplitIntoWords(): void {
		$content = "q 100 0 0 100 0 0 cm /Im1 Do Q\nBT\n/F1 10 Tf\n1 0 0 1 10 50 Tm\n(BSN 123456782) Tj\nET\n";

		$words = (new PdfTextLayerWords())->words(self::page($content));

		$this->assertSame(['BSN', '123456782'], array_column($words, 'text'));
		$this->assertLessThan($words[1]['box']['x'], $words[0]['box']['x']);
		$this->assertCount(1, (new OcrWordLocator())->locate('123456782', $words));
	}//end testALineWrittenAsOneRunIsSplitIntoWords()

	public function testAPageWithoutAnImageIsNotAScan(): void {
		$this->assertSame([], (new PdfTextLayerWords())->words(self::page(self::ocrLayer(), 0)));
	}//end testAPageWithoutAnImageIsNotAScan()

	public function testAPageWithTwoImagesIsNotAScan(): void {
		$this->assertSame([], (new PdfTextLayerWords())->words(self::page(self::ocrLayer(), 2)));
	}//end testAPageWithTwoImagesIsNotAScan()

	public function testAnImageThatDoesNotCoverThePageIsNotAScan(): void {
		$this->assertSame([], (new PdfTextLayerWords())->words(self::page(self::ocrLayer('40 0 0 40 10 10'))), 'A logo is not a scan: its boxes would not be the page\'s.');
	}//end testAnImageThatDoesNotCoverThePageIsNotAScan()

	public function testBytesThatAreNoPdfHaveNoWords(): void {
		$this->assertSame([], (new PdfTextLayerWords())->words('not a pdf'));
	}//end testBytesThatAreNoPdfHaveNoWords()
	public function testAPageWithoutAUsableMediaBoxHasNoWords(): void {
		$this->assertSame([], (new PdfTextLayerWords())->words(self::page(self::ocrLayer(), 1, '/MediaBox [0 0 100] ')), 'three numbers are no box');
		$this->assertSame([], (new PdfTextLayerWords())->words(self::page(self::ocrLayer(), 1, '/MediaBox [0 0 0 100] ')), 'a page without width');
	}//end testAPageWithoutAUsableMediaBoxHasNoWords()

	public function testEmptyAndZeroSizedRunsAreLeftOutAndAFlatMatrixReadsAsUnscaled(): void {
		$content = "q 100 0 0 100 0 0 cm /Im1 Do Q\nBT\n3 Tr\n/F1 10 Tf\n1 0 0 1 10 70 Tm\n( ) Tj\n"
			. "/F1 0 Tf\n1 0 0 1 10 60 Tm\n(Tiny ) Tj\n"
			. "/F1 10 Tf\n1 0 0 0 10 50 Tm\n(BSN ) Tj\n25 0 Td\n(123456782 ) Tj\nET\n";

		$words = (new PdfTextLayerWords())->words(self::page($content));

		$this->assertSame(['BSN', '123456782'], array_column($words, 'text'));
		$this->assertEqualsWithDelta(0.135, $words[0]['box']['h'], 1e-9, 'a zero vertical scale is read as one');
	}//end testEmptyAndZeroSizedRunsAreLeftOutAndAFlatMatrixReadsAsUnscaled()

	/**
	 * A page the parser fails on while it is read has no words; the other pages still count.
	 *
	 * @return void
	 */
	public function testAPageThatFailsWhileReadHasNoWords(): void {
		$page = $this->createMock(originalClassName: Page::class);
		$page->method('getDetails')->willThrowException(new RuntimeException('broken page dictionary'));

		$scanPageWords = new ReflectionMethod(PdfTextLayerWords::class, 'scanPageWords');

		$this->assertSame(expected: [], actual: $scanPageWords->invoke(new PdfTextLayerWords(), $page, 1));
	}//end testAPageThatFailsWhileReadHasNoWords()
}//end class
