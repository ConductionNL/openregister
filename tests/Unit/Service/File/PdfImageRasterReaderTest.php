<?php

/**
 * Unit test for PdfImageRasterReader.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\PdfImageRasterReader;
use OCA\OpenRegister\Service\File\PdfImageUnreadableException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PdfImageRasterReader::class)]
#[UsesClass(PdfImageUnreadableException::class)]
class PdfImageRasterReaderTest extends TestCase {

	/**
	 * The reader under test.
	 *
	 * @var PdfImageRasterReader
	 */
	private PdfImageRasterReader $reader;

	protected function setUp(): void {
		$this->reader = new PdfImageRasterReader();
	}

	public function testRawRgbSamplesBecomeARasterOfTheDeclaredSize(): void {
		$image  = $this->image(body: PdfImageFixture::rawImage(colourSpace: '/DeviceRGB', components: 3, flate: false));
		$raster = $this->reader->decode(image: $image, size: [64, 64, 3]);

		self::assertSame(expected: 64, actual: imagesx($raster));
		self::assertSame(expected: 64, actual: imagesy($raster));
		$samples = (string) $image->get_stream(false);
		self::assertSame(
			expected: (ord($samples[0]) << 16) | (ord($samples[1]) << 8) | ord($samples[2]),
			actual: imagecolorat($raster, 0, 0)
		);
	}

	public function testFlateGraySamplesRepeatTheGreyInAllThreeChannels(): void {
		$image  = $this->image(body: PdfImageFixture::rawImage(colourSpace: '/DeviceGray', components: 1, flate: true));
		$raster = $this->reader->decode(image: $image, size: [64, 64, 1]);
		$first  = ord(substr((string) $image->get_stream(false), 0, 1));

		self::assertSame(expected: ($first << 16) | ($first << 8) | $first, actual: imagecolorat($raster, 0, 0));
	}

	public function testAJpegAndAnAscii85WrappedJpegBothDecode(): void {
		$plain   = $this->reader->decode(image: $this->image(body: PdfImageFixture::jpegImage()), size: [64, 64, 3]);
		$wrapped = $this->reader->decode(image: $this->image(body: PdfImageFixture::ascii85JpegImage()), size: [64, 64, 3]);

		self::assertSame(expected: 64, actual: imagesx($plain));
		self::assertSame(expected: imagecolorat($plain, 10, 10), actual: imagecolorat($wrapped, 10, 10));
	}

	public function testAJpegOfAnotherSizeThanDeclaredIsRefused(): void {
		$this->expectException(exception: PdfImageUnreadableException::class);

		$this->reader->decode(image: $this->image(body: PdfImageFixture::jpegImage()), size: [32, 32, 3]);
	}

	public function testSamplesThatDoNotFitTheSizeAreRefused(): void {
		$this->expectException(exception: PdfImageUnreadableException::class);
		$this->expectExceptionMessage(message: 'cannot be burned');

		$this->reader->decode(image: $this->image(body: PdfImageFixture::rawImage(flate: false)), size: [64, 64, 1]);
	}

	/**
	 * The one image of a one-page PDF built around an image body.
	 *
	 * @param string $body The image XObject body.
	 *
	 * @return \ddn\sapp\PDFObject The image object.
	 */
	private function image(string $body): \ddn\sapp\PDFObject {
		return PdfImageFixture::pageImages(PdfImageFixture::onePage(image: $body))['Im1'];
	}
}
