<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A photo is reached only through an album linked to the object, and only when the album holds it.
 *
 * @spec openspec/specs/integration-photos/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Photos;

use OCA\OpenRegister\Db\PhotoLink;
use OCA\OpenRegister\Db\PhotoLinkMapperInterface;
use OCA\OpenRegister\Service\Photos\AlbumPhotoFile;
use OCA\OpenRegister\Service\Photos\PhotoRef;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Unit tests for AlbumPhotoFile.
 */
#[CoversClass(AlbumPhotoFile::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(PhotoLink::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(PhotoRef::class)]
final class AlbumPhotoFileTest extends TestCase {

	/**
	 * A file in a linked album is read from the album owner's folder.
	 *
	 * @return void
	 */
	public function testAFileInALinkedAlbumIsFound(): void {
		$photo = $this->createMock(originalClassName: File::class);
		$this->assertSame(expected: $photo, actual: $this->subject(linked: true, albumFiles: [41, 42], node: $photo, owner: 'anna')->find(objectUuid: 'obj-1', ref: new PhotoRef(albumId: 7, fileId: 42)));
	}//end testAFileInALinkedAlbumIsFound()

	/**
	 * An album that is not linked to the object gives nothing.
	 *
	 * @return void
	 */
	public function testAnUnlinkedAlbumGivesNothing(): void {
		$this->assertNull(actual: $this->subject(linked: false, albumFiles: [42], node: $this->createMock(originalClassName: File::class))->find(objectUuid: 'obj-1', ref: new PhotoRef(albumId: 7, fileId: 42)));
	}//end testAnUnlinkedAlbumGivesNothing()

	/**
	 * A file outside the album gives nothing, even when its owner could read it.
	 *
	 * @return void
	 */
	public function testAFileOutsideTheAlbumGivesNothing(): void {
		$this->assertNull(actual: $this->subject(linked: true, albumFiles: [41], node: $this->createMock(originalClassName: File::class))->find(objectUuid: 'obj-1', ref: new PhotoRef(albumId: 7, fileId: 42)));
	}//end testAFileOutsideTheAlbumGivesNothing()

	/**
	 * A folder under the id, or a missing node, gives nothing.
	 *
	 * @return void
	 */
	public function testANodeThatIsNotAFileGivesNothing(): void {
		$this->assertNull(actual: $this->subject(linked: true, albumFiles: [42], node: $this->createMock(originalClassName: Folder::class))->find(objectUuid: 'obj-1', ref: new PhotoRef(albumId: 7, fileId: 42)));
		$this->assertNull(actual: $this->subject(linked: true, albumFiles: [42], node: null)->find(objectUuid: 'obj-1', ref: new PhotoRef(albumId: 7, fileId: 42)));
	}//end testANodeThatIsNotAFileGivesNothing()

	/**
	 * Without Photos the album cannot be read, so nothing is found.
	 *
	 * @return void
	 */
	public function testWithoutPhotosNothingIsFound(): void {
		$links = $this->createMock(originalClassName: PhotoLinkMapperInterface::class);
		$links->method('findByObjectAndAlbum')->willReturn($this->link(owner: 'anna'));
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no Photos'));

		$this->assertNull(actual: (new AlbumPhotoFile(links: $links, container: $container))->find(objectUuid: 'obj-1', ref: new PhotoRef(albumId: 7, fileId: 42)));
	}//end testWithoutPhotosNothingIsFound()

	/**
	 * A linked album lists its photos in the album's order, with name, type and preview URL.
	 *
	 * @return void
	 */
	public function testALinkedAlbumListsItsPhotosInOrder(): void {
		$photos = $this->subject(linked: true, albumFiles: [43, 41, 42], node: null)->listIn(objectUuid: 'obj-1', albumId: 7);

		$this->assertSame(expected: [43, 41, 42], actual: array_column(array: $photos, column_key: 'fileId'));
		$this->assertSame(expected: 'photo-43.jpg', actual: $photos[0]['name']);
		$this->assertSame(expected: 'image/jpeg', actual: $photos[0]['mimetype']);
		$this->assertSame(expected: '/preview/43', actual: $photos[0]['previewUrl']);
	}//end testALinkedAlbumListsItsPhotosInOrder()

	/**
	 * An album that is not linked to the object is not listed at all.
	 *
	 * @return void
	 */
	public function testAnUnlinkedAlbumIsNotListed(): void {
		$this->assertNull(actual: $this->subject(linked: false, albumFiles: [42], node: null)->listIn(objectUuid: 'obj-1', albumId: 7));
	}//end testAnUnlinkedAlbumIsNotListed()

	/**
	 * A linked album Photos cannot read lists no photos.
	 *
	 * @return void
	 */
	public function testWithoutPhotosALinkedAlbumListsNothing(): void {
		$links = $this->createMock(originalClassName: PhotoLinkMapperInterface::class);
		$links->method('findByObjectAndAlbum')->willReturn($this->link(owner: 'anna'));
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no Photos'));

		$this->assertSame(expected: [], actual: (new AlbumPhotoFile(links: $links, container: $container))->listIn(objectUuid: 'obj-1', albumId: 7));
	}//end testWithoutPhotosALinkedAlbumListsNothing()

	/**
	 * The subject with a link, an album and a node.
	 *
	 * @param bool        $linked     Whether the album is linked to the object.
	 * @param array<int>  $albumFiles The file ids in the album.
	 * @param object|null $node       The node under the file id.
	 * @param string      $owner      The user who linked the album.
	 *
	 * @return AlbumPhotoFile
	 */
	private function subject(bool $linked, array $albumFiles, ?object $node, string $owner='anna'): AlbumPhotoFile {
		$links = $this->createMock(originalClassName: PhotoLinkMapperInterface::class);
		$links->method('findByObjectAndAlbum')->with('obj-1', 7)->willReturn(($linked === true) ? $this->link(owner: $owner) : null);

		$mapper = new class($albumFiles) {
			public function __construct(private readonly array $ids) {
			}

			public function getForAlbumIdAndUserWithFiles(int $albumId, string $uid, array $filters): array {
				return array_map(
					static fn (int $id): object => new class($id) {
						public function __construct(private readonly int $id) {
						}

						public function getFileId(): int {
							return $this->id;
						}

						public function getName(): string {
							return 'photo-'.$this->id.'.jpg';
						}

						public function getMimeType(): string {
							return 'image/jpeg';
						}
					},
					$this->ids
				);
			}
		};
		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('getFirstNodeById')->with(42)->willReturn($node);
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->method('getUserFolder')->with($owner)->willReturn($folder);

		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(static fn (string $route, array $args): string => '/preview/'.$args['fileId']);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				AlbumPhotoFile::ALBUM_MAPPER => $mapper,
				IURLGenerator::class => $urls,
				default => $root,
			}
		);

		return new AlbumPhotoFile(links: $links, container: $container);
	}//end subject()

	/**
	 * A link row linked by a user.
	 *
	 * @param string $owner The user who linked the album.
	 *
	 * @return PhotoLink
	 */
	private function link(string $owner): PhotoLink {
		$link = new PhotoLink();
		$link->setLinkedBy($owner);

		return $link;
	}//end link()
}//end class
