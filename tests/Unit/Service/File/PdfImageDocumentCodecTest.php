<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Service\File\PdfImageDecoder;
use OCA\OpenRegister\Service\File\PdfImageDocumentCodec;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A PDF for an image burn is opened fail-closed and written back in one revision.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
#[CoversClass(PdfImageDocumentCodec::class)]
#[UsesClass(PdfImageDecoder::class)]
#[UsesClass(ImageRegionNotBurnableException::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard::class)]
final class PdfImageDocumentCodecTest extends TestCase {

	public static function unloadable(): array {
		return [
			'empty'   => [''],
			'not pdf' => ['this is not a PDF at all'],
		];
	}//end unloadable()

	#[DataProvider('unloadable')]
	public function testBytesThatDoNotLoadAreRefused(string $bytes): void {
		$this->expectException(ImageRegionNotBurnableException::class);
		$this->expectExceptionMessage('scan.pdf could not be redacted: the PDF is corrupt or encrypted.');

		(new PdfImageDocumentCodec())->load($bytes, 'scan.pdf');
	}//end testBytesThatDoNotLoadAreRefused()

	public function testAPdfLoadsWithTheFileItCameFrom(): void {
		$pdf = (new PdfImageDocumentCodec())->load(PdfImageFixture::onePage(PdfImageFixture::jpegImage()), 'scan.pdf');

		$this->assertSame('scan.pdf', $pdf->fileName);
		$this->assertSame(1, $pdf->pageCount());
	}//end testAPdfLoadsWithTheFileItCameFrom()

	public function testTheWrittenPdfLoadsAgainWithItsPages(): void {
		$codec = new PdfImageDocumentCodec();

		$bytes = $codec->serialised($codec->load(PdfImageFixture::onePage(PdfImageFixture::jpegImage()), 'scan.pdf'));

		$this->assertStringStartsWith('%PDF-', $bytes);
		$again = $codec->load($bytes, 'scan.pdf');
		$this->assertSame(1, $again->pageCount());
		$this->assertArrayHasKey('Im1', PdfImageFixture::pageImages($bytes));
	}//end testTheWrittenPdfLoadsAgainWithItsPages()
}//end class
