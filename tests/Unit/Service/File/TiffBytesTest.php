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
use OCA\OpenRegister\Service\File\TiffBytes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A TIFF's bytes read in the byte order its header names; a read past the end refuses the file.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
#[CoversClass(TiffBytes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\ImageRegionNotBurnableException::class)]
final class TiffBytesTest extends TestCase {

	public function testLittleEndianHeaderReadsLeastSignificantByteFirst(): void {
		$file = new TiffBytes("II*\x00\x08\x00\x00\x00\x01\x02", 'scan.tif');

		$this->assertTrue($file->little);
		$this->assertSame(8, $file->unsigned(4, 4));
		$this->assertSame(0x0201, $file->unsigned(8, 2));
		$this->assertSame(0x02, $file->unsigned(9, 1));
		$this->assertSame(10, $file->length());
	}//end testLittleEndianHeaderReadsLeastSignificantByteFirst()

	public function testBigEndianHeaderReadsMostSignificantByteFirst(): void {
		$file = new TiffBytes("MM\x00*\x00\x00\x00\x08\x01\x02", 'scan.tif');

		$this->assertFalse($file->little);
		$this->assertSame(8, $file->unsigned(4, 4));
		$this->assertSame(0x0102, $file->unsigned(8, 2));
	}//end testBigEndianHeaderReadsMostSignificantByteFirst()

	public function testReadPastTheEndOrBeforeTheStartRefusesAsTruncated(): void {
		$file = new TiffBytes("II*\x00", 'scan.tif');
		foreach ([[2, 4], [-1, 1], [4, 1]] as [$position, $size]) {
			try {
				$file->unsigned($position, $size);
				$this->fail('expected a refusal');
			} catch (ImageRegionNotBurnableException $e) {
				$this->assertStringContainsString('the TIFF is truncated.', $e->getMessage());
				$this->assertStringContainsString('scan.tif', $e->getMessage());
			}
		}
	}//end testReadPastTheEndOrBeforeTheStartRefusesAsTruncated()

	public function testRefusalNamesTheFileAndReason(): void {
		$refusal = (new TiffBytes('II', 'page.tiff'))->refusal('a reason.');

		$this->assertStringContainsString('page.tiff', $refusal->getMessage());
		$this->assertStringContainsString('a reason.', $refusal->getMessage());
	}//end testRefusalNamesTheFileAndReason()
}//end class
