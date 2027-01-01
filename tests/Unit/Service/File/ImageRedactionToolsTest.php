<?php

/**
 * ImageRedactionTools bundles the redaction tools and builds its own OCR word locator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Kernel\Contracts\Files\ImageBurnerInterface;
use OCA\OpenRegister\Service\File\ImageRedactionTools;
use OCA\OpenRegister\Service\File\ImageRegionDetectorRegistry;
use OCA\OpenRegister\Service\File\OcrWordLocator;
use OCA\OpenRegister\Service\File\PdfTextLayerWords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundle keeps the tools it is given, and locates values and reads text layers with tools of its own.
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\File\ImageRedactionTools::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OcrWordLocator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\PdfTextLayerWords::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OcrWordLocator::class)]
class ImageRedactionToolsTest extends TestCase {

	/**
	 * The bundle keeps its detectors and burner, and the optional readers and burner default to none.
	 *
	 * @return void
	 */
	public function testTheBundleKeepsItsTools(): void {
		$detectors = $this->createMock(type: ImageRegionDetectorRegistry::class);
		$burner    = $this->createMock(type: ImageBurnerInterface::class);

		$tools = new ImageRedactionTools(detectors: $detectors, burner: $burner);

		$this->assertSame(expected: $detectors, actual: $tools->detectors);
		$this->assertSame(expected: $burner, actual: $tools->burner);
		$this->assertNull(actual: $tools->media);
		$this->assertNull(actual: $tools->pdfImages);
	}//end testTheBundleKeepsItsTools()

	/**
	 * The bundle builds its own text-layer reader, which finds no words in bytes that are no PDF.
	 *
	 * @return void
	 */
	public function testTheBundleReadsTextLayersWithItsOwnReader(): void {
		$tools = new ImageRedactionTools(
			detectors: $this->createMock(type: ImageRegionDetectorRegistry::class),
			burner: $this->createMock(type: ImageBurnerInterface::class)
		);

		$this->assertInstanceOf(expected: PdfTextLayerWords::class, actual: $tools->textLayer);
		$this->assertSame(expected: [], actual: $tools->textLayer->words(bytes: 'not a pdf'));
	}//end testTheBundleReadsTextLayersWithItsOwnReader()

	/**
	 * The bundle's own locator finds a value among OCR words.
	 *
	 * @return void
	 */
	public function testTheBundleLocatesWithItsOwnLocator(): void {
		$tools = new ImageRedactionTools(
			detectors: $this->createMock(type: ImageRegionDetectorRegistry::class),
			burner: $this->createMock(type: ImageBurnerInterface::class)
		);

		$this->assertInstanceOf(expected: OcrWordLocator::class, actual: $tools->locator);
		$this->assertEquals(
			expected: (new OcrWordLocator())->locate('123456782', self::words()),
			actual: $tools->locator->locate('123456782', self::words())
		);
		$this->assertCount(expectedCount: 1, haystack: $tools->locator->locate('123456782', self::words()));
	}//end testTheBundleLocatesWithItsOwnLocator()

	/**
	 * OCR words carrying one BSN.
	 *
	 * @return list<array{text: string, page: int, box: array{x: float, y: float, w: float, h: float}}> The words.
	 */
	private static function words(): array {
		return [
			['text' => 'BSN', 'page' => 1, 'box' => ['x' => 0.03, 'y' => 0.40, 'w' => 0.20, 'h' => 0.10]],
			['text' => '123456782', 'page' => 1, 'box' => ['x' => 0.28, 'y' => 0.40, 'w' => 0.30, 'h' => 0.10]],
		];
	}//end words()
}//end class
