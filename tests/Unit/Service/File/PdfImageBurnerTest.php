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
use OCA\OpenRegister\Service\File\RegionFinding;
use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Service\File\PdfImageBurner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The page images of a PDF are burned in place, in their own colour space.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
#[CoversClass(PdfImageBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfImageDocumentCodec::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfImageReplacement::class)]
#[UsesClass(ImageBurner::class)]
#[UsesClass(ImageRegion::class)]
#[UsesClass(ImageRegionNotBurnableException::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\PdfImageDecoder::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfImageUnreadableException::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\Ascii85Decoder::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfPageBlanker::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard::class)]
#[UsesClass(FileRegions::class)]
final class PdfImageBurnerTest extends TestCase {

	private static function region(?int $page = 1, float $x = 0.0, float $y = 0.0): ImageRegion {
		return new ImageRegion(page: $page, box: ['x' => $x, 'y' => $y, 'w' => 0.25, 'h' => 0.25], entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'));
	}//end region()

	private static function burn(string $pdf, array $regions): string {
		return (new PdfImageBurner(new ImageBurner()))->burn($pdf, new FileRegions($regions, 'scan.pdf'));
	}//end burn()

	private static function refusal(string $pdf, array $regions): string {
		try {
			self::burn($pdf, $regions);
		} catch (ImageRegionNotBurnableException $e) {
			return $e->getMessage();
		}

		self::fail('The burn must be refused.');
	}//end refusal()

	public function testOnlyAPdfIsHandled(): void {
		$this->assertTrue(PdfImageBurner::handles('application/pdf'));
		$this->assertFalse(PdfImageBurner::handles('image/png'));
	}//end testOnlyAPdfIsHandled()

	public function testThePageImageIsReadAsPngOfTheImageItself(): void {
		$pdf   = PdfImageFixture::onePage(PdfImageFixture::rawImage('/DeviceGray', 1));
		$pages = (new PdfImageBurner(new ImageBurner()))->pageImages($pdf, 'scan.pdf');

		$this->assertSame([], $pages['skipped']);
		$png = imagecreatefromstring($pages['images'][1]);
		$this->assertSame([PdfImageFixture::SIZE, PdfImageFixture::SIZE], [imagesx($png), imagesy($png)]);
	}//end testThePageImageIsReadAsPngOfTheImageItself()

	public function testAPageWithoutAnImageIsSkippedWithItsReason(): void {
		$pdf = PdfImageFixture::pdf(
			[
				'<< /Type /Catalog /Pages 2 0 R >>',
				'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
				'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] /Contents 4 0 R >>',
				PdfImageFixture::stream('', 'q Q'),
			]
		);

		$pages = (new PdfImageBurner(new ImageBurner()))->pageImages($pdf, 'text.pdf');

		$this->assertSame([], $pages['images']);
		$this->assertSame([1 => 'page 1 holds 0 images, so the region\'s box addresses no single image.'], $pages['skipped']);
	}//end testAPageWithoutAnImageIsSkippedWithItsReason()

	public function testAJpegPageImageIsReplacedByAFlateRasterWithTheRegionFilled(): void {
		$source = PdfImageFixture::onePage(PdfImageFixture::jpegImage());

		$out = self::burn($source, [self::region(x: 0.5, y: 0.5)]);

		$this->assertStringNotContainsString(PdfImageFixture::jpeg(), $out, 'The original JPEG stream is absent from the output.');
		$image = PdfImageFixture::pageImages($out)['Im1'];
		$this->assertSame('/FlateDecode', trim((string)$image['Filter']));
		$this->assertSame('/DeviceRGB', trim((string)$image['ColorSpace']));
		$samples = (string)$image->get_stream(false);
		$this->assertSame(64 * 64 * 3, strlen($samples));
		$this->assertSame(["\0\0\0"], PdfImageFixture::pixels($samples, 3, [32, 32, 47, 47]), 'The region is one opaque fill.');
		$this->assertNotContains("\0\0\0", PdfImageFixture::pixels($samples, 3, [50, 0, 63, 20]), 'Outside the region nothing is filled.');
	}//end testAJpegPageImageIsReplacedByAFlateRasterWithTheRegionFilled()

	public function testAnAscii85WrappedJpegIsReadAndBurned(): void {
		$source = PdfImageFixture::onePage(PdfImageFixture::ascii85JpegImage());

		$pages = (new PdfImageBurner(new ImageBurner()))->pageImages($source, 'reportlab.pdf');
		$this->assertSame([], $pages['skipped'], 'An ASCII85 + DCT image reaches the detectors.');

		$out = self::burn($source, [self::region(x: 0.5, y: 0.5)]);
		$this->assertStringNotContainsString(substr(PdfImageFixture::ascii85(PdfImageFixture::jpeg()), 0, 200), $out, 'The original encoded JPEG is absent from the output.');
		$image = PdfImageFixture::pageImages($out)['Im1'];
		$this->assertSame('/FlateDecode', trim((string)$image['Filter']));
		$samples = (string)$image->get_stream(false);
		$this->assertSame(["\0\0\0"], PdfImageFixture::pixels($samples, 3, [32, 32, 47, 47]), 'The region is one opaque fill.');
	}//end testAnAscii85WrappedJpegIsReadAndBurned()

	public function testAscii85DecodesTheReferenceForms(): void {
		$this->assertSame('Man ', (new \OCA\OpenRegister\Service\File\Ascii85Decoder())->decode('9jqo^'));
		$this->assertSame('Man ', (new \OCA\OpenRegister\Service\File\Ascii85Decoder())->decode("<~9jq\no^~>"));
		$this->assertSame("\0\0\0\0Man", (new \OCA\OpenRegister\Service\File\Ascii85Decoder())->decode('z9jqo~>'));
		$bytes = random_bytes(1001);
		$this->assertSame($bytes, (new \OCA\OpenRegister\Service\File\Ascii85Decoder())->decode(PdfImageFixture::ascii85($bytes)));
		$this->assertNull((new \OCA\OpenRegister\Service\File\Ascii85Decoder())->decode('9jq{o'));
		$this->assertNull((new \OCA\OpenRegister\Service\File\Ascii85Decoder())->decode('9jqo^9'));
	}//end testAscii85DecodesTheReferenceForms()

	public function testAGrayFlateImageStaysGrayAndKeepsItsOtherPixels(): void {
		$source = PdfImageFixture::onePage(PdfImageFixture::rawImage('/DeviceGray', 1));

		$out = self::burn($source, [self::region()]);

		$image = PdfImageFixture::pageImages($out)['Im1'];
		$this->assertSame('/DeviceGray', trim((string)$image['ColorSpace']));
		$samples = (string)$image->get_stream(false);
		$this->assertSame(["\0"], PdfImageFixture::pixels($samples, 1, [0, 0, 15, 15]));
		$this->assertSame(substr(PdfImageFixture::samples(1), (40 * 64), 64), substr($samples, (40 * 64), 64), 'A row outside the region is unchanged.');
	}//end testAGrayFlateImageStaysGrayAndKeepsItsOtherPixels()

	public function testAnUnfilteredRgbImageIsBurned(): void {
		$out = self::burn(PdfImageFixture::onePage(PdfImageFixture::rawImage('/DeviceRGB', 3, false)), [self::region()]);

		$samples = (string)PdfImageFixture::pageImages($out)['Im1']->get_stream(false);
		$this->assertSame(["\0\0\0"], PdfImageFixture::pixels($samples, 3, [0, 0, 15, 15]));
	}//end testAnUnfilteredRgbImageIsBurned()

	public function testAnIccBasedImageIsReadThroughItsProfileComponentCount(): void {
		$profile = PdfImageFixture::stream('/N 3', 'profile');
		$source = PdfImageFixture::onePage(PdfImageFixture::rawImage('[/ICCBased 6 0 R]', 3), null, [$profile]);

		$out = self::burn($source, [self::region()]);

		$image = PdfImageFixture::pageImages($out)['Im1'];
		$this->assertStringContainsString('/ICCBased', (string)$image['ColorSpace'], 'The colour space is kept.');
		$this->assertSame(["\0\0\0"], PdfImageFixture::pixels((string)$image->get_stream(false), 3, [0, 0, 15, 15]));
	}//end testAnIccBasedImageIsReadThroughItsProfileComponentCount()

	/**
	 * A colour space written as an indirect reference (`/ColorSpace 7 0 R` holding `[/ICCBased 6 0 R]`) is read through it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function testAnIndirectIccColourSpaceIsReadThroughItsObject(): void {
		$extra = [PdfImageFixture::stream('/N 3', 'profile'), '[/ICCBased 6 0 R]'];
		$source = PdfImageFixture::onePage(PdfImageFixture::rawImage('7 0 R', 3), null, $extra);

		$pages = (new PdfImageBurner(new ImageBurner()))->pageImages($source, 'producer.pdf');
		$this->assertSame([], $pages['skipped'], 'The page image is handed to the detectors.');
		$this->assertArrayHasKey(1, $pages['images']);

		$image = PdfImageFixture::pageImages(self::burn($source, [self::region()]))['Im1'];
		$this->assertSame(["\0\0\0"], PdfImageFixture::pixels((string)$image->get_stream(false), 3, [0, 0, 15, 15]));
	}//end testAnIndirectIccColourSpaceIsReadThroughItsObject()

	public function testAnIndirectDeviceGrayColourSpaceIsReadThroughItsObject(): void {
		$source = PdfImageFixture::onePage(PdfImageFixture::rawImage('6 0 R', 1), null, ['/DeviceGray']);

		$image = PdfImageFixture::pageImages(self::burn($source, [self::region()]))['Im1'];
		$this->assertSame(["\0"], PdfImageFixture::pixels((string)$image->get_stream(false), 1, [0, 0, 15, 15]));
	}//end testAnIndirectDeviceGrayColourSpaceIsReadThroughItsObject()

	public function testAnIndirectColourSpaceToAMissingObjectIsStillRefused(): void {
		$this->expectException(ImageRegionNotBurnableException::class);
		self::burn(PdfImageFixture::onePage(PdfImageFixture::rawImage('9 0 R', 3)), [self::region()]);
	}//end testAnIndirectColourSpaceToAMissingObjectIsStillRefused()

	public function testTheImageMetadataStreamIsNotCarriedOver(): void {
		$metadata = PdfImageFixture::stream('/Type /Metadata /Subtype /XML', '<x:xmpmeta>Jan Jansen</x:xmpmeta>');
		$source = PdfImageFixture::onePage(PdfImageFixture::rawImage(more: ' /Metadata 6 0 R'), null, [$metadata]);

		$out = self::burn($source, [self::region()]);

		$this->assertStringNotContainsString('Jan Jansen', $out, 'The burned image no longer refers to its XMP, so the full save drops it.');
	}//end testTheImageMetadataStreamIsNotCarriedOver()

	public function testNoAnnotationIsAdded(): void {
		$out = self::burn(PdfImageFixture::onePage(PdfImageFixture::jpegImage()), [self::region()]);

		$this->assertStringNotContainsString('/Annot', $out);
	}//end testNoAnnotationIsAdded()

	public function testResourcesInheritedFromThePageTreeAreFound(): void {
		$source = PdfImageFixture::pdf([
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [3 0 R] /Count 1 /Resources << /XObject << /Im1 5 0 R >> >> >>',
			'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] /Contents 4 0 R >>',
			PdfImageFixture::stream('', 'q 100 0 0 100 0 0 cm /Im1 Do Q'),
			PdfImageFixture::rawImage(),
		]);

		$out = self::burn($source, [self::region()]);

		$this->assertStringNotContainsString((string)gzcompress(PdfImageFixture::samples(3)), $out);
	}//end testResourcesInheritedFromThePageTreeAreFound()

	public function testARegionOnAPageThePdfDoesNotHaveIsRefused(): void {
		$message = self::refusal(PdfImageFixture::onePage(PdfImageFixture::jpegImage()), [self::region(page: 2)]);

		$this->assertStringContainsString('the PDF has 1 pages', $message);
	}//end testARegionOnAPageThePdfDoesNotHaveIsRefused()

	public function testARegionWithoutAPageIsRefused(): void {
		$this->assertStringContainsString('addresses none of them', self::refusal(PdfImageFixture::onePage(PdfImageFixture::jpegImage()), [self::region(page: null)]));
	}//end testARegionWithoutAPageIsRefused()

	public function testAPageWithTwoImagesIsRefusedRatherThanGuessed(): void {
		$source = PdfImageFixture::pdf([
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] /Resources << /XObject << /Im1 5 0 R /Im2 6 0 R >> >> /Contents 4 0 R >>',
			PdfImageFixture::stream('', 'q 50 0 0 50 0 0 cm /Im1 Do Q q 50 0 0 50 50 50 cm /Im2 Do Q'),
			PdfImageFixture::jpegImage(),
			PdfImageFixture::rawImage(),
		]);

		$this->assertStringContainsString('page 1 holds 2 images', self::refusal($source, [self::region()]));
	}//end testAPageWithTwoImagesIsRefusedRatherThanGuessed()

	/**
	 * A page holding two images is listed as skipped with the number it holds,
	 * and no image of it reaches a detector.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#scenario-a-page-with-several-images-is-skipped-with-its-reason
	 */
	public function testAPageWithTwoImagesIsSkippedWithItsCount(): void {
		$source = PdfImageFixture::pdf([
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] /Resources << /XObject << /Im1 5 0 R /Im2 6 0 R >> >> /Contents 4 0 R >>',
			PdfImageFixture::stream('', 'q 50 0 0 50 0 0 cm /Im1 Do Q q 50 0 0 50 50 50 cm /Im2 Do Q'),
			PdfImageFixture::jpegImage(),
			PdfImageFixture::rawImage(),
		]);

		$pages = (new PdfImageBurner(new ImageBurner()))->pageImages($source, 'two.pdf');

		$this->assertSame([], $pages['images']);
		$this->assertSame([1 => 'page 1 holds 2 images, so the region\'s box addresses no single image.'], $pages['skipped']);
	}//end testAPageWithTwoImagesIsSkippedWithItsCount()

	public function testAPageWithoutAnImageIsRefused(): void {
		$source = PdfImageFixture::pdf([
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] /Contents 4 0 R >>',
			PdfImageFixture::stream('', 'BT ET'),
		]);

		$this->assertStringContainsString('page 1 holds 0 images', self::refusal($source, [self::region()]));
	}//end testAPageWithoutAnImageIsRefused()

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function unburnable(): array {
		return [
			'cmyk' => [PdfImageFixture::rawImage('/DeviceCMYK', 4), 'colour space /DeviceCMYK'],
			'stencil mask' => [PdfImageFixture::rawImage(more: ' /ImageMask true'), 'stencil mask'],
			'jpeg 2000' => [
				PdfImageFixture::stream('/Type /XObject /Subtype /Image /Width 64 /Height 64 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /JPXDecode', 'jpx'),
				'encoding JPXDecode',
			],
			'samples that do not fill the image' => [
				PdfImageFixture::stream('/Type /XObject /Subtype /Image /Width 64 /Height 64 /ColorSpace /DeviceRGB /BitsPerComponent 8', 'short'),
				'encoding none',
			],
			'ASCII85 that does not decode' => [
				PdfImageFixture::stream('/Type /XObject /Subtype /Image /Width 64 /Height 64 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter [/ASCII85Decode /DCTDecode]', 'not{ascii85~>'),
				'ASCII85 encoding does not decode',
			],
			'a JPEG that does not decode' => [
				PdfImageFixture::stream('/Type /XObject /Subtype /Image /Width 64 /Height 64 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode', 'not a jpeg'),
				'does not decode',
			],
		];
	}//end unburnable()

	#[DataProvider('unburnable')]
	public function testAnImageThatCannotBeWrittenBackIsRefused(string $image, string $reason): void {
		$this->assertStringContainsString($reason, self::refusal(PdfImageFixture::onePage($image), [self::region()]));
	}//end testAnImageThatCannotBeWrittenBackIsRefused()

	public function testACorruptPdfIsRefused(): void {
		$this->assertStringContainsString('corrupt or encrypted', self::refusal('not a pdf', [self::region()]));
		$this->assertStringContainsString('corrupt or encrypted', self::refusal('', [self::region()]));
	}//end testACorruptPdfIsRefused()

	public function testARefusalNamesTheFileAndTheRegionToBlame(): void {
		$stencil = PdfImageFixture::onePage(PdfImageFixture::rawImage(more: ' /ImageMask true'));
		$this->assertSame(
			'scan.pdf could not be redacted (region PERSON on page 1 at x=0.0000 y=0.0000 w=0.2500 h=0.2500): '
			. 'the image is a stencil mask. No anonymised copy was written.',
			self::refusal($stencil, [self::region()])
		);

		$noImage = PdfImageFixture::pdf([
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] /Contents 4 0 R >>',
			PdfImageFixture::stream('', 'BT ET'),
		]);
		$this->assertSame(
			'scan.pdf could not be redacted (region PERSON on page 1 at x=0.0000 y=0.0000 w=0.2500 h=0.2500): '
			. 'page 1 holds 0 images, so the region\'s box addresses no single image. No anonymised copy was written.',
			self::refusal($noImage, [self::region()])
		);
	}//end testARefusalNamesTheFileAndTheRegionToBlame()

	public function testAPageImagesSkipKeepsTheBareReason(): void {
		$pages = (new PdfImageBurner(new ImageBurner()))->pageImages(
			PdfImageFixture::onePage(PdfImageFixture::rawImage('/DeviceCMYK', 4)),
			'scan.pdf'
		);

		$this->assertSame([], $pages['images']);
		$this->assertSame([1 => 'the image\'s colour space /DeviceCMYK at 8 bits per component cannot be burned.'], $pages['skipped']);
	}//end testAPageImagesSkipKeepsTheBareReason()
}//end class
