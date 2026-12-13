<?php

/**
 * TiffReader reads directories in either byte order and refuses what runs past the file.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Service\File\TiffPageLayout;
use OCA\OpenRegister\Service\File\TiffReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TiffReader::class)]
#[CoversClass(TiffPageLayout::class)]
final class TiffReaderTest extends TestCase {

	/**
	 * A little-endian file: header, then one directory at 8 with a SHORT, a LONG,
	 * an out-of-line RATIONAL and an ASCII entry (skipped), then no next directory.
	 *
	 * @return string The bytes.
	 */
	private static function littleFile(): string {
		$entries = [
			pack('vvV', 256, 3, 1) . pack('v', 640) . "\x00\x00",
			pack('vvV', 257, 4, 1) . pack('V', 480),
			pack('vvV', 282, 5, 1) . pack('V', 62),
			pack('vvV', 305, 2, 4) . 'abc' . "\x00",
		];

		return "II*\x00" . pack('V', 8) . pack('v', 4) . implode('', $entries) . pack('V', 0) . pack('VV', 300, 1);
	}

	public function testItReadsALittleEndianDirectory(): void {
		$file = new TiffReader(bytes: self::littleFile(), fileName: 'a.tif');

		$this->assertTrue($file->little);
		$this->assertSame(8, $file->unsigned(position: 4, size: 4));
		$this->assertSame(
			['tags' => [256 => [640], 257 => [480], 282 => [[300, 1]]], 'next' => 0],
			$file->directory(offset: 8)
		);
	}

	public function testItReadsBigEndianIntegers(): void {
		$file = new TiffReader(bytes: "MM\x00*\x00\x00\x00\x08\x01\x02", fileName: 'b.tif');

		$this->assertFalse($file->little);
		$this->assertSame(8, $file->unsigned(position: 4, size: 4));
		$this->assertSame(0x0102, $file->unsigned(position: 8, size: 2));
		$this->assertSame(0x01, $file->unsigned(position: 8, size: 1));
	}

	public function testATruncatedReadIsRefused(): void {
		$file = new TiffReader(bytes: "II*\x00\x08", fileName: 'short.tif');

		$this->expectException(ImageRegionNotBurnableException::class);
		$this->expectExceptionMessage('the TIFF is truncated.');

		$file->unsigned(position: 4, size: 4);
	}

	public function testAFieldPointingPastTheFileIsRefused(): void {
		$bytes = "II*\x00" . pack('V', 8) . pack('v', 1) . pack('vvV', 273, 4, 9) . pack('V', 900) . pack('V', 0);
		$file  = new TiffReader(bytes: $bytes, fileName: 'past.tif');

		$this->expectException(ImageRegionNotBurnableException::class);
		$this->expectExceptionMessage('TIFF tag 273 points past the end of the file.');

		$file->directory(offset: 8);
	}

	public function testTheRefusalNamesTheFile(): void {
		$refusal = (new TiffReader(bytes: "II*\x00", fileName: 'named.tif'))->refusal(reason: 'why');

		$this->assertStringContainsString('named.tif', $refusal->getMessage());
		$this->assertStringContainsString('why', $refusal->getMessage());
	}

	public function testALayoutTakesTheBaselineDefaults(): void {
		$page = new TiffPageLayout(tags: []);

		$this->assertSame([0, 0, 1, 1, 1, -1, 1], [$page->width, $page->height, $page->samples, $page->bits, $page->compression, $page->photometric, $page->predictor]);
		$this->assertSame('-1/1/1', $page->key());
	}

	public function testALayoutReadsItsTagsAndPadsRowsToWholeBytes(): void {
		$page = new TiffPageLayout(tags: [256 => [13], 257 => [2], 258 => [1], 259 => [5], 262 => [0], 277 => [1], 317 => [2]]);

		$this->assertSame([13, 2, 1, 1, 5, 0, 2], [$page->width, $page->height, $page->samples, $page->bits, $page->compression, $page->photometric, $page->predictor]);
		$this->assertSame('0/1/1', $page->key());
		$this->assertSame(2, $page->rowBytes());
		$this->assertSame(39, (new TiffPageLayout(tags: [256 => [13], 277 => [3], 258 => [8, 8, 8]]))->rowBytes());
	}
}//end class
