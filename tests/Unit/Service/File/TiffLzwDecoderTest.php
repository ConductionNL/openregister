<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\TiffLzwDecoder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * TIFF LZW strips: the end code, the clear code, the code that is not yet in
 * the table, a corrupt code, the expected length, and the widening of the codes
 * from 9 to 12 bits (early change). Codes are packed MSB-first at the width the
 * decoder expects after each one.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
#[CoversClass(TiffLzwDecoder::class)]
final class TiffLzwDecoderTest extends TestCase {

	/**
	 * Pack codes MSB-first, widening as a TIFF LZW writer with early change does.
	 *
	 * @param list<int> $codes The codes.
	 *
	 * @return string
	 */
	private static function pack(array $codes): string {
		$bits = '';
		$width = 9;
		$size = 258;
		$previous = false;
		foreach ($codes as $code) {
			$bits .= str_pad(decbin($code), $width, '0', STR_PAD_LEFT);
			if ($code === 256) {
				$width = 9;
				$size = 258;
				$previous = false;
				continue;
			}

			if ($previous === true && $size < 4096) {
				$size++;
			}

			$previous = true;
			$next = ($size + 1);
			if ($next >= 2048) {
				$width = 12;
			} else if ($next >= 1024) {
				$width = 11;
			} else if ($next >= 512) {
				$width = 10;
			}
		}//end foreach

		$bits = str_pad($bits, (int) ceil(strlen($bits) / 8) * 8, '0');
		$out = '';
		foreach (str_split($bits, 8) as $byte) {
			$out .= chr((int) bindec($byte));
		}

		return $out;
	}//end pack()

	public function testItStopsAtTheEndCode(): void {
		$this->assertSame('AB', (new TiffLzwDecoder())->decode(self::pack([256, 65, 66, 257, 67]), 10));
	}//end testItStopsAtTheEndCode()

	public function testACodeJustAddedToTheTableRepeatsThePreviousString(): void {
		// 258 = "A" + "A"[0] is defined by the code that uses it (the KwKwK case).
		$this->assertSame('AAAB', (new TiffLzwDecoder())->decode(self::pack([256, 65, 258, 66, 257]), 10));
	}//end testACodeJustAddedToTheTableRepeatsThePreviousString()

	public function testTheClearCodeForgetsTheTable(): void {
		// After a clear, 258 is not yet defined and there is no previous string.
		$this->assertNull((new TiffLzwDecoder())->decode(self::pack([256, 65, 66, 256, 258, 257]), 10));
	}//end testTheClearCodeForgetsTheTable()

	public function testACodeBeyondTheTableIsCorrupt(): void {
		$this->assertNull((new TiffLzwDecoder())->decode(self::pack([256, 65, 300, 257]), 10));
	}//end testACodeBeyondTheTableIsCorrupt()

	public function testReadingStopsOnceTheExpectedBytesAreThere(): void {
		// Without an end code the strip still ends once enough bytes are decoded.
		$this->assertSame('ABC', (new TiffLzwDecoder())->decode(self::pack([256, 65, 66, 67, 68, 69, 70, 71, 72]), 3));
	}//end testReadingStopsOnceTheExpectedBytesAreThere()

	public function testCodesWidenUpToTwelveBits(): void {
		$bytes = '';
		$codes = [256];
		for ($index = 0; $index < 2100; $index++) {
			$byte = (65 + ($index % 26));
			$bytes .= chr($byte);
			$codes[] = $byte;
		}

		$codes[] = 257;

		$this->assertSame($bytes, (new TiffLzwDecoder())->decode(self::pack($codes), strlen($bytes)));
	}//end testCodesWidenUpToTwelveBits()

	public function testOneDecoderDecodesStripAfterStrip(): void {
		$decoder = new TiffLzwDecoder();

		$this->assertNull($decoder->decode(self::pack([256, 65, 300]), 10));
		$this->assertSame('AB', $decoder->decode(self::pack([256, 65, 66, 257]), 10));
	}//end testOneDecoderDecodesStripAfterStrip()
}//end class
