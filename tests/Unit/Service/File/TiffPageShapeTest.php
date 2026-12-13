<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\TiffCodec;
use OCA\OpenRegister\Service\File\TiffPageShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A page's shape takes the TIFF defaults for absent tags and clamps rows per strip to the page.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
#[CoversClass(TiffPageShape::class)]
final class TiffPageShapeTest extends TestCase {

	public function testAbsentTagsTakeTheTiffDefaults(): void {
		$shape = new TiffPageShape([]);

		$this->assertSame([0, 0, 1, 1, -1, TiffCodec::COMPRESSION_NONE, 1, 0], [
			$shape->width, $shape->height, $shape->samples, $shape->bits,
			$shape->photometric, $shape->compression, $shape->predictor, $shape->rowsPerStrip,
		]);
		$this->assertSame('-1/1/1', $shape->layout());
	}//end testAbsentTagsTakeTheTiffDefaults()

	public function testDeclaredTagsAreRead(): void {
		$shape = new TiffPageShape([
			TiffCodec::TAG_WIDTH => [10], TiffCodec::TAG_HEIGHT => [7], TiffCodec::TAG_SAMPLES => [3],
			TiffCodec::TAG_BITS => [8, 8, 8], TiffCodec::TAG_COMPRESSION => [TiffCodec::COMPRESSION_LZW],
			TiffCodec::TAG_PHOTOMETRIC => [2], TiffCodec::TAG_PREDICTOR => [2], TiffCodec::TAG_ROWS_PER_STRIP => [3],
		]);

		$this->assertSame('2/3/8', $shape->layout());
		$this->assertSame(TiffCodec::COMPRESSION_LZW, $shape->compression);
		$this->assertSame(2, $shape->predictor);
		$this->assertSame(30, $shape->rowBytes());
		$this->assertSame([3, 3, 1, -2], [$shape->rowsInStrip(0), $shape->rowsInStrip(1), $shape->rowsInStrip(2), $shape->rowsInStrip(3)]);
	}//end testDeclaredTagsAreRead()

	public function testRowsPerStripIsClampedToOneAndTheHeight(): void {
		$tall = new TiffPageShape([TiffCodec::TAG_HEIGHT => [5], TiffCodec::TAG_ROWS_PER_STRIP => [4294967295]]);
		$zero = new TiffPageShape([TiffCodec::TAG_HEIGHT => [5], TiffCodec::TAG_ROWS_PER_STRIP => [0]]);
		$absent = new TiffPageShape([TiffCodec::TAG_HEIGHT => [5]]);

		$this->assertSame([5, 1, 5], [$tall->rowsPerStrip, $zero->rowsPerStrip, $absent->rowsPerStrip]);
	}//end testRowsPerStripIsClampedToOneAndTheHeight()

	public function testOneBitRowsRoundUpToWholeBytes(): void {
		$shape = new TiffPageShape([TiffCodec::TAG_WIDTH => [9], TiffCodec::TAG_HEIGHT => [1]]);

		$this->assertSame(2, $shape->rowBytes());
	}//end testOneBitRowsRoundUpToWholeBytes()
}//end class
