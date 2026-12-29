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
	 * @param PhotoLinkMapperInterface $links    The object-album links.
	 * @param AlbumPhotoFileServices   $services The album mapper's container and the file tree.
	 */
	public function __construct(
		private readonly PhotoLinkMapperInterface $links,
		private readonly AlbumPhotoFileServices $services,
	) {
	}//end __construct()

	/**
	 * The photo, or null when the album is not linked to the object, the file is not in it, or it cannot be read.
	 *
	 * @param string        $objectUuid The object the album is linked to.
	 * @param AlbumPhotoRef $ref        The album and the photo's file id.
	 *
	 * @return File|null
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 */
	public function find(string $objectUuid, AlbumPhotoRef $ref): ?File {
		$owner = $this->linkOwner(objectUuid: $objectUuid, albumId: $ref->albumId);
		if ($owner === '' || $this->inAlbum(ref: $ref, owner: $owner) === false) {
			return null;
		}

		return $this->ownerFile(owner: $owner, fileId: $ref->fileId);
	}//end find()

	/**
	 * The user who linked the album to the object; empty when it is not linked.
	 *
	 * @param string $objectUuid The object.
	 * @param int    $albumId    The album.
	 *
	 * @return string
	 */
	private function linkOwner(string $objectUuid, int $albumId): string {
		$link = $this->links->findByObjectAndAlbum(objectUuid: $objectUuid, albumId: $albumId);
		return (string) ($link?->getLinkedBy() ?? '');
	}//end linkOwner()

	/**
	 * The file under the id in the owner's folder, or null when it is not a readable file.
	 *
	 * @param string $owner  The album's owner.
	 * @param int    $fileId The file id.
	 *
	 * @return File|null
	 */
	private function ownerFile(string $owner, int $fileId): ?File {
		try {
			$node = $this->services->rootFolder->getUserFolder($owner)->getFirstNodeById($fileId);
		} catch (Throwable) {
			return null;
		}

		if ($node instanceof File) {
			return $node;
		}

		return null;
	}//end ownerFile()

	/**
	 * Whether the album holds the file; false when Photos cannot say.
	 *
	 * @param AlbumPhotoRef $ref   The album and the photo's file id.
	 * @param string        $owner The album's owner.
	 *
	 * @return bool
	 */
	private function inAlbum(AlbumPhotoRef $ref, string $owner): bool {
		try {
			$files = $this->services->container->get(self::ALBUM_MAPPER)->getForAlbumIdAndUserWithFiles($ref->albumId, $owner, []);
		} catch (Throwable) {
			return false;
		}

		foreach ($files as $file) {
			if (self::fileIdOf(file: $file) === $ref->fileId) {
				return true;
			}
		}

		return false;
	}//end inAlbum()

	/**
	 * The file id of an album entry, or null when the entry has none.
	 *
	 * @param mixed $file An entry NC Photos returned for the album.
	 *
	 * @return int|null
	 */
	private static function fileIdOf(mixed $file): ?int {
		if (is_object($file) === false || method_exists($file, 'getFileId') === false) {
			return null;
		}

		return (int) $file->getFileId();
	}//end fileIdOf()
}//end class
