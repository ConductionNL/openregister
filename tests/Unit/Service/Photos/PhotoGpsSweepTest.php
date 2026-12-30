<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The GPS sweep rewrites only the cached rows that hold coordinates, across batches.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Photos;

use OCA\OpenRegister\Service\Photos\ExifGpsStripper;
use OCA\OpenRegister\Service\Photos\PhotoExifStore;
use OCA\OpenRegister\Service\Photos\PhotoGpsSweep;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PhotoGpsSweep.
 */
#[CoversClass(PhotoGpsSweep::class)]
#[UsesClass(ExifGpsStripper::class)]
final class PhotoGpsSweepTest extends TestCase {

	/**
	 * A row with GPS tags is rewritten without them; a row without any is left alone.
	 *
	 * @return void
	 */
	public function testOnlyRowsWithCoordinatesAreRewritten(): void {
		$rows  = [
			['fileId' => 1, 'exif' => ['Make' => 'Canon', 'GPSLatitude' => ['52/1']]],
			['fileId' => 2, 'exif' => ['Make' => 'Nikon']],
		];
		$store = $this->createMock(originalClassName: PhotoExifStore::class);
		$store->method('rowsAfter')->willReturn($rows);
		$written = [];
		$store->method('replaceExif')->willReturnCallback(
			static function (int $fileId, array $exif) use (&$written): void {
				$written[$fileId] = $exif;
			}
		);

		$this->assertSame(expected: 1, actual: (new PhotoGpsSweep(store: $store))->run());
		$this->assertSame(expected: [1 => ['Make' => 'Canon']], actual: $written);
	}//end testOnlyRowsWithCoordinatesAreRewritten()

	/**
	 * A full batch makes the sweep ask again from the last file id it saw, until a short batch ends it.
	 *
	 * @return void
	 */
	public function testAFullBatchIsFollowedByTheNextOne(): void {
		$first = [];
		for ($id = 1; $id <= 200; $id++) {
			$first[] = ['fileId' => $id, 'exif' => ['GPSLatitude' => ['1/1']]];
		}

		$asked = [];
		$store = $this->createMock(originalClassName: PhotoExifStore::class);
		$store->method('rowsAfter')->willReturnCallback(
			static function (int $afterFileId, int $limit) use (&$asked, $first): array {
				$asked[] = $afterFileId;
				if ($afterFileId === 0) {
					return $first;
				}

				return [['fileId' => 201, 'exif' => ['GPSLongitude' => ['4/1']]]];
			}
		);
		$store->expects($this->exactly(count: 201))->method('replaceExif');

		$this->assertSame(expected: 201, actual: (new PhotoGpsSweep(store: $store))->run());
		$this->assertSame(expected: [0, 200], actual: $asked);
	}//end testAFullBatchIsFollowedByTheNextOne()

	/**
	 * An empty cache is swept without a write.
	 *
	 * @return void
	 */
	public function testAnEmptyCacheWritesNothing(): void {
		$store = $this->createMock(originalClassName: PhotoExifStore::class);
		$store->method('rowsAfter')->willReturn([]);
		$store->expects($this->never())->method('replaceExif');

		$this->assertSame(expected: 0, actual: (new PhotoGpsSweep(store: $store))->run());
	}//end testAnEmptyCacheWritesNothing()
}//end class
