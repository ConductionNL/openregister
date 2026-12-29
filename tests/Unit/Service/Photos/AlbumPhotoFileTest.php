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
use OCA\OpenRegister\Service\Photos\AlbumPhotoFileServices;
use OCA\OpenRegister\Service\Photos\AlbumPhotoRef;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Unit tests for AlbumPhotoFile.
 */
#[CoversClass(AlbumPhotoFile::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(PhotoLink::class)]
final class AlbumPhotoFileTest extends TestCase {

	/**
	 * A file in a linked album is read from the album owner's folder.
	 *
	 * @return void
	 */
	public function testAFileInALinkedAlbumIsFound(): void {
		$photo = $this->createMock(File::class);
		$this->assertSame(expected: $photo, actual: $this->subject(linked: true, albumFiles: [41, 42], node: $photo, owner: 'anna')->find(objectUuid: 'obj-1', ref: new AlbumPhotoRef(albumId: 7, fileId: 42)));
	}//end testAFileInALinkedAlbumIsFound()

	/**
	 * An album that is not linked to the object gives nothing.
	 *
	 * @return void
	 */
	public function testAnUnlinkedAlbumGivesNothing(): void {
		$this->assertNull($this->subject(linked: false, albumFiles: [42], node: $this->createMock(File::class))->find(objectUuid: 'obj-1', ref: new AlbumPhotoRef(albumId: 7, fileId: 42)));
	}//end testAnUnlinkedAlbumGivesNothing()

	/**
	 * A file outside the album gives nothing, even when its owner could read it.
	 *
	 * @return void
	 */
	public function testAFileOutsideTheAlbumGivesNothing(): void {
		$this->assertNull($this->subject(linked: true, albumFiles: [41], node: $this->createMock(File::class))->find(objectUuid: 'obj-1', ref: new AlbumPhotoRef(albumId: 7, fileId: 42)));
	}//end testAFileOutsideTheAlbumGivesNothing()

	/**
	 * A folder under the id, or a missing node, gives nothing.
	 *
	 * @return void
	 */
	public function testANodeThatIsNotAFileGivesNothing(): void {
		$this->assertNull($this->subject(linked: true, albumFiles: [42], node: $this->createMock(Folder::class))->find(objectUuid: 'obj-1', ref: new AlbumPhotoRef(albumId: 7, fileId: 42)));
		$this->assertNull($this->subject(linked: true, albumFiles: [42], node: null)->find(objectUuid: 'obj-1', ref: new AlbumPhotoRef(albumId: 7, fileId: 42)));
	}//end testANodeThatIsNotAFileGivesNothing()

	/**
	 * Without Photos the album cannot be read, so nothing is found.
	 *
	 * @return void
	 */
	public function testWithoutPhotosNothingIsFound(): void {
		$links = $this->createMock(PhotoLinkMapperInterface::class);
		$links->method('findByObjectAndAlbum')->willReturn($this->link(owner: 'anna'));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no Photos'));

		$this->assertNull((new AlbumPhotoFile(links: $links, services: new AlbumPhotoFileServices(container: $container, rootFolder: $this->createMock(IRootFolder::class))))->find(objectUuid: 'obj-1', ref: new AlbumPhotoRef(albumId: 7, fileId: 42)));
	}//end testWithoutPhotosNothingIsFound()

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
		$links = $this->createMock(PhotoLinkMapperInterface::class);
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
					},
					$this->ids
				);
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(AlbumPhotoFile::ALBUM_MAPPER)->willReturn($mapper);

		$folder = $this->createMock(Folder::class);
		$folder->method('getFirstNodeById')->with(42)->willReturn($node);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with($owner)->willReturn($folder);

		return new AlbumPhotoFile(links: $links, services: new AlbumPhotoFileServices(container: $container, rootFolder: $root));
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
