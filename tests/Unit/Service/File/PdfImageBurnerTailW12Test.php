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
use OCA\OpenRegister\Service\File\PdfPageBlanker;
use OCA\OpenRegister\Service\File\TypedImage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The refusal of a PDF whose parser throws, and a metadata
 * entry that is no single reference.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
#[CoversClass(PdfImageBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfImageDocumentCodec::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfImageReplacement::class)]
#[UsesClass(ImageBurner::class)]
#[UsesClass(ImageRegion::class)]
#[UsesClass(ImageRegionNotBurnableException::class)]
#[UsesClass(PdfPageBlanker::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\File\PdfImageDecoder::class)]
#[UsesClass(FileRegions::class)]
#[UsesClass(TypedImage::class)]
final class PdfImageBurnerTailW12Test extends TestCase {

	private static function burner(): PdfImageBurner {
		return new PdfImageBurner(new ImageBurner());
	}//end burner()

	public function testAPdfWhoseParserThrowsIsRefusedAsCorrupt(): void {
		// The trailer's startxref points past the end, so the parser throws a ValueError.
		$pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\ntrailer\n<< /Root 1 0 R >>\nstartxref\n999999\n%%EOF";

		$this->expectException(ImageRegionNotBurnableException::class);
		$this->expectExceptionMessage('scan.pdf could not be redacted: the PDF is corrupt or encrypted.');

		self::burner()->burn($pdf, new FileRegions([], 'scan.pdf'));
	}//end testAPdfWhoseParserThrowsIsRefusedAsCorrupt()

	public function testAMetadataArrayIsNotTakenForAReferenceAndTheDocumentStaysIntact(): void {
		$metadata = PdfImageFixture::stream('/Type /Metadata /Subtype /XML', '<x:xmpmeta/>');
		$source = PdfImageFixture::onePage(PdfImageFixture::rawImage('/DeviceGray', 1, true, ' /Metadata [6 0 R]'), null, [$metadata]);

		$out = self::burner()->burn($source, new FileRegions([new ImageRegion(page: 1, box: ['x' => 0.0, 'y' => 0.0, 'w' => 0.25, 'h' => 0.25], entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'))], 'scan.pdf'));

		$image = PdfImageFixture::pageImages($out)['Im1'];
		$this->assertSame('/DeviceGray', trim((string)$image['ColorSpace']));
		$this->assertSame(["\0"], PdfImageFixture::pixels((string)$image->get_stream(false), 1, [0, 0, 15, 15]));
	}//end testAMetadataArrayIsNotTakenForAReferenceAndTheDocumentStaysIntact()

	public function testABurnedImageThatCannotBeReadBackIsRefusedForItsRegion(): void {
		$source = PdfImageFixture::onePage(PdfImageFixture::rawImage('/DeviceGray', 1, true), null, []);
		$region = new ImageRegion(page: 1, box: ['x' => 0.0, 'y' => 0.0, 'w' => 0.25, 'h' => 0.25], entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'));

		$images = $this->createMock(ImageBurner::class);
		$images->expects($this->once())->method('burn')
			->with(
				$this->callback(static fn (TypedImage $image): bool => str_starts_with($image->bytes, "\x89PNG") && $image->mimeType === 'image/png'),
				// The region, re-addressed to the image (it carries no page there).
				$this->callback(
					static fn (FileRegions $regions): bool => count($regions->regions) === 1
						&& $regions->regions[0]->box === $region->box
						&& $regions->fileName === 'scan.pdf'
				)
			)
			->willReturn('these bytes are no image');

		// GD warns that the bytes are in no known format before it answers false; that warning is the case under test.
		$warnings = [];
		set_error_handler(
			static function (int $errno, string $message) use (&$warnings): bool {
				$warnings[] = $message;
				return true;
			},
			E_WARNING
		);
		try {
			(new PdfImageBurner($images))->burn($source, new FileRegions([$region], 'scan.pdf'));
			$this->fail('Unreadable burned bytes must refuse the burn.');
		} catch (ImageRegionNotBurnableException $e) {
			$this->assertStringContainsString('the burned image could not be read back.', $e->getMessage());
		} finally {
			restore_error_handler();
		}

		$this->assertCount(1, $warnings);
		$this->assertStringContainsString('imagecreatefromstring', $warnings[0]);
	}//end testABurnedImageThatCannotBeReadBackIsRefusedForItsRegion()
}//end class
