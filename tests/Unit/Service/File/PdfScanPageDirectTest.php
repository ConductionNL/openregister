<?php

/**
 * Whether a PDF page is a scan, called directly.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-scans-ocr-text-layer-places-its-findings-on-the-page-image-req-ais-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\PdfScanPage;
use PHPUnit\Framework\TestCase;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\PDFObject;

/**
 * A scan is a page with exactly one image, drawn over the whole MediaBox (within 2%) without skew.
 */
class PdfScanPageDirectTest extends TestCase {

	/**
	 * An A4 MediaBox: left, bottom, width, height.
	 */
	private const A4 = [0.0, 0.0, 595.0, 842.0];

	/**
	 * A page with these XObject subtypes and these drawing commands.
	 *
	 * @param list<string> $subtypes The XObjects' subtypes.
	 * @param list<array{o: string, c: mixed}> $commands The page's data commands.
	 *
	 * @return Page
	 */
	private function page(array $subtypes, array $commands): Page {
		$xobjects = array_map(
			function (string $subtype): PDFObject {
				$xobject = $this->createMock(PDFObject::class);
				$xobject->method('get')->with('Subtype')->willReturn($subtype);
				return $xobject;
			},
			$subtypes
		);

		$page = $this->createMock(Page::class);
		$page->method('getXObjects')->willReturn($xobjects);
		$page->method('getDataCommands')->willReturn($commands);
		return $page;
	}//end page()

	/**
	 * One image placed over the whole page is a scan; small offsets within the tolerance still count.
	 *
	 * @return void
	 */
	public function testOneImageOverTheWholePageIsAScan(): void {
		$scan = new PdfScanPage();

		$this->assertTrue($scan->isScan(page: $this->page(['Image'], [['o' => 'q', 'c' => ''], ['o' => 'cm', 'c' => '595 0 0 842 0 0']]), size: self::A4));
		$this->assertTrue($scan->isScan(page: $this->page(['Image', 'Form'], [['o' => 'cm', 'c' => ' 590 0 0 838 5 4 ']]), size: self::A4));
	}//end testOneImageOverTheWholePageIsAScan()

	/**
	 * No image, or two images, is no scan, whatever is drawn.
	 *
	 * @return void
	 */
	public function testNoOrSeveralImagesIsNoScan(): void {
		$scan = new PdfScanPage();
		$cover = [['o' => 'cm', 'c' => '595 0 0 842 0 0']];

		$this->assertFalse($scan->isScan(page: $this->page([], $cover), size: self::A4));
		$this->assertFalse($scan->isScan(page: $this->page(['Form'], $cover), size: self::A4));
		$this->assertFalse($scan->isScan(page: $this->page(['Image', 'Image'], $cover), size: self::A4));
	}//end testNoOrSeveralImagesIsNoScan()

	/**
	 * An image that is skewed, too small, shifted, or placed by anything but six numbers is no scan.
	 *
	 * @return void
	 */
	public function testAnImageNotCoveringThePageIsNoScan(): void {
		$scan = new PdfScanPage();

		foreach ([
			'skewed' => '595 0.5 0 842 0 0',
			'skewed the other way' => '595 0 0.5 842 0 0',
			'narrow' => '500 0 0 842 0 0',
			'short' => '595 0 0 700 0 0',
			'shifted right' => '595 0 0 842 40 0',
			'shifted up' => '595 0 0 842 0 40',
			'five numbers' => '595 0 0 842 0',
		] as $label => $operands) {
			$this->assertFalse($scan->isScan(page: $this->page(['Image'], [['o' => 'cm', 'c' => $operands]]), size: self::A4), $label);
		}

		$this->assertFalse($scan->isScan(page: $this->page(['Image'], [['o' => 'cm', 'c' => ['595', '0']]]), size: self::A4), 'operands that are no string');
		$this->assertFalse($scan->isScan(page: $this->page(['Image'], [['o' => 'Do', 'c' => '595 0 0 842 0 0']]), size: self::A4), 'no cm command');
		$this->assertFalse($scan->isScan(page: $this->page(['Image'], [['o' => 'Tm', 'c' => '595 0 0 842 0 0']]), size: self::A4), 'the same numbers under another operator');
	}//end testAnImageNotCoveringThePageIsNoScan()

	/**
	 * One image listed twice among the XObjects is still one image.
	 *
	 * @return void
	 */
	public function testOneImageListedTwiceIsStillOneImage(): void {
		$image = $this->createMock(PDFObject::class);
		$image->method('get')->with('Subtype')->willReturn('Image');

		$page = $this->createMock(Page::class);
		$page->method('getXObjects')->willReturn([$image, $image]);
		$page->method('getDataCommands')->willReturn([['o' => 'cm', 'c' => '595 0 0 842 0 0']]);

		$this->assertTrue((new PdfScanPage())->isScan(page: $page, size: self::A4));
	}//end testOneImageListedTwiceIsStillOneImage()

	/**
	 * The MediaBox need not start at the origin.
	 *
	 * @return void
	 */
	public function testTheMediaBoxOriginIsHonoured(): void {
		$scan = new PdfScanPage();
		$box = [10.0, 20.0, 595.0, 842.0];

		$this->assertTrue($scan->isScan(page: $this->page(['Image'], [['o' => 'cm', 'c' => '595 0 0 842 10 20']]), size: $box));
		$this->assertFalse($scan->isScan(page: $this->page(['Image'], [['o' => 'cm', 'c' => '595 0 0 842 0 0']]), size: $box));
	}//end testTheMediaBoxOriginIsHonoured()
}//end class
