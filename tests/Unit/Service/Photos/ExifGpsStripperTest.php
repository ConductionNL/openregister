<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * GPS data is dropped from extracted EXIF, flat or by section, and nothing else is.
 *
 * @spec openspec/changes/photos-exif-cache/specs/integration-photos/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Photos;

use OCA\OpenRegister\Service\Photos\ExifGpsStripper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ExifGpsStripper.
 */
#[CoversClass(ExifGpsStripper::class)]
final class ExifGpsStripperTest extends TestCase {

	/**
	 * Flat GPS tags go, the camera tags stay.
	 *
	 * @return void
	 */
	public function testFlatGpsTagsAreDropped(): void {
		$stripped = ExifGpsStripper::strip(exif: [
			'Make' => 'Canon',
			'DateTimeOriginal' => '2026:12:01 10:00:00',
			'GPSLatitude' => ['52/1', '5/1', '0/1'],
			'GPSLatitudeRef' => 'N',
			'GPSLongitude' => ['4/1', '18/1', '0/1'],
			'GPSVersion' => "\x02\x02\x00\x00",
			'SectionsFound' => 'ANY_TAG, IFD0, EXIF, GPS',
		]);

		$this->assertSame(
			expected: ['Make' => 'Canon', 'DateTimeOriginal' => '2026:12:01 10:00:00', 'SectionsFound' => 'ANY_TAG, IFD0, EXIF'],
			actual: $stripped
		);
	}//end testFlatGpsTagsAreDropped()

	/**
	 * A GPS section, as `exif_read_data` returns with sections on, goes whole.
	 *
	 * @return void
	 */
	public function testTheGpsSectionIsDropped(): void {
		$stripped = ExifGpsStripper::strip(exif: [
			'IFD0' => ['Make' => 'Canon'],
			'GPS' => ['GPSLatitude' => ['52/1', '5/1', '0/1']],
			'EXIF' => ['ExposureTime' => '1/125', 'GPSInfo' => 1234],
		]);

		$this->assertSame(
			expected: ['IFD0' => ['Make' => 'Canon'], 'EXIF' => ['ExposureTime' => '1/125']],
			actual: $stripped
		);
	}//end testTheGpsSectionIsDropped()

	/**
	 * EXIF without GPS comes back unchanged.
	 *
	 * @return void
	 */
	public function testExifWithoutGpsIsUnchanged(): void {
		$exif = ['Make' => 'Nikon', 'Model' => 'Z6', 'COMPUTED' => ['Width' => 6000]];

		$this->assertSame(expected: $exif, actual: ExifGpsStripper::strip(exif: $exif));
	}//end testExifWithoutGpsIsUnchanged()
}//end class
