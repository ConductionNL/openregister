<?php

/**
 * Publishing and depublishing a file through a public share.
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
 * Whether a file is published, and the share that publishes it.
 *
 * Every method is described on the implementation of FileMapperInterface.
 */
interface FilePublicationInterface {

	/**
	 * Publish a file by creating a public share directly in the database.
	 *
	 * @param PublicShareRequest $request The file, who shares it, who owns it, and when the link stops working.
	 *
	 * @return (int|string)[]
	 *
	 * @spec openspec/changes/archive/2026-12-05-file-publication-window/specs/file-publication-window/spec.md#requirement-a-depublication-date-expires-the-public-share-req-fpw-102
	 *
	 * @throws \Exception If the share creation fails
	 *
	 * @phpstan-return array{id: int, token: string, accessUrl: string, downloadUrl: string, published: string}
	 *
	 * @psalm-return array{id: int, token: string, accessUrl: string, downloadUrl: string, published: string}
	 */
	public function publishFile(PublicShareRequest $request): array;

	/**
	 * Depublish a file by removing all public shares directly from the database.
	 *
	 * @param int $fileId The file ID to depublish
	 *
	 * @return array Information about the deletion operation
	 *
	 * @throws \Exception If the share deletion fails
	 *
	 * @phpstan-param  int $fileId
	 * @phpstan-return array{deleted_shares: int, file_id: int}
	 */
	public function depublishFile(int $fileId): array;

	/**
	 * Check whether a file has at least one active public share (share_type=3).
	 *
	 * Used by anonymous-accessible endpoints (e.g. preview, download)
	 * to gate access — only published files are exposed to unauthenticated
	 * callers.
	 *
	 * @param int $fileId The file ID to check.
	 *
	 * @return bool True when a public share exists, false otherwise.
	 *
	 * @phpstan-param  int $fileId
	 * @phpstan-return bool
	 */
	public function isFilePublished(int $fileId): bool;
}//end interface
