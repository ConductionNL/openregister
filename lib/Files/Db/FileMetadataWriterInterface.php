<?php

/**
 * Writing the metadata OpenRegister keeps beside a file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Db;

/**
 * Description, category, labels, publication window and download count of one file.
 *
 * Every method is described on the implementation of FileMapperInterface.
 */
interface FileMetadataWriterInterface {

	/**
	 * Set the OR-side description metadata for a Nextcloud file.
	 *
	 * @param int $fileId The Nextcloud filecache fileid.
	 * @param string|null $description The description, or null to clear.
	 *
	 * @return File The updated entity.
	 */
	public function setDescriptionForFile(int $fileId, ?string $description): File;

	/**
	 * Set the OR-side category for a Nextcloud file.
	 *
	 * @param int $fileId The Nextcloud filecache fileid.
	 * @param string|null $category The category, or null to clear.
	 *
	 * @return File The updated entity.
	 */
	public function setCategoryForFile(int $fileId, ?string $category): File;

	/**
	 * Set the OR-side labels for a Nextcloud file.
	 *
	 * @param int $fileId The Nextcloud filecache fileid.
	 * @param array|null $labels Labels (JSON-serialisable), or null to clear.
	 *
	 * @return File The updated entity.
	 */
	public function setLabelsForFile(int $fileId, ?array $labels): File;

	/**
	 * Set the publication window for a Nextcloud file.
	 *
	 * Both bounds are set together because they are one fact. Setting them
	 * separately invites the state where a depublication date precedes the
	 * publication date it belongs to, which reads as "published" to a careless
	 * comparison and as nothing at all to a careful one.
	 *
	 * @param int               $fileId The Nextcloud filecache fileid.
	 * @param PublicationWindow $window When the file becomes public and when it stops.
	 *
	 * @return File The updated entity.
	 *
	 * @spec openspec/changes/archive/2026-12-05-file-publication-window/specs/file-publication-window/spec.md#requirement-a-file-carries-its-own-publication-window-req-fpw-101
	 */
	public function setPublicationWindowForFile(int $fileId, PublicationWindow $window): File;

	/**
	 * Increment the cached download count for a Nextcloud file.
	 * Idempotent: creates the row on first download.
	 *
	 * @param int $fileId The Nextcloud filecache fileid.
	 *
	 * @return File The updated entity with the incremented counter.
	 */
	public function incrementDownloadCount(int $fileId): File;
}//end interface
