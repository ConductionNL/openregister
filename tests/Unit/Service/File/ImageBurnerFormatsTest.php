<?php

/**
 * ImageBurner: an unsupported type, a palette PNG and a WebP.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\FileRegions;
use OCA\OpenRegister\Service\File\ImageBurner;
use OCA\OpenRegister\Service\File\ImageRegion;
use OCA\OpenRegister\Service\File\RegionFinding;
use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Service\File\TypedImage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\File\ImageBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRegionNotBurnableException::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRegion::class)]
class ImageBurnerFormatsTest extends TestCase {

	/**
	 * A GIF is refused, naming the file and the type.
	 *
	 * @return void
	 */
	public function testAnUnsupportedTypeIsRefused(): void {
		try {
			(new ImageBurner())->burn(new TypedImage('GIF89a', 'image/gif'), new FileRegions([['x' => 0, 'y' => 0, 'width' => 1, 'height' => 1]], 'scan.gif'));
			$this->fail('A GIF was burned');
		} catch (ImageRegionNotBurnableException $refused) {
			$this->assertStringContainsString('scan.gif', $refused->getMessage());
			$this->assertStringContainsString('image/gif images cannot be burned on this instance.', $refused->getMessage());
		}
	}//end testAnUnsupportedTypeIsRefused()
	/**
	 * A palette PNG is burned in true colour, so the black fill is exact.
	 *
	 * @return void
	 */
	public function testAPalettePngIsBurnedInTrueColour(): void {
		$image = imagecreate(10, 10);
		imagecolorallocate($image, 255, 255, 255);
		ob_start();
		imagepng($image);
		$bytes = (string) ob_get_clean();

		$burned = (new ImageBurner())->burn(new TypedImage($bytes, 'image/png'), new FileRegions([new ImageRegion(page: null, box: ['x' => 0.0, 'y' => 0.0, 'w' => 0.5, 'h' => 0.5], entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'))], 'p.png'));

		$result = imagecreatefromstring($burned);
		$this->assertSame(0x000000, imagecolorat($result, 1, 1) & 0xFFFFFF);
		$this->assertSame(0xFFFFFF, imagecolorat($result, 8, 8) & 0xFFFFFF);
	}//end testAPalettePngIsBurnedInTrueColour()

	/**
	 * A standalone image has only a first page: a region on page 1 is burned, a region on page 2 is refused.
	 *
	 * @return void
	 */
	public function testAStandaloneImageHasOnlyAFirstPage(): void {
		$image = imagecreatetruecolor(10, 10);
		imagefill($image, 0, 0, 0xFFFFFF);
		ob_start();
		imagepng($image);
		$bytes = (string) ob_get_clean();
		$box   = ['x' => 0.0, 'y' => 0.0, 'w' => 0.5, 'h' => 0.5];

		$burned = (new ImageBurner())->burn(new TypedImage($bytes, 'image/png'), new FileRegions([new ImageRegion(page: 1, box: $box, entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'))], 'p.png'));
		$this->assertSame(0x000000, imagecolorat(imagecreatefromstring($burned), 1, 1) & 0xFFFFFF);

		try {
			(new ImageBurner())->burn(new TypedImage($bytes, 'image/png'), new FileRegions([new ImageRegion(page: 2, box: $box, entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'))], 'p.png'));
			$this->fail('A region on page 2 of a standalone image was burned');
		} catch (ImageRegionNotBurnableException $refused) {
			$this->assertStringContainsString('a standalone image has no such page.', $refused->getMessage());
		}
	}//end testAStandaloneImageHasOnlyAFirstPage()

	/**
	 * A WebP image comes back as WebP.
	 *
	 * @return void
	 */
	public function testAWebpIsWrittenBackAsWebp(): void {
		$image = imagecreatetruecolor(10, 10);
		imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
		ob_start();
		imagewebp($image, null, 100);
		$bytes = (string) ob_get_clean();

		$burned = (new ImageBurner())->burn(new TypedImage($bytes, 'image/webp'), new FileRegions([new ImageRegion(page: 1, box: ['x' => 0.0, 'y' => 0.0, 'w' => 0.5, 'h' => 0.5], entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'))], 'p.webp'));

		$this->assertSame('RIFF', substr($burned, 0, 4));
		$this->assertSame('WEBP', substr($burned, 8, 4));
	}//end testAWebpIsWrittenBackAsWebp()
}//end class
