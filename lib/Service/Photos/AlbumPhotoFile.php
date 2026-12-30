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
	 * Whether the album holds the file; false when Photos cannot say.
	 *
	 * @param PhotoRef $ref   The album and the file id.
	 * @param string   $owner The album's owner.
	 *
	 * @return bool
	 */
	private function inAlbum(PhotoRef $ref, string $owner): bool {
		try {
			$files = $this->container->get(self::ALBUM_MAPPER)->getForAlbumIdAndUserWithFiles($ref->albumId, $owner, []);
		} catch (Throwable) {
			return false;
		}

		return self::holds(files: $files, fileId: $ref->fileId);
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
