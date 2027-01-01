<?php

/**
 * A photo file reached through an album that is linked to an object.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Photos
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-photos/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Photos;

use OCA\OpenRegister\Db\PhotoLinkMapperInterface;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IURLGenerator;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Finds a photo only when its album is linked to the object and the file is in that album (design D-3).
 *
 * The file is read from the album owner's folder: the owner is the user who linked the album, because
 * only an album's owner may link it (#15200).
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
 */
class AlbumPhotoFile {

	/**
	 * NC Photos' album mapper, resolved late so OpenRegister runs without Photos.
	 *
	 * @var string
	 */
	public const ALBUM_MAPPER = 'OCA\\Photos\\Album\\AlbumMapper';

	/**
	 * Constructor.
	 *
	 * @param PhotoLinkMapperInterface $links     The object-album links.
	 * @param ContainerInterface       $container Resolves NC Photos' album mapper and the file tree.
	 */
	public function __construct(
		private readonly PhotoLinkMapperInterface $links,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The photo, or null when the album is not linked to the object, the file is not in it, or it cannot be read.
	 *
	 * @param string   $objectUuid The object the album is linked to.
	 * @param PhotoRef $ref        The album and the photo's file id.
	 *
	 * @return File|null
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 */
	public function find(string $objectUuid, PhotoRef $ref): ?File {
		$owner = (string) ($this->links->findByObjectAndAlbum(objectUuid: $objectUuid, albumId: $ref->albumId)?->getLinkedBy() ?? '');
		if ($owner === '' || $this->inAlbum(ref: $ref, owner: $owner) === false) {
			return null;
		}

		return $this->fileIn(owner: $owner, fileId: $ref->fileId);
	}//end find()

	/**
	 * The photos in an album linked to the object, in the album's order; null when the album is not linked to it.
	 *
	 * Each photo is `{ fileId, name, mimetype, previewUrl }`. An album Photos cannot read lists no photos.
	 *
	 * @param string $objectUuid The object the album is linked to.
	 * @param int    $albumId    The album id.
	 *
	 * @return list<array{fileId:int,name:string,mimetype:string,previewUrl:string}>|null
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 */
	public function listIn(string $objectUuid, int $albumId): ?array {
		$owner = (string) ($this->links->findByObjectAndAlbum(objectUuid: $objectUuid, albumId: $albumId)?->getLinkedBy() ?? '');
		if ($owner === '') {
			return null;
		}

		$photos = [];
		foreach ($this->albumFiles(albumId: $albumId, owner: $owner) as $file) {
			if (is_object($file) === true && method_exists($file, 'getFileId') === true) {
				$photos[] = $this->photoRow(file: $file);
			}
		}

		return $photos;
	}//end listIn()

	/**
	 * One listed photo: its file id, name, type and preview URL.
	 *
	 * @param object $file Photos' album file, which has a file id.
	 *
	 * @return array{fileId:int,name:string,mimetype:string,previewUrl:string}
	 */
	private function photoRow(object $file): array {
		$fileId = (int) $file->getFileId();

		return [
			'fileId'     => $fileId,
			'name'       => self::text(file: $file, getter: 'getName'),
			'mimetype'   => self::text(file: $file, getter: 'getMimeType'),
			'previewUrl' => $this->previewUrl(fileId: $fileId),
		];
	}//end photoRow()

	/**
	 * The album's files as Photos lists them; none when Photos cannot read the album.
	 *
	 * @param int    $albumId The album id.
	 * @param string $owner   The album's owner.
	 *
	 * @return iterable<mixed>
	 */
	private function albumFiles(int $albumId, string $owner): iterable {
		try {
			return $this->container->get(self::ALBUM_MAPPER)->getForAlbumIdAndUserWithFiles($albumId, $owner, []);
		} catch (Throwable) {
			return [];
		}
	}//end albumFiles()

	/**
	 * A text field of a Photos album file, or an empty string when it has none.
	 *
	 * @param object $file   Photos' album file.
	 * @param string $getter The getter to read.
	 *
	 * @return string
	 */
	private static function text(object $file, string $getter): string {
		if (method_exists($file, $getter) === false) {
			return '';
		}

		return (string) $file->{$getter}();
	}//end text()

	/**
	 * The core preview URL of a file, or an empty string when it cannot be built.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return string
	 */
	private function previewUrl(int $fileId): string {
		try {
			return $this->container->get(IURLGenerator::class)->linkToRoute(
				'core.Preview.getPreviewByFileId',
				['fileId' => $fileId, 'x' => 256, 'y' => 256, 'a' => 1]
			);
		} catch (Throwable) {
			return '';
		}
	}//end previewUrl()

	/**
	 * Whether the album holds the file; false when Photos cannot say.
	 *
	 * @param PhotoRef $ref   The album and the file id.
	 * @param string   $owner The album's owner.
	 *
	 * @return bool
	 */
	private function inAlbum(PhotoRef $ref, string $owner): bool {
		return self::holds(files: $this->albumFiles(albumId: $ref->albumId, owner: $owner), fileId: $ref->fileId);
	}//end inAlbum()

	/**
	 * Whether one of Photos' album files has this file id.
	 *
	 * @param iterable<mixed> $files  Photos' album files.
	 * @param int             $fileId The file id.
	 *
	 * @return bool
	 */
	private static function holds(iterable $files, int $fileId): bool {
		foreach ($files as $file) {
			if (is_object($file) === true && method_exists($file, 'getFileId') === true && (int) $file->getFileId() === $fileId) {
				return true;
			}
		}

		return false;
	}//end holds()

	/**
	 * The file under an id in the owner's folder, or null when it is not a readable file.
	 *
	 * @param string $owner  The album's owner.
	 * @param int    $fileId The file id.
	 *
	 * @return File|null
	 */
	private function fileIn(string $owner, int $fileId): ?File {
		try {
			$node = $this->container->get(IRootFolder::class)->getUserFolder($owner)->getFirstNodeById($fileId);
		} catch (Throwable) {
			return null;
		}

		if ($node instanceof File) {
			return $node;
		}

		return null;
	}//end fileIn()
}//end class
