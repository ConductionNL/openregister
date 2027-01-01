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

use OCA\OpenRegister\Controller\PhotoExifController;
use OCA\OpenRegister\Controller\Support\PhotoExifControllerServices;
use OCA\OpenRegister\Controller\Support\PhotoLinksControllerServices;
use OCA\OpenRegister\Service\PhotoLinkServiceInterface;
use OCA\OpenRegister\Service\Photos\AlbumPhotoFile;
use OCA\OpenRegister\Service\Photos\PhotoExifCache;
use OCA\OpenRegister\Service\Photos\PhotoExifReach;
use OCA\OpenRegister\Service\Photos\PhotoRef;
use OCP\Files\File;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * PhotoExifController::exif() and ::files().
 */
#[CoversClass(PhotoExifController::class)]
#[UsesClass(PhotoExifControllerServices::class)]
#[UsesClass(PhotoLinksControllerServices::class)]
#[UsesClass(PhotoExifReach::class)]
#[UsesClass(PhotoRef::class)]
class PhotoExifControllerTest extends LinkedSourceGoldenTestCase {

	private PhotoLinkServiceInterface&MockObject $links;

	private AlbumPhotoFile&MockObject $photoFiles;

	private PhotoExifCache&MockObject $exifCache;

	private PhotoExifController $controller;

	protected function setUp(): void {
		parent::setUp();
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key): string => ['register' => 'r', 'schema' => 's', 'id' => 'o', 'albumId' => '7', 'fileId' => '42'][$key] ?? ''
		);
		$this->links      = $this->createMock(PhotoLinkServiceInterface::class);
		$this->photoFiles = $this->createMock(AlbumPhotoFile::class);
		$this->exifCache  = $this->createMock(PhotoExifCache::class);
		$this->controller = new PhotoExifController(
			$request,
			new PhotoExifControllerServices(
				new PhotoLinksControllerServices($this->links, $this->objectService),
				new PhotoExifReach($this->photoFiles, $this->exifCache)
			)
		);
	}

	public function testAPhotoOfALinkedAlbumAnswersItsExif(): void {
		$this->links->method('isPhotosAvailable')->willReturn(true);
		$this->givenObject();
		$file = $this->createMock(File::class);
		$this->photoFiles->expects($this->once())->method('find')->with('abc-123', new PhotoRef(7, 42))->willReturn($file);
		$this->exifCache->method('exifOf')->with($file)->willReturn(['Make' => 'Canon']);
		$this->exifCache->method('stripsGps')->willReturn(true);

		$this->assertResponse(200, ['fileId' => 42, 'exif' => ['Make' => 'Canon'], 'gpsStripped' => true], $this->controller->exif());
	}

	public function testAPhotoOutsideTheLinkedAlbumsIsNotFound(): void {
		$this->links->method('isPhotosAvailable')->willReturn(true);
		$this->givenObject();
		$this->photoFiles->method('find')->willReturn(null);
		$this->exifCache->expects($this->never())->method('exifOf');

		$this->assertResponse(404, ['error' => 'Photo not found'], $this->controller->exif());
	}

	public function testAnUnreadableObjectIsNotFound(): void {
		$this->links->method('isPhotosAvailable')->willReturn(true);
		$this->givenNoObject();
		$this->photoFiles->expects($this->never())->method('find');

		$this->assertNotFound($this->controller->exif());
	}

	public function testAMissingObjectIsNotFound(): void {
		$this->links->method('isPhotosAvailable')->willReturn(true);
		$this->givenObjectLookupThrows();

		$this->assertNotFound($this->controller->exif());
	}

	public function testWithoutPhotosTheEndpointAnswers501(): void {
		$this->links->method('isPhotosAvailable')->willReturn(false);
		$this->givenObjectNeverResolved();

		$this->assertResponse(501, ['error' => 'NC Photos app is not installed', 'code' => 'APP_NOT_AVAILABLE'], $this->controller->exif());
	}
	public function testALinkedAlbumListsItsPhotos(): void {
		$this->links->method('isPhotosAvailable')->willReturn(true);
		$this->givenObject();
		$photos = [
			['fileId' => 41, 'name' => 'a.jpg', 'mimetype' => 'image/jpeg', 'previewUrl' => '/core/preview?fileId=41'],
			['fileId' => 42, 'name' => 'b.jpg', 'mimetype' => 'image/jpeg', 'previewUrl' => '/core/preview?fileId=42'],
			['fileId' => 43, 'name' => 'c.png', 'mimetype' => 'image/png', 'previewUrl' => '/core/preview?fileId=43'],
		];
		$this->photoFiles->expects($this->once())->method('listIn')->with('abc-123', 7)->willReturn($photos);

		$this->assertResponse(200, ['results' => $photos], $this->controller->files());
	}

	public function testAnAlbumNotLinkedToTheObjectIsNotFound(): void {
		$this->links->method('isPhotosAvailable')->willReturn(true);
		$this->givenObject();
		$this->photoFiles->method('listIn')->willReturn(null);

		$this->assertResponse(404, ['error' => 'Album not found'], $this->controller->files());
	}

	public function testTheAlbumOfAnUnreadableObjectIsNotListed(): void {
		$this->links->method('isPhotosAvailable')->willReturn(true);
		$this->givenNoObject();
		$this->photoFiles->expects($this->never())->method('listIn');

		$this->assertNotFound($this->controller->files());
	}

	public function testWithoutPhotosTheListAnswers501(): void {
		$this->links->method('isPhotosAvailable')->willReturn(false);
		$this->givenObjectNeverResolved();
		$this->photoFiles->expects($this->never())->method('listIn');

		$this->assertResponse(501, ['error' => 'NC Photos app is not installed', 'code' => 'APP_NOT_AVAILABLE'], $this->controller->files());
	}
}//end class
