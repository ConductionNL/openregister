<?php

/**
 * FileObjectOwner
 *
 * Names the object that carries a file, so a listed file can be shared by link.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Files\Controller\Support
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Service\File\ManagedFileOwnerLookup;
use OCP\Files\IRootFolder;

/**
 * Finds the uuid of the object a file belongs to; null when the object
 * finder is not wired, the file is gone or no object carries it.
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
 */
final class FileObjectOwner {
	/**
	 * Names the object that carries a file, or null when the finder is not wired.
	 *
	 * @var ManagedFileOwnerLookup|null
	 */
	private readonly ?ManagedFileOwnerLookup $ownerLookup;

	/**
	 * Constructor.
	 *
	 * @param IRootFolder                     $rootFolder Reaches a file by id.
	 * @param MagicObjectFinderInterface|null $finder     Finds objects, or null when not wired.
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		?MagicObjectFinderInterface $finder,
	) {
		$lookup = null;
		if ($finder !== null) {
			$lookup = new ManagedFileOwnerLookup(objects: $finder);
		}

		$this->ownerLookup = $lookup;
	}//end __construct()

	/**
	 * The uuid of the object that carries a file, or null when no object does.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
	 */
	public function uuidOf(int $fileId): ?string {
		if ($this->ownerLookup === null) {
			return null;
		}

		$uuid = $this->ownerUuidOf(lookup: $this->ownerLookup, fileId: $fileId);
		if ($uuid === null || $uuid === '') {
			return null;
		}

		return $uuid;
	}//end uuidOf()

	/**
	 * The uuid the owner lookup finds for a file, or null when the file or its owner is missing or the lookup fails.
	 *
	 * @param ManagedFileOwnerLookup $lookup The owner lookup.
	 * @param int                    $fileId The Nextcloud file id.
	 *
	 * @return string|null
	 */
	private function ownerUuidOf(ManagedFileOwnerLookup $lookup, int $fileId): ?string {
		try {
			$node = $this->rootFolder->getFirstNodeById($fileId);
			if ($node === null) {
				return null;
			}

			return $lookup->find(file: $node)?->getUuid();
		} catch (\Throwable) {
			return null;
		}
	}//end ownerUuidOf()
}//end class
