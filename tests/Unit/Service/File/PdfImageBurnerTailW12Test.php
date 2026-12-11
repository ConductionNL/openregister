<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\ImageBurner;
use OCA\OpenRegister\Service\File\ImageRegion;
use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Service\File\PdfImageBurner;
use OCA\OpenRegister\Service\File\PdfPageBlanker;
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
#[UsesClass(ImageBurner::class)]
#[UsesClass(ImageRegion::class)]
#[UsesClass(ImageRegionNotBurnableException::class)]
#[UsesClass(PdfPageBlanker::class)]
final class PdfImageBurnerTailW12Test extends TestCase {

	private static function burner(): PdfImageBurner {
		return new PdfImageBurner(new ImageBurner());
	}//end burner()

	public function testAPdfWhoseParserThrowsIsRefusedAsCorrupt(): void {
		// The trailer's startxref points past the end, so the parser throws a ValueError.
		$pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\ntrailer\n<< /Root 1 0 R >>\nstartxref\n999999\n%%EOF";

		$this->expectException(ImageRegionNotBurnableException::class);
		$this->expectExceptionMessage('scan.pdf could not be redacted: the PDF is corrupt or encrypted.');

		self::burner()->burn($pdf, [], 'scan.pdf');
	}//end testAPdfWhoseParserThrowsIsRefusedAsCorrupt()

	public function testAMetadataArrayIsNotTakenForAReferenceAndTheDocumentStaysIntact(): void {
		$metadata = PdfImageFixture::stream('/Type /Metadata /Subtype /XML', '<x:xmpmeta/>');
		$source = PdfImageFixture::onePage(PdfImageFixture::rawImage('/DeviceGray', 1, true, ' /Metadata [6 0 R]'), null, [$metadata]);

		$out = self::burner()->burn($source, [new ImageRegion(1, ['x' => 0.0, 'y' => 0.0, 'w' => 0.25, 'h' => 0.25], 'PERSON', 0.9, 'ocr-text')], 'scan.pdf');

		$image = PdfImageFixture::pageImages($out)['Im1'];
		$this->assertSame('/DeviceGray', trim((string)$image['ColorSpace']));
		$this->assertSame(["\0"], PdfImageFixture::pixels((string)$image->get_stream(false), 1, [0, 0, 15, 15]));
	}//end testAMetadataArrayIsNotTakenForAReferenceAndTheDocumentStaysIntact()
}//end class
