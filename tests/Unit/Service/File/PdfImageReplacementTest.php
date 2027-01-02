<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\FileRegions;
use OCA\OpenRegister\Service\File\ImageBurner;
use OCA\OpenRegister\Service\File\ImageRegion;
use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Service\File\PdfImageDecoder;
use OCA\OpenRegister\Service\File\PdfImageDocumentCodec;
use OCA\OpenRegister\Service\File\PdfImageReplacement;
use OCA\OpenRegister\Service\File\TypedImage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * One image XObject is burned and replaced in its own colour space, under its own object id.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
#[CoversClass(PdfImageReplacement::class)]
#[UsesClass(PdfImageDocumentCodec::class)]
#[UsesClass(PdfImageDecoder::class)]
#[UsesClass(ImageBurner::class)]
#[UsesClass(ImageRegion::class)]
#[UsesClass(ImageRegionNotBurnableException::class)]
#[UsesClass(FileRegions::class)]
#[UsesClass(TypedImage::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard::class)]
final class PdfImageReplacementTest extends TestCase {

	private static function region(): ImageRegion {
		return new ImageRegion(null, ['x' => 0.5, 'y' => 0.5, 'w' => 0.25, 'h' => 0.25], 'PERSON', 0.9, 'ocr-text');
	}//end region()

	private static function decoder(string $image): PdfImageDecoder {
		return (new PdfImageDocumentCodec())->load(PdfImageFixture::onePage($image), 'scan.pdf');
	}//end decoder()

	public function testAGreyImageIsReplacedUnderItsOwnIdWithTheRegionFilled(): void {
		$pdf      = self::decoder(PdfImageFixture::rawImage('/DeviceGray', 1, true, ' /Decode [1 0] /Interpolate true'));
		$original = $pdf->pageImage(1);

		$replacement = (new PdfImageReplacement(new ImageBurner()))->burnedImage($pdf, $original, [self::region()]);

		$this->assertSame($original->get_oid(), $replacement->get_oid());
		$this->assertSame('/DeviceGray', trim((string)$replacement['ColorSpace']));
		$this->assertSame('/FlateDecode', trim((string)$replacement['Filter']));
		$this->assertSame('8', trim((string)$replacement['BitsPerComponent']));
		$this->assertSame('64', trim((string)$replacement['Width']));
		$this->assertTrue(isset($replacement['Decode']), 'The decode array is kept.');
		$this->assertTrue(isset($replacement['Interpolate']), 'The rendering hint is kept.');
		$this->assertFalse(isset($replacement['SMask']), 'A key the original does not have is not added.');

		$stream = (string)$replacement->get_stream(true);
		$this->assertSame(strlen($stream), (int)trim((string)$replacement['Length']));
		$samples = (string)gzuncompress($stream);
		$this->assertSame(64 * 64, strlen($samples), 'One sample per pixel for grey.');
		$this->assertSame(["\0"], PdfImageFixture::pixels($samples, 1, [32, 32, 47, 47]), 'The region is one opaque fill.');
		$this->assertNotContains("\0", PdfImageFixture::pixels($samples, 1, [50, 0, 63, 20]), 'Outside the region nothing is filled.');
	}//end testAGreyImageIsReplacedUnderItsOwnIdWithTheRegionFilled()

	public function testAnRgbImageKeepsThreeSamplesPerPixel(): void {
		$pdf = self::decoder(PdfImageFixture::jpegImage());

		$replacement = (new PdfImageReplacement(new ImageBurner()))->burnedImage($pdf, $pdf->pageImage(1), [self::region()]);

		$samples = (string)gzuncompress((string)$replacement->get_stream(true));
		$this->assertSame(64 * 64 * 3, strlen($samples));
		$this->assertSame('/DeviceRGB', trim((string)$replacement['ColorSpace']));
		$this->assertSame(["\0\0\0"], PdfImageFixture::pixels($samples, 3, [32, 32, 47, 47]));
	}//end testAnRgbImageKeepsThreeSamplesPerPixel()

	public function testARasterIsEncodedAsPng(): void {
		$png = (new PdfImageReplacement(new ImageBurner()))->png(PdfImageFixture::raster());

		$this->assertSame("\x89PNG", substr($png, 0, 4));
		$image = imagecreatefromstring($png);
		$this->assertSame([64, 64], [imagesx($image), imagesy($image)]);
	}//end testARasterIsEncodedAsPng()
}//end class
