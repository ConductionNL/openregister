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
use OCA\OpenRegister\Service\File\TiffColourModel;
use OCA\OpenRegister\Service\File\TiffPageShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The grey model is 1- or 8-bit grey of either polarity with one sample, or
 * 8-bit grey with a second sample that is alpha; nothing else reads as grey.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
#[CoversClass(TiffColourModel::class)]
#[CoversClass(TiffCodec::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\File\TiffPageShape::class)]
final class TiffCodecGreyModelTest extends TestCase {

	public function testEveryLayoutReadsAsGreyExactlyWhenTheRuleSaysSo(): void {
		$method = new ReflectionMethod(TiffColourModel::class, 'isGreyModel');
		foreach ([0, 1, 2, 3, 5] as $photometric) {
			foreach ([1, 2, 3, 4] as $samples) {
				foreach ([1, 2, 4, 8, 16] as $bits) {
					foreach ([false, true] as $alpha) {
						$expected = in_array($photometric, [0, 1], true) === true
							&& in_array($bits, [1, 8], true) === true
							&& ($samples === 1 || ($samples === 2 && $bits === 8 && $alpha === true));
						$this->assertSame(
							$expected,
							$method->invoke(null, self::shape($photometric, $samples, $bits), $alpha),
							sprintf('%d/%d/%d alpha=%s', $photometric, $samples, $bits, var_export($alpha, true))
						);
					}
				}
			}
		}
	}//end testEveryLayoutReadsAsGreyExactlyWhenTheRuleSaysSo()

	private static function shape(int $photometric, int $samples, int $bits): TiffPageShape {
		return new TiffPageShape(
			[TiffCodec::TAG_PHOTOMETRIC => [$photometric], TiffCodec::TAG_SAMPLES => [$samples], TiffCodec::TAG_BITS => [$bits]]
		);
	}//end shape()
}//end class
