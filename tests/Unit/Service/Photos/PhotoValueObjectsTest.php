<?php

/**
 * Unit tests for the photo value objects and collaborator bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/integration-photos/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Photos;

use Error;
use OCA\OpenRegister\Controller\Support\PhotoLinkBackends;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\PhotoLinkServiceInterface;
use OCA\OpenRegister\Service\Photos\AlbumPhotoFileServices;
use OCA\OpenRegister\Service\Photos\AlbumPhotoRef;
use OCA\OpenRegister\Service\Photos\AlbumPhotoFile;
use OCA\OpenRegister\Service\Photos\PhotoExifCache;
use OCA\OpenRegister\Service\Photos\PhotoExifReader;
use OCA\OpenRegister\Service\Photos\PhotoExifRow;
use OCA\OpenRegister\Service\Photos\PhotoExifServices;
use OCA\OpenRegister\Service\Photos\PhotoExifSources;
use OCA\OpenRegister\Service\Photos\PhotoExifStore;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The photo value objects keep what they are given, unchanged and read-only.
 */
#[CoversClass(AlbumPhotoRef::class)]
#[CoversClass(AlbumPhotoFileServices::class)]
#[CoversClass(PhotoExifRow::class)]
#[CoversClass(PhotoExifSources::class)]
#[CoversClass(PhotoExifServices::class)]
#[CoversClass(PhotoLinkBackends::class)]
final class PhotoValueObjectsTest extends TestCase {

	/**
	 * A ref keeps the album and the file id apart.
	 *
	 * @return void
	 */
	public function testAlbumPhotoRefKeepsAlbumAndFile(): void {
		$ref = new AlbumPhotoRef(albumId: 7, fileId: 42);

		$this->assertSame(expected: 7, actual: $ref->albumId);
		$this->assertSame(expected: 42, actual: $ref->fileId);
	}//end testAlbumPhotoRefKeepsAlbumAndFile()

	/**
	 * Two refs to the same photo are equal, so a mock expectation can match on one.
	 *
	 * @return void
	 */
	public function testEqualRefsCompareEqual(): void {
		$this->assertEquals(expected: new AlbumPhotoRef(albumId: 7, fileId: 42), actual: new AlbumPhotoRef(albumId: 7, fileId: 42));
		$this->assertNotEquals(expected: new AlbumPhotoRef(albumId: 7, fileId: 42), actual: new AlbumPhotoRef(albumId: 42, fileId: 7));
	}//end testEqualRefsCompareEqual()

	/**
	 * A row keeps the etag and the EXIF as given.
	 *
	 * @return void
	 */
	public function testPhotoExifRowKeepsEtagAndExif(): void {
		$row = new PhotoExifRow(etag: 'etag-1', exif: ['Make' => 'Canon', 'IFD0' => ['Model' => 'EOS']]);

		$this->assertSame(expected: 'etag-1', actual: $row->etag);
		$this->assertSame(expected: ['Make' => 'Canon', 'IFD0' => ['Model' => 'EOS']], actual: $row->exif);

		$this->expectException(Error::class);
		$row->etag = 'etag-2';
	}//end testPhotoExifRowKeepsEtagAndExif()

	/**
	 * The bundles hand back the very collaborators they were built with.
	 *
	 * @return void
	 */
	public function testBundlesKeepTheirCollaborators(): void {
		$container = $this->createMock(ContainerInterface::class);
		$root      = $this->createMock(IRootFolder::class);
		$files     = new AlbumPhotoFileServices(container: $container, rootFolder: $root);
		$this->assertSame(expected: $container, actual: $files->container);
		$this->assertSame(expected: $root, actual: $files->rootFolder);

		$store   = $this->createMock(PhotoExifStore::class);
		$reader  = $this->createMock(PhotoExifReader::class);
		$sources = new PhotoExifSources(store: $store, reader: $reader);
		$this->assertSame(expected: $store, actual: $sources->store);
		$this->assertSame(expected: $reader, actual: $sources->reader);

		$photoFiles = $this->createMock(AlbumPhotoFile::class);
		$exifCache  = $this->createMock(PhotoExifCache::class);
		$exif       = new PhotoExifServices(photoFiles: $photoFiles, exifCache: $exifCache);
		$this->assertSame(expected: $photoFiles, actual: $exif->photoFiles);
		$this->assertSame(expected: $exifCache, actual: $exif->exifCache);

		$links    = $this->createMock(PhotoLinkServiceInterface::class);
		$objects  = $this->createMock(ObjectOperationsInterface::class);
		$backends = new PhotoLinkBackends(photoLinkService: $links, objectService: $objects);
		$this->assertSame(expected: $links, actual: $backends->photoLinkService);
		$this->assertSame(expected: $objects, actual: $backends->objectService);
	}//end testBundlesKeepTheirCollaborators()
}//end class
