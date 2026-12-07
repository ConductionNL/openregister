<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\File\OcrWords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A word's box is x, y, w and h as fractions of the image (0 to 1), and it
 * stays inside the image, with a hair of rounding allowed at the far edge.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
 */
#[CoversClass(OcrWords::class)]
final class OcrWordsBoxTest extends TestCase {

	public function testABoxIsReadAsFloats(): void {
		$this->assertSame(
			['x' => 0.1, 'y' => 0.0, 'w' => 0.5, 'h' => 1.0],
			OcrWords::box(value: ['h' => 1, 'w' => 0.5, 'y' => 0, 'x' => 0.1, 'extra' => 'kept out'], label: 'words[0].box')
		);
	}//end testABoxIsReadAsFloats()

	public function testAFloatingPointHairAtTheEdgeIsAllowed(): void {
		$box = OcrWords::box(value: ['x' => 0.7, 'y' => 0.9, 'w' => 0.3000005, 'h' => 0.1], label: 'b');

		$this->assertEqualsWithDelta(1.0, $box['x'] + $box['w'], 0.000001);
	}//end testAFloatingPointHairAtTheEdgeIsAllowed()

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function refused(): array {
		return [
			'not an object' => ['0,0,1,1', 'b must be an object with x, y, w and h.'],
			'null' => [null, 'b must be an object with x, y, w and h.'],
			'x missing' => [['y' => 0, 'w' => 1, 'h' => 1], 'b.x must be a number from 0 to 1.'],
			'h missing' => [['x' => 0, 'y' => 0, 'w' => 1], 'b.h must be a number from 0 to 1.'],
			'a number as text' => [['x' => '0.1', 'y' => 0, 'w' => 0.5, 'h' => 0.5], 'b.x must be a number from 0 to 1.'],
			'a boolean' => [['x' => 0, 'y' => true, 'w' => 0.5, 'h' => 0.5], 'b.y must be a number from 0 to 1.'],
			'negative' => [['x' => 0, 'y' => 0, 'w' => -0.1, 'h' => 0.5], 'b.w must be a number from 0 to 1.'],
			'above one' => [['x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 1.01], 'b.h must be a number from 0 to 1.'],
			'pixels instead of fractions' => [['x' => 10, 'y' => 20, 'w' => 100, 'h' => 30], 'b.x must be a number from 0 to 1.'],
			'past the right edge' => [['x' => 0.6, 'y' => 0, 'w' => 0.5, 'h' => 0.5], 'b reaches outside the image.'],
			'past the bottom edge' => [['x' => 0, 'y' => 0.8, 'w' => 0.1, 'h' => 0.3], 'b reaches outside the image.'],
			'just past the hair' => [['x' => 0.7, 'y' => 0, 'w' => 0.30001, 'h' => 0.1], 'b reaches outside the image.'],
		];
	}//end refused()

	#[DataProvider('refused')]
	public function testAMalformedBoxIsRefusedNamingTheField(mixed $value, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);
		OcrWords::box(value: $value, label: 'b');
	}//end testAMalformedBoxIsRefusedNamingTheField()
}//end class
