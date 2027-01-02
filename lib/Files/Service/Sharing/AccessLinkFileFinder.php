<?php

/**
 * Finds the file an access link names, only among the files its object carries.
 *
 * Split out of AccessLinkReader. A file id is served only when the object
 * records it or holds it in its own folder, and never when the file is
 * restricted to named people.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\Sharing;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\File\FileRestrictionStore;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Looks up a linked file on its object, for the descriptor and for the download.
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
 */
class AccessLinkFileFinder {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface           $logger       PSR logger.
	 * @param FileServiceInterface|null $files        Lists the files in an object's folder, where an attached file lives;
	 *                                                without it a file link serves only files recorded on the object.
	 * @param FileRestrictionStore|null $restrictions Refuses a restricted file to a link. Null only in legacy fixtures.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?FileServiceInterface $files = null,
		private readonly ?FileRestrictionStore $restrictions = null,
	) {
	}//end __construct()

	/**
	 * The file a link may download from the object, or null.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $fileId The file the link names.
	 *
	 * @return File|null The file, or null when it is empty, restricted or not in the object's folder.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
	 */
	public function linkedFile(ObjectEntity $object, string $fileId): ?File {
		$wanted = $this->linkableFileId(fileId: $fileId);
		if ($wanted === null) {
			return null;
		}

		return $this->folderFile(object: $object, fileId: $wanted);
	}//end linkedFile()

	/**
	 * The descriptor of one file the object carries, or null.
	 *
	 * Asked of the object rather than of the filesystem, so a file id that
	 * belongs to some other object cannot be served through this link.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string $fileId The file the link names.
	 *
	 * @return array<string, mixed>|null The file, or null when the object does not carry it.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
	 */
	public function fileDescriptor(ObjectEntity $object, string $fileId): ?array {
		$wanted = $this->linkableFileId(fileId: $fileId);
		if ($wanted === null) {
			return null;
		}

		$recorded = $this->recordedFile(object: $object, wanted: $wanted);
		if ($recorded !== null) {
			return $recorded;
		}

		// An attached file lives in the object's folder and is not recorded on
		// the object itself, so the folder is where most file links find theirs.
		return $this->folderDescriptor(object: $object, fileId: $wanted);
	}//end fileDescriptor()

	/**
	 * The descriptor of the file with this id in the object's own folder, or null.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $fileId The file id.
	 *
	 * @return array<string, mixed>|null The file, or null when the folder does not hold it.
	 */
	private function folderDescriptor(ObjectEntity $object, string $fileId): ?array {
		$node = $this->folderFile(object: $object, fileId: $fileId);
		if ($node === null || $this->files === null) {
			return null;
		}

		return $this->files->formatFile(file: $node);
	}//end folderDescriptor()

	/**
	 * The trimmed file id a link may serve, or null when it is empty or restricted.
	 *
	 * A link admits whoever holds it, and a restricted file admits only the people it names.
	 *
	 * @param string $fileId The file the link names.
	 *
	 * @return string|null The file id, or null.
	 */
	private function linkableFileId(string $fileId): ?string {
		$wanted = trim($fileId);
		if ($wanted === '' || $this->isRestricted(fileId: $wanted) === true) {
			return null;
		}

		return $wanted;
	}//end linkableFileId()

	/**
	 * The file the object itself records under the wanted id, or null.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $wanted The file the link names.
	 *
	 * @return array<string, mixed>|null The recorded file, or null.
	 */
	private function recordedFile(ObjectEntity $object, string $wanted): ?array {
		foreach ($this->filesOf(object: $object) as $file) {
			if (self::fileIs(file: $file, wanted: $wanted) === true) {
				return $file;
			}
		}

		return null;
	}//end recordedFile()

	/**
	 * Whether a recorded file is the wanted one, by its id, fileId or uuid.
	 *
	 * @param mixed  $file   The recorded file.
	 * @param string $wanted The file the link names.
	 *
	 * @return bool
	 */
	private static function fileIs(mixed $file, string $wanted): bool {
		if (is_array($file) === false) {
			return false;
		}

		foreach (['id', 'fileId', 'uuid'] as $key) {
			if (isset($file[$key]) === true && (string)$file[$key] === $wanted) {
				return true;
			}
		}

		return false;
	}//end fileIs()

	/**
	 * Whether a file is restricted to named people, which a link never is.
	 *
	 * @param string $fileId The file id.
	 *
	 * @return bool True when the file carries a restriction.
	 */
	private function isRestricted(string $fileId): bool {
		return ctype_digit($fileId) === true && $this->restrictions?->find(fileId: (int)$fileId) !== null;
	}//end isRestricted()

	/**
	 * The file with this id in the object's own folder, or null.
	 *
	 * Listing the object's folder is the membership check: a file id of some
	 * other object, or of no object, is not in it and is never served.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $fileId The file id.
	 *
	 * @return File|null The file, or null.
	 */
	private function folderFile(ObjectEntity $object, string $fileId): ?File {
		foreach ($this->folderNodes(object: $object) as $node) {
			if ($node instanceof File === true && (string)$node->getId() === $fileId) {
				return $node;
			}
		}

		return null;
	}//end folderFile()

	/**
	 * The nodes in the object's own folder; none when there is no file service or it fails.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return iterable<mixed> The nodes.
	 */
	private function folderNodes(ObjectEntity $object): iterable {
		if ($this->files === null) {
			return [];
		}

		try {
			return $this->files->getFiles(object: $object);
		} catch (Throwable $e) {
			$this->logger->info('[AccessLinkReader] The files of a linked object could not be listed: ' . $e->getMessage());
			return [];
		}
	}//end folderNodes()

	/**
	 * The files an object carries, as the object reports them.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<int|string, mixed> The files.
	 */
	private function filesOf(ObjectEntity $object): array {
		$files = $object->getFiles();
		if (is_array($files) === false) {
			return [];
		}

		return $files;
	}//end filesOf()

}//end class
