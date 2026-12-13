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
use OCA\OpenRegister\Service\File\TiffCodec;
use OCA\OpenRegister\Service\File\TiffPageRows;
use OCA\OpenRegister\Service\File\TiffPageShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * One page's strips decompressed with the predictor undone, and its samples normalised to 8 bits.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
#[CoversClass(TiffPageRows::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\TiffBytes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\TiffPageShape::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\ImageRegionNotBurnableException::class)]
final class TiffPageRowsTest extends TestCase {

	private static function rows(int $width, int $height, array $more = [], string $bytes = 'II'): TiffPageRows {
		return new TiffPageRows(
			new TiffBytes($bytes, 'scan.tif'),
			new TiffPageShape([TiffCodec::TAG_WIDTH => [$width], TiffCodec::TAG_HEIGHT => [$height]] + $more)
		);
	}//end rows()

	public function testReadJoinsStripsAndStopsOnceThePageIsCovered(): void {
		$rows = self::rows(2, 3, [TiffCodec::TAG_BITS => [8], TiffCodec::TAG_ROWS_PER_STRIP => [2]], 'II0123456789');

		$this->assertSame('012345', $rows->read([[2, 4], [6, 2], [0, 2]]));
		$this->assertSame('0123', self::rows(2, 2, [TiffCodec::TAG_BITS => [8]], 'II012345')->read([[2, 4], [0, 2]]));
	}//end testReadJoinsStripsAndStopsOnceThePageIsCovered()

	public function testReadRefusesAStripPastTheFileOrOneThatIsCorrupt(): void {
		$cases = [
			'a TIFF strip runs past the end of the file.' => [self::rows(2, 1, [TiffCodec::TAG_BITS => [8]], 'II01'), [[2, 4]]],
			'a TIFF strip is corrupt.' => [self::rows(4, 1, [TiffCodec::TAG_BITS => [8]], 'II01'), [[2, 2]]],
		];
		foreach ($cases as $reason => [$rows, $strips]) {
			try {
				$rows->read($strips);
				$this->fail('expected a refusal');
			} catch (ImageRegionNotBurnableException $e) {
				$this->assertStringContainsString($reason, $e->getMessage());
			}
		}
	}//end testReadRefusesAStripPastTheFileOrOneThatIsCorrupt()

	public function testUncompressedStripIsCutToItsExpectedLength(): void {
		$this->assertSame('abc', self::rows(3, 1, [TiffCodec::TAG_BITS => [8]])->decodeStrip('abcdef', 3));
		$this->assertNull(self::rows(3, 1, [TiffCodec::TAG_BITS => [8]])->decodeStrip('ab', 3));
	}//end testUncompressedStripIsCutToItsExpectedLength()

	public function testPackBitsLiteralRepeatAndNoOpRuns(): void {
		$rows = self::rows(6, 1, [TiffCodec::TAG_BITS => [8], TiffCodec::TAG_COMPRESSION => [TiffCodec::COMPRESSION_PACKBITS]]);

		$this->assertSame('abZZZZ', $rows->decodeStrip("\x01ab\x80\xFDZ", 6));
		$this->assertNull($rows->decodeStrip("\x05ab", 6), 'a literal run past the strip is corrupt');
		$this->assertNull($rows->decodeStrip("\xFD", 6), 'a repeat run without its byte is corrupt');
	}//end testPackBitsLiteralRepeatAndNoOpRuns()

	public function testDeflateWithAndWithoutZlibHeader(): void {
		$rows = self::rows(4, 1, [TiffCodec::TAG_BITS => [8], TiffCodec::TAG_COMPRESSION => [8]]);

		$this->assertSame('wxyz', $rows->decodeStrip((string)gzcompress('wxyz'), 4));
		$this->assertSame('wxyz', $rows->decodeStrip((string)gzdeflate('wxyz'), 4));
		$this->assertNull($rows->decodeStrip('not deflate', 4));
	}//end testDeflateWithAndWithoutZlibHeader()

	public function testHorizontalPredictorIsUndonePerRow(): void {
		$rows = self::rows(3, 2, [TiffCodec::TAG_BITS => [8], TiffCodec::TAG_PREDICTOR => [2]]);

		$this->assertSame("\x0A\x0B\x0D\xFF\x00\x02", $rows->decodeStrip("\x0A\x01\x02\xFF\x01\x02", 6));
	}//end testHorizontalPredictorIsUndonePerRow()

	public function testBilevelRowsBecomeGreyInEitherPolarity(): void {
		$rows = self::rows(3, 2);
		$raw = "\xA0\x40";

		$this->assertSame("\xFF\x00\xFF\x00\xFF\x00", $rows->normalise($raw, ['kind' => 'grey', 'samples' => 1, 'bits' => 1, 'channels' => 1]));
		$this->assertSame("\x00\xFF\x00\xFF\x00\xFF", $rows->normalise($raw, ['kind' => 'white-is-zero', 'samples' => 1, 'bits' => 1, 'channels' => 1]));
	}//end testBilevelRowsBecomeGreyInEitherPolarity()

	public function testWhiteIsZeroGreyIsInvertedAndAlphaKept(): void {
		$rows = self::rows(2, 1);

		$this->assertSame("\xF5\x0A", $rows->normalise("\x0A\xF5", ['kind' => 'white-is-zero', 'samples' => 1, 'bits' => 8, 'channels' => 1]));
		$this->assertSame("\xF5\x0A", $rows->normalise("\x0A\x0A", ['kind' => 'white-is-zero', 'samples' => 2, 'bits' => 8, 'channels' => 2]));
	}//end testWhiteIsZeroGreyIsInvertedAndAlphaKept()

	public function testPaletteIndexesBecomeRgbAndOtherModelsPassThrough(): void {
		$palette = array_merge(array_fill(0, 256, 0), array_fill(0, 256, 0x8000), array_fill(0, 256, 0xFFFF));
		$palette[1] = 0x1200;
		$rows = self::rows(2, 1);

		$this->assertSame("\x00\x80\xFF\x12\x80\xFF", $rows->normalise("\x00\x01", ['kind' => 'palette', 'samples' => 1, 'bits' => 8, 'channels' => 3, 'palette' => $palette]));
		$this->assertSame('rgb', $rows->normalise('rgb', ['kind' => 'rgb', 'samples' => 3, 'bits' => 8, 'channels' => 3]));
	}//end testPaletteIndexesBecomeRgbAndOtherModelsPassThrough()
}//end class
