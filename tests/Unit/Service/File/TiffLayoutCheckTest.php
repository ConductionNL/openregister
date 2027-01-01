<?php

/**
 * TiffLayoutCheck: which TIFF pages a redaction can burn, and why the others are refused.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\TiffCodec;
use OCA\OpenRegister\Service\File\TiffLayoutCheck;
use OCA\OpenRegister\Service\File\TiffPageShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\File\TiffPageShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\TiffLayoutCheck::class)]
class TiffLayoutCheckTest extends TestCase {

	/**
	 * The tags of a plain 100x50 RGB page, 8 bits per sample, uncompressed, with any tag replaced.
	 *
	 * @param array<int, list<int>|null> $changes Tags to set, or to remove with null.
	 *
	 * @return array<int, list<int>>
	 */
	private static function tags(array $changes=[]): array {
		$tags = [
			TiffCodec::TAG_WIDTH => [100],
			TiffCodec::TAG_HEIGHT => [50],
			TiffCodec::TAG_BITS => [8, 8, 8],
			TiffCodec::TAG_COMPRESSION => [TiffCodec::COMPRESSION_NONE],
		];
		foreach ($changes as $tag => $value) {
			$tags[$tag] = $value;
			if ($value === null) {
				unset($tags[$tag]);
			}
		}

		return $tags;
	}//end tags()

	/**
	 * Pages whose layout cannot be burned, and the start of each reason.
	 *
	 * @return array<string, array{0: array<int, list<int>|null>, 1: string}>
	 */
	public static function layoutRefusals(): array {
		return [
			'no width' => [[TiffCodec::TAG_WIDTH => null], 'the TIFF page is 0x50 pixels'],
			'no height' => [[TiffCodec::TAG_HEIGHT => [0]], 'the TIFF page is 100x0 pixels'],
			'more pixels than the cap' => [[TiffCodec::TAG_WIDTH => [100001], TiffCodec::TAG_HEIGHT => [1000]], 'the TIFF page is 100001x1000 pixels'],
			'tiled' => [[TiffCodec::TAG_TILE_WIDTH => [256]], 'tiled TIFF images'],
			'planar' => [[TiffCodec::TAG_PLANAR => [2]], 'planar or bit-reversed'],
			'bit-reversed' => [[TiffCodec::TAG_FILL_ORDER => [2]], 'planar or bit-reversed'],
			'mixed bit depth' => [[TiffCodec::TAG_BITS => [8, 16, 8]], 'TIFF samples of mixed bit depth'],
		];
	}//end layoutRefusals()

	/**
	 * A page with a layout that cannot be burned is refused with its reason.
	 *
	 * @param array<int, list<int>|null> $changes The tags that differ from a plain page.
	 * @param string                     $reason  The start of the reason.
	 *
	 * @return void
	 */
	#[DataProvider('layoutRefusals')]
	public function testALayoutThatCannotBeBurnedIsRefused(array $changes, string $reason): void {
		$tags = self::tags($changes);

		$this->assertStringStartsWith($reason, (new TiffLayoutCheck())->layoutProblem($tags, new TiffPageShape($tags)));
	}//end testALayoutThatCannotBeBurnedIsRefused()

	/**
	 * A plain chunky page, one at exactly the pixel cap, and one with explicit default tags pass.
	 *
	 * @return void
	 */
	public function testABurnableLayoutHasNoProblem(): void {
		$check = new TiffLayoutCheck();
		$atCap = self::tags([TiffCodec::TAG_WIDTH => [100000], TiffCodec::TAG_HEIGHT => [1000]]);
		$explicit = self::tags([TiffCodec::TAG_PLANAR => [1], TiffCodec::TAG_FILL_ORDER => [1]]);
		$bilevel = self::tags([TiffCodec::TAG_BITS => null]);

		foreach ([self::tags(), $atCap, $explicit, $bilevel] as $tags) {
			$this->assertSame('', $check->layoutProblem($tags, new TiffPageShape($tags)));
		}
	}//end testABurnableLayoutHasNoProblem()

	/**
	 * Compression this instance cannot decode, and a predictor other than none or horizontal on 8 bits, are refused.
	 *
	 * @return void
	 */
	public function testAnEncodingThatCannotBeDecodedIsRefused(): void {
		$check = new TiffLayoutCheck();
		$jpeg = new TiffPageShape(self::tags([TiffCodec::TAG_COMPRESSION => [7]]));
		$floatPredictor = new TiffPageShape(self::tags([TiffCodec::TAG_PREDICTOR => [3]]));
		$horizontalOn16 = new TiffPageShape(self::tags([TiffCodec::TAG_PREDICTOR => [2], TiffCodec::TAG_BITS => [16, 16, 16]]));

		$this->assertSame('TIFF compression 7 cannot be burned on this instance.', $check->encodingProblem($jpeg));
		$this->assertSame('TIFF predictor 3 cannot be burned on this instance.', $check->encodingProblem($floatPredictor));
		$this->assertSame('TIFF predictor 2 cannot be burned on this instance.', $check->encodingProblem($horizontalOn16));
	}//end testAnEncodingThatCannotBeDecodedIsRefused()

	/**
	 * Every decodable compression passes, without a predictor or with a horizontal one on 8 bits.
	 *
	 * @return void
	 */
	public function testADecodableEncodingHasNoProblem(): void {
		$check = new TiffLayoutCheck();
		foreach (TiffCodec::DECODABLE as $compression) {
			$this->assertSame('', $check->encodingProblem(new TiffPageShape(self::tags([TiffCodec::TAG_COMPRESSION => [$compression]]))));
		}

		$this->assertSame('', $check->encodingProblem(new TiffPageShape(self::tags([TiffCodec::TAG_PREDICTOR => [2]]))));
	}//end testADecodableEncodingHasNoProblem()
}//end class
