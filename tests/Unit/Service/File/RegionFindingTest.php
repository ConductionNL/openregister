<?php

/**
 * Unit tests for RegionFinding.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\ImageRegion;
use OCA\OpenRegister\Service\File\RegionFinding;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A finding carries what a region needs beyond where it is and what it holds.
 */
#[CoversClass(RegionFinding::class)]
class RegionFindingTest extends TestCase {

	public function testAFindingKeepsItsValuesAndHasNoRelationYet(): void {
		$finding = new RegionFinding(confidence: 0.75, source: 'detector-1');

		$this->assertSame(0.75, $finding->confidence);
		$this->assertSame('detector-1', $finding->source);
		$this->assertNull($finding->relationId);
	}

	public function testARegionReadsItsFindingThroughItsOwnProperties(): void {
		$box = ['x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.4];
		$region = new ImageRegion(
			page: 2,
			box: $box,
			entityType: 'PERSON',
			finding: new RegionFinding(confidence: 0.5, source: ImageRegion::SOURCE_OCR, relationId: 9)
		);

		$this->assertSame(0.5, $region->confidence);
		$this->assertSame(ImageRegion::SOURCE_OCR, $region->source);
		$this->assertSame(9, $region->relationId);
		$this->assertSame(
			['page' => 2, 'box' => $box, 'entityType' => 'PERSON', 'confidence' => 0.5, 'source' => 'ocr-text', 'relationId' => 9],
			$region->toArray()
		);
	}
}
