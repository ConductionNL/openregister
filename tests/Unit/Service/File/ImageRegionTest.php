<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use InvalidArgumentException;
use OCA\OpenRegister\Service\File\ImageRegion;
use OCA\OpenRegister\Service\File\RegionFinding;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A detector's answer becomes an ImageRegion only when its page, box, entity
 * type and confidence are well formed; a malformed one is refused by name.
 */
#[CoversClass(ImageRegion::class)]
class ImageRegionTest extends TestCase {

	private const BOX = ['x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.4];

	public function testAWellFormedDetectorRegionIsBuiltWithNormalisedFields(): void {
		$region = ImageRegion::fromDetector(
			[
				'page' => 2,
				'box' => self::BOX,
				'entityType' => '  person ',
				'confidence' => 1,
			],
			'detector-1.0'
		);

		$this->assertSame(
			[
				'page' => 2,
				'box' => self::BOX,
				'entityType' => 'PERSON',
				'confidence' => 1.0,
				'source' => 'detector-1.0',
				'relationId' => null,
			],
			$region->toArray()
		);
		$this->assertIsFloat($region->confidence);
	}

	public function testAMissingPageMeansTheWholeDocument(): void {
		$region = ImageRegion::fromDetector(
			['box' => self::BOX, 'entityType' => 'SIGNATURE', 'confidence' => 0.5],
			'd'
		);

		$this->assertNull($region->page);
	}

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function malformedRegions(): array {
		$ok = ['box' => self::BOX, 'entityType' => 'PERSON', 'confidence' => 0.5];

		return [
			'not an object' => ['text', 'A region must be an object.'],
			'page zero' => [array_merge($ok, ['page' => 0]), 'A region page must be null or a whole number from 1.'],
			'page as string' => [array_merge($ok, ['page' => '1']), 'A region page must be null or a whole number from 1.'],
			'blank entity type' => [array_merge($ok, ['entityType' => '   ']), 'A region needs an entityType.'],
			'entity type missing' => [['box' => self::BOX, 'confidence' => 0.5], 'A region needs an entityType.'],
			'confidence above one' => [array_merge($ok, ['confidence' => 1.01]), 'A region confidence must be a number from 0 to 1.'],
			'confidence negative' => [array_merge($ok, ['confidence' => -0.1]), 'A region confidence must be a number from 0 to 1.'],
			'confidence a string' => [array_merge($ok, ['confidence' => '0.5']), 'A region confidence must be a number from 0 to 1.'],
			'confidence missing' => [['box' => self::BOX, 'entityType' => 'PERSON'], 'A region confidence must be a number from 0 to 1.'],
			'box missing' => [['entityType' => 'PERSON', 'confidence' => 0.5], 'region.box must be an object with x, y, w and h.'],
		];
	}

	#[DataProvider('malformedRegions')]
	public function testAMalformedRegionIsRefusedWithItsReason(mixed $region, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		ImageRegion::fromDetector($region, 'd');
	}

	public function testABoxReachingOutsideTheImageIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('region.box reaches outside the image.');

		ImageRegion::fromDetector(
			['box' => ['x' => 0.8, 'y' => 0.0, 'w' => 0.5, 'h' => 0.1], 'entityType' => 'PERSON', 'confidence' => 0.5],
			'd'
		);
	}

	public function testStoringARegionKeepsEverythingButTheRelation(): void {
		$region = new ImageRegion(null, self::BOX, 'PERSON', new RegionFinding(0.9, ImageRegion::SOURCE_OCR));

		$stored = $region->withRelation(42);

		$this->assertNull($region->relationId);
		$this->assertSame(42, $stored->relationId);
		$this->assertSame(
			array_diff_key($region->toArray(), ['relationId' => 1]),
			array_diff_key($stored->toArray(), ['relationId' => 1])
		);
		$this->assertSame('ocr-text', $stored->source);
	}
}
