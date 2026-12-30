<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The photo EXIF value objects carry what they are given.
 *
 * @spec openspec/specs/integration-photos/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Photos;

use OCA\OpenRegister\Service\Photos\AlbumPhotoFile;
use OCA\OpenRegister\Service\Photos\PhotoExifCache;
use OCA\OpenRegister\Service\Photos\PhotoExifReach;
use OCA\OpenRegister\Service\Photos\PhotoExifReader;
use OCA\OpenRegister\Service\Photos\PhotoExifSources;
use OCA\OpenRegister\Service\Photos\PhotoExifStamp;
use OCA\OpenRegister\Service\Photos\PhotoExifStore;
use OCA\OpenRegister\Service\Photos\PhotoRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PhotoRef, PhotoExifStamp, PhotoExifSources and PhotoExifReach.
 */
#[CoversClass(PhotoRef::class)]
#[CoversClass(PhotoExifStamp::class)]
#[CoversClass(PhotoExifSources::class)]
#[CoversClass(PhotoExifReach::class)]
final class PhotoExifValuesTest extends TestCase {

	/**
	 * Each value object keeps its parts.
	 *
	 * @return void
	 */
	public function testTheValuesKeepTheirParts(): void {
		$ref = new PhotoRef(albumId: 7, fileId: 42);
		$this->assertSame(expected: [7, 42], actual: [$ref->albumId, $ref->fileId]);

		$stamp = new PhotoExifStamp(fileId: 42, etag: 'etag-1');
		$this->assertSame(expected: [42, 'etag-1'], actual: [$stamp->fileId, $stamp->etag]);

		$store   = $this->createMock(originalClassName: PhotoExifStore::class);
		$reader  = $this->createMock(originalClassName: PhotoExifReader::class);
		$sources = new PhotoExifSources(store: $store, reader: $reader);
		$this->assertSame(expected: [$store, $reader], actual: [$sources->store, $sources->reader]);

		$files = $this->createMock(originalClassName: AlbumPhotoFile::class);
		$cache = $this->createMock(originalClassName: PhotoExifCache::class);
		$reach = new PhotoExifReach(photoFiles: $files, exifCache: $cache);
		$this->assertSame(expected: [$files, $cache], actual: [$reach->photoFiles, $reach->exifCache]);
	}//end testTheValuesKeepTheirParts()
}//end class
