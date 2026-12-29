<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The EXIF endpoint answers a photo of a linked album of a readable object, and nothing else.
 *
 * @spec openspec/specs/integration-photos/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\PhotoLinksController;
use OCA\OpenRegister\Controller\Support\PhotoLinkBackends;
use OCA\OpenRegister\Controller\Support\PhotoLinksControllerServices;
use OCA\OpenRegister\Service\PhotoLinkServiceInterface;
use OCA\OpenRegister\Service\Photos\AlbumPhotoFile;
use OCA\OpenRegister\Service\Photos\AlbumPhotoRef;
use OCA\OpenRegister\Service\Photos\PhotoExifServices;
use OCA\OpenRegister\Service\Photos\PhotoExifCache;
use OCP\Files\File;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * PhotoLinksController::exif().
 */
class PhotoLinksControllerExifTest extends LinkedSourceGoldenTestCase {

	private AlbumPhotoFile&MockObject $photoFiles;

	private PhotoExifCache&MockObject $exifCache;

	private PhotoLinksController $controller;

	protected function setUp(): void {
		parent::setUp();
		$service = $this->createMock(PhotoLinkServiceInterface::class);
		$service->method('isPhotosAvailable')->willReturn(true);
		$this->photoFiles = $this->createMock(AlbumPhotoFile::class);
		$this->exifCache  = $this->createMock(PhotoExifCache::class);
		$this->controller = new PhotoLinksController(
			$this->request,
			new PhotoLinksControllerServices(new PhotoLinkBackends($service, $this->objectService), new PhotoExifServices($this->photoFiles, $this->exifCache))
		);
	}

	public function testAPhotoOfALinkedAlbumAnswersItsExif(): void {
		$this->givenObject();
		$file = $this->createMock(File::class);
		$this->photoFiles->expects($this->once())->method('find')->with('abc-123', new AlbumPhotoRef(albumId: 7, fileId: 42))->willReturn($file);
		$this->exifCache->method('exifOf')->with($file)->willReturn(['Make' => 'Canon']);
		$this->exifCache->method('stripsGps')->willReturn(true);

		$this->assertResponse(200, ['fileId' => 42, 'exif' => ['Make' => 'Canon'], 'gpsStripped' => true], $this->controller->exif('r', 's', 'o', '7', '42'));
	}

	public function testAPhotoOutsideTheLinkedAlbumsIsNotFound(): void {
		$this->givenObject();
		$this->photoFiles->method('find')->willReturn(null);
		$this->exifCache->expects($this->never())->method('exifOf');

		$this->assertResponse(404, ['error' => 'Photo not found'], $this->controller->exif('r', 's', 'o', '7', '42'));
	}

	public function testAnUnreadableObjectIsNotFound(): void {
		$this->givenNoObject();
		$this->photoFiles->expects($this->never())->method('find');

		$this->assertNotFound($this->controller->exif('r', 's', 'o', '7', '42'));
	}
}//end class
