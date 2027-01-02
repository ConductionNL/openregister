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
 * How PdfImageBurner resolves what a page points at: an XObject dictionary held
 * in its own object, an image reference to an object the file lacks, an XObject
 * without a Subtype, ICC colour spaces it cannot count, and the image fields a
 * burned replacement keeps.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
#[CoversClass(PdfImageBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfImageDocumentCodec::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfImageReplacement::class)]
#[UsesClass(ImageBurner::class)]
#[UsesClass(ImageRegion::class)]
#[UsesClass(ImageRegionNotBurnableException::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfPageBlanker::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\File\PdfImageDecoder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\PdfImageUnreadableException::class)]
#[UsesClass(FileRegions::class)]
final class PdfImageBurnerResolutionTest extends TestCase {

	private static function region(): ImageRegion {
		return new ImageRegion(page: 1, box: ['x' => 0.0, 'y' => 0.0, 'w' => 0.25, 'h' => 0.25], entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'));
	}//end region()

	private static function burn(string $pdf): string {
		return (new PdfImageBurner(new ImageBurner()))->burn($pdf, new FileRegions([self::region()], 'scan.pdf'));
	}//end burn()

	/**
	 * A one-page PDF whose page Resources entry is given.
	 *
	 * @param string       $resources The Resources value.
	 * @param string       $image     Object 5.
	 * @param list<string> $extra     Objects from 6.
	 *
	 * @return string The PDF.
	 */
	private static function page(string $resources, string $image, array $extra = []): string {
		return PdfImageFixture::pdf(
			array_merge(
				[
					'<< /Type /Catalog /Pages 2 0 R >>',
					'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
					'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] /Resources ' . $resources . ' /Contents 4 0 R >>',
					PdfImageFixture::stream('', 'q 100 0 0 100 0 0 cm /Im1 Do Q'),
					$image,
				],
				$extra
			)
		);
	}//end page()

	public function testAnXObjectDictionaryInItsOwnObjectIsFollowed(): void {
		$source = self::page('<< /XObject 6 0 R >>', PdfImageFixture::rawImage(), ['<< /Im1 5 0 R >>']);

		$out = self::burn($source);

		$this->assertStringNotContainsString((string)gzcompress(PdfImageFixture::samples(3)), $out, 'The image behind the indirect dictionary is burned.');
	}//end testAnXObjectDictionaryInItsOwnObjectIsFollowed()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function imageless(): array {
		return [
			'an image reference to an object the file lacks' => [self::page('<< /XObject << /Im1 9 0 R >> >>', PdfImageFixture::rawImage())],
			'an XObject without a Subtype' => [
				self::page('<< /XObject << /Im1 5 0 R >> >>', PdfImageFixture::stream('/Type /XObject /Width 64 /Height 64', 'x')),
			],
			'an XObject dictionary reference to an object the file lacks' => [self::page('<< /XObject 9 0 R >>', PdfImageFixture::rawImage())],
		];
	}//end imageless()

	#[DataProvider('imageless')]
	public function testAPageWhoseImageCannotBeResolvedHasNoImage(string $source): void {
		$this->expectException(ImageRegionNotBurnableException::class);
		$this->expectExceptionMessage('page 1 holds 0 images');

		self::burn($source);
	}//end testAPageWhoseImageCannotBeResolvedHasNoImage()

	/**
	 * @return array<string, array{0: string, 1: list<string>}>
	 */
	public static function uncountableIcc(): array {
		return [
			'an ICC profile given by name, not reference' => ['[/ICCBased /Lab]', []],
			'an ICC profile object the file lacks' => ['[/ICCBased 9 0 R]', []],
			'an ICC profile without /N' => ['[/ICCBased 6 0 R]', [PdfImageFixture::stream('/Alternate /DeviceRGB', 'profile')]],
		];
	}//end uncountableIcc()

	#[DataProvider('uncountableIcc')]
	public function testAnIccSpaceWhoseComponentsCannotBeCountedIsRefused(string $space, array $extra): void {
		$source = self::page('<< /XObject << /Im1 5 0 R >> >>', PdfImageFixture::rawImage($space, 3), $extra);

		$this->expectException(ImageRegionNotBurnableException::class);
		$this->expectExceptionMessage('colour space [/ICCBased');

		self::burn($source);
	}//end testAnIccSpaceWhoseComponentsCannotBeCountedIsRefused()

	public function testTheBurnedImageKeepsDecodeAndInterpolate(): void {
		$source = PdfImageFixture::onePage(PdfImageFixture::rawImage('/DeviceGray', 1, true, ' /Decode [1 0] /Interpolate true'));

		$image = PdfImageFixture::pageImages(self::burn($source))['Im1'];

		$this->assertSame('true', trim((string)$image['Interpolate']));
		$this->assertMatchesRegularExpression('/\[\s*1\s+0\s*\]/', (string)$image['Decode']);
		$this->assertSame('/FlateDecode', trim((string)$image['Filter']), 'It is still the burned replacement.');
	}//end testTheBurnedImageKeepsDecodeAndInterpolate()
}//end class
