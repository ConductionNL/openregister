<?php

/**
 * Unit tests for TypedImage and FileRegions, the two halves of a burn's arguments.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\FileRegions;
use OCA\OpenRegister\Service\File\ImageBurner;
use OCA\OpenRegister\Service\File\ImageRegion;
use OCA\OpenRegister\Service\File\RegionFinding;
use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Service\File\TypedImage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TypedImage::class)]
#[CoversClass(FileRegions::class)]
#[UsesClass(ImageBurner::class)]
#[UsesClass(ImageRegion::class)]
#[UsesClass(ImageRegionNotBurnableException::class)]
final class BurnArgumentsTest extends TestCase {

	public function testATypedImageKeepsItsBytesAndType(): void {
		$image = new TypedImage(bytes: "\x89PNG", mimeType: 'image/png');

		$this->assertSame(["\x89PNG", 'image/png'], [$image->bytes, $image->mimeType]);
	}

	public function testFileRegionsKeepTheRegionsInOrderAndTheFileName(): void {
		$first  = new ImageRegion(page: 1, box: ['x' => 0.0, 'y' => 0.0, 'w' => 0.5, 'h' => 0.5], entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'));
		$second = new ImageRegion(page: 2, box: ['x' => 0.5, 'y' => 0.5, 'w' => 0.5, 'h' => 0.5], entityType: 'SIGNATURE', finding: new RegionFinding(confidence: 0.8, source: 'ocr-text'));

		$regions = new FileRegions(regions: [$first, $second], fileName: 'scan.tif');

		$this->assertSame([[$first, $second], 'scan.tif'], [$regions->regions, $regions->fileName]);
	}

	public function testTheBurnerReadsTheTypeFromTheImageAndTheNameFromTheRegions(): void {
		try {
			(new ImageBurner())->burn(new TypedImage(bytes: 'GIF89a', mimeType: 'image/gif'), new FileRegions(regions: [], fileName: 'scan.gif'));
			$this->fail('A GIF was burned');
		} catch (ImageRegionNotBurnableException $refused) {
			$this->assertStringContainsString('scan.gif', $refused->getMessage());
			$this->assertStringContainsString('image/gif images cannot be burned', $refused->getMessage());
		}
	}
}//end class
