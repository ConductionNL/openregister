<?php

/**
 * Unit tests for ImageRegion: a detector's region is read strictly, its entity
 * type normalised, and a relation is added on a copy.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use InvalidArgumentException;
use OCA\OpenRegister\Service\File\ImageRegion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\File\ImageRegion::class)]
class ImageRegionTest extends TestCase {

	/**
	 * A valid region is read with a trimmed, upper-case entity type and no relation.
	 *
	 * @return void
	 */
	public function testAValidRegionIsReadAndNormalised(): void {
		$region = ImageRegion::fromDetector(
			region: ['page' => 2, 'box' => ['x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.4], 'entityType' => ' face ', 'confidence' => 1],
			source: 'anonymiq'
		);

		$this->assertSame(
			[
				'page' => 2,
				'box' => ['x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.4],
				'entityType' => 'FACE',
				'confidence' => 1.0,
				'source' => 'anonymiq',
				'relationId' => null,
			],
			$region->toArray()
		);
	}//end testAValidRegionIsReadAndNormalised()

	/**
	 * A region without a page applies to a single-page image.
	 *
	 * @return void
	 */
	public function testARegionWithoutAPageIsAccepted(): void {
		$region = ImageRegion::fromDetector(
			region: ['box' => ['x' => 0, 'y' => 0, 'w' => 1, 'h' => 1], 'entityType' => 'PERSON', 'confidence' => 0.5],
			source: ImageRegion::SOURCE_OCR
		);

		$this->assertNull($region->page);
		$this->assertSame('ocr-text', $region->source);
	}//end testARegionWithoutAPageIsAccepted()

	/**
	 * Regions a detector should never send, and the refusal each gets.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function badRegions(): array {
		$box     = ['x' => 0.1, 'y' => 0.1, 'w' => 0.1, 'h' => 0.1];
		$outside = ['x' => 0.8, 'y' => 0, 'w' => 0.5, 'h' => 0.1];
		$badPage = 'A region page must be null or a whole number from 1.';
		return [
			'not an object' => ['face', 'A region must be an object.'],
			'page zero' => [['page' => 0, 'box' => $box, 'entityType' => 'FACE', 'confidence' => 0.9], $badPage],
			'page as text' => [['page' => '1', 'box' => $box, 'entityType' => 'FACE', 'confidence' => 0.9], $badPage],
			'no entity type' => [['box' => $box, 'confidence' => 0.9], 'A region needs an entityType.'],
			'blank entity type' => [['box' => $box, 'entityType' => '  ', 'confidence' => 0.9], 'A region needs an entityType.'],
			'confidence above 1' => [['box' => $box, 'entityType' => 'FACE', 'confidence' => 1.5], 'A region confidence must be a number from 0 to 1.'],
			'confidence below 0' => [['box' => $box, 'entityType' => 'FACE', 'confidence' => -0.1], 'A region confidence must be a number from 0 to 1.'],
			'confidence as text' => [['box' => $box, 'entityType' => 'FACE', 'confidence' => '0.9'], 'A region confidence must be a number from 0 to 1.'],
			'box outside the image' => [['box' => $outside, 'entityType' => 'FACE', 'confidence' => 0.9], 'region.box reaches outside the image.'],
		];
	}//end badRegions()

	/**
	 * A malformed region is refused with a message that names what is wrong.
	 *
	 * @param mixed  $region  The detector's region.
	 * @param string $message The expected refusal.
	 *
	 * @return void
	 */
	#[DataProvider('badRegions')]
	public function testAMalformedRegionIsRefused(mixed $region, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		ImageRegion::fromDetector(region: $region, source: 'anonymiq');
	}//end testAMalformedRegionIsRefused()

	/**
	 * A relation is added on a copy that keeps every other field.
	 *
	 * @return void
	 */
	public function testARelationIsAddedOnACopy(): void {
		$region = new ImageRegion(page: 1, box: ['x' => 0.0, 'y' => 0.0, 'w' => 0.5, 'h' => 0.5], entityType: 'FACE', confidence: 0.75, source: 'anonymiq');
		$linked = $region->withRelation(relationId: 17);

		$this->assertNull($region->relationId);
		$this->assertSame(17, $linked->relationId);
		$this->assertSame(array_merge($region->toArray(), ['relationId' => 17]), $linked->toArray());
	}//end testARelationIsAddedOnACopy()
}//end class
