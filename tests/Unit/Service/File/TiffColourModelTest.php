<?php

/**
 * TiffColourModel unit tests: the model of() answers for each supported page layout, and null for the rest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\TiffCodec;
use OCA\OpenRegister\Service\File\TiffColourModel;
use OCA\OpenRegister\Service\File\TiffPageShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TiffColourModel::class)]
#[UsesClass(TiffPageShape::class)]
final class TiffColourModelTest extends TestCase {

	/**
	 * A page directory with the given photometric, samples and bits, plus any extra tags.
	 *
	 * @param int                     $photometric The photometric interpretation.
	 * @param int                     $samples     Samples per pixel.
	 * @param int                     $bits        Bits per sample.
	 * @param array<int, list<mixed>> $extra       Extra tags.
	 *
	 * @return array<int, list<mixed>>
	 */
	private static function tags(int $photometric, int $samples, int $bits, array $extra=[]): array {
		return [
			TiffCodec::TAG_WIDTH => [4],
			TiffCodec::TAG_HEIGHT => [4],
			TiffCodec::TAG_PHOTOMETRIC => [$photometric],
			TiffCodec::TAG_SAMPLES => [$samples],
			TiffCodec::TAG_BITS => [$bits],
		] + $extra;
	}//end tags()

	/**
	 * The model of() gives for a directory.
	 *
	 * @param array<int, list<mixed>> $tags The directory.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function model(array $tags): ?array {
		return (new TiffColourModel())->of(shape: new TiffPageShape($tags), tags: $tags);
	}//end model()

	public function testGreyLayoutsNameTheirPolarity(): void {
		self::assertSame(['kind' => 'white-is-zero', 'samples' => 1, 'bits' => 1, 'channels' => 1], self::model(self::tags(0, 1, 1)));
		self::assertSame(['kind' => 'grey', 'samples' => 1, 'bits' => 8, 'channels' => 1], self::model(self::tags(1, 1, 8)));
	}//end testGreyLayoutsNameTheirPolarity()

	public function testGreyWithASecondSampleIsReadOnlyWhenThatSampleIsAlpha(): void {
		$alpha = [TiffCodec::TAG_EXTRA_SAMPLES => [2]];
		self::assertSame(['kind' => 'grey', 'samples' => 2, 'bits' => 8, 'channels' => 2], self::model(self::tags(1, 2, 8, $alpha)));
		self::assertNull(self::model(self::tags(1, 2, 8)));
		self::assertNull(self::model(self::tags(1, 2, 8, [TiffCodec::TAG_EXTRA_SAMPLES => [0]])));
	}//end testGreyWithASecondSampleIsReadOnlyWhenThatSampleIsAlpha()

	public function testRgbIsEightBitWithThreeSamplesOrFourWithAlpha(): void {
		self::assertSame(['kind' => 'rgb', 'samples' => 3, 'bits' => 8, 'channels' => 3], self::model(self::tags(2, 3, 8)));
		self::assertSame(['kind' => 'rgb', 'samples' => 4, 'bits' => 8, 'channels' => 4], self::model(self::tags(2, 4, 8, [TiffCodec::TAG_EXTRA_SAMPLES => [1]])));
		self::assertNull(self::model(self::tags(2, 4, 8)));
		self::assertNull(self::model(self::tags(2, 3, 16)));
	}//end testRgbIsEightBitWithThreeSamplesOrFourWithAlpha()

	public function testAPaletteNeedsAFullColourMap(): void {
		$map = array_map('strval', range(0, 767));
		$model = self::model(self::tags(3, 1, 8, [TiffCodec::TAG_COLOR_MAP => $map]));

		self::assertNotNull($model);
		self::assertSame('palette', $model['kind']);
		self::assertSame(3, $model['channels']);
		self::assertSame(range(0, 767), $model['palette']);
		self::assertNull(self::model(self::tags(3, 1, 8, [TiffCodec::TAG_COLOR_MAP => array_slice($map, 0, 765)])));
		self::assertNull(self::model(self::tags(3, 1, 4, [TiffCodec::TAG_COLOR_MAP => $map])));
	}//end testAPaletteNeedsAFullColourMap()

	public function testAnUnsupportedLayoutHasNoModel(): void {
		self::assertNull(self::model(self::tags(5, 4, 8)));
		self::assertNull(self::model(self::tags(1, 1, 4)));
	}//end testAnUnsupportedLayoutHasNoModel()
}//end class
