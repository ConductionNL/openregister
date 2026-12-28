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
	 * @param PhotoLinkMapperInterface $links      The object-album links.
	 * @param ContainerInterface       $container  Resolves NC Photos' album mapper.
	 * @param IRootFolder              $rootFolder The file tree.
	 */
	public function __construct(
		private readonly PhotoLinkMapperInterface $links,
		private readonly ContainerInterface $container,
		private readonly IRootFolder $rootFolder,
	) {
	}//end __construct()

	/**
	 * The photo, or null when the album is not linked to the object, the file is not in it, or it cannot be read.
	 *
	 * @param string $objectUuid The object the album is linked to.
	 * @param int    $albumId    The album.
	 * @param int    $fileId     The photo's file id.
	 *
	 * @return File|null
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 */
	public function find(string $objectUuid, int $albumId, int $fileId): ?File {
		$owner = (string) ($this->links->findByObjectAndAlbum(objectUuid: $objectUuid, albumId: $albumId)?->getLinkedBy() ?? '');
		if ($owner === '' || $this->inAlbum(albumId: $albumId, owner: $owner, fileId: $fileId) === false) {
			return null;
		}

		try {
			$node = $this->rootFolder->getUserFolder($owner)->getFirstNodeById($fileId);
		} catch (Throwable) {
			return null;
		}

		if ($node instanceof File) {
			return $node;
		}

		return null;
	}//end find()

	/**
	 * Whether the album holds the file; false when Photos cannot say.
	 *
	 * @param int    $albumId The album.
	 * @param string $owner   The album's owner.
	 * @param int    $fileId  The file id.
	 *
	 * @return bool
	 */
	private function inAlbum(int $albumId, string $owner, int $fileId): bool {
		try {
			$files = $this->container->get(self::ALBUM_MAPPER)->getForAlbumIdAndUserWithFiles($albumId, $owner, []);
		} catch (Throwable) {
			return false;
		}

		foreach ($files as $file) {
			if (is_object($file) === true && method_exists($file, 'getFileId') === true && (int) $file->getFileId() === $fileId) {
				return true;
			}
		}

		return false;
	}//end inAlbum()
}//end class
