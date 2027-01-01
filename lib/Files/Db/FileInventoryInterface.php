<?php

/**
 * Counts and totals over every file, and the files no record tracks yet.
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

use OCA\OpenRegister\Kernel\Contracts\Core\FileSizeTotalsInterface;

/**
 * Instance-wide file counts, sizes and untracked files.
 *
 * Every method is described on the implementation of FileMapperInterface.
 */
interface FileInventoryInterface extends FileSizeTotalsInterface {

	/**
	 * Count all files in the Nextcloud installation
	 *
	 * @return int Total number of files in oc_filecache
	 *
	 * @phpstan-return int
	 */
	public function countAllFiles(): int;

	/**
	 * Get total storage size of all files in the Nextcloud installation
	 *
	 * @return int Total size in bytes of all files in oc_filecache
	 *
	 * @phpstan-return int
	 */
	public function getTotalFilesSize(): int;

	/**
	 * Find files in Nextcloud that are not tracked in the extraction system yet
	 *
	 * This queries oc_filecache for files that don't have a corresponding record
	 * in oc_openregister_file_texts. These are "untracked" files that need to be
	 * added to the extraction system.
	 *
	 * Only includes user files from home:: storages, excluding:
	 * - Directories
	 * - System files (appdata, previews, etc)
	 * - Trashed files
	 * - External/temporary storages
	 *
	 * @param int $limit  Maximum number of untracked files to return
	 * @param int $offset Number of rows to skip. Files that fail extraction keep
	 *                    matching this query — nothing records the failure — and
	 *                    the fileid ordering keeps them at the head of every
	 *                    window. The offset lets a caller step over them instead
	 *                    of re-reading the same unreadable files forever
	 *                    (WOO-576).
	 *
	 * @return array List of untracked files with basic metadata
	 *
	 * @phpstan-param  int $limit
	 * @phpstan-param  int $offset
	 * @phpstan-return list<array{
	 *     fileid: int, path: string, name: string, mimetype: string,
	 *     size: int, mtime: int, checksum: string|null
	 * }>
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function findUntrackedFiles(int $limit = 100, int $offset = 0): array;

	/**
	 * Count untracked files
	 *
	 * Count files that exist in Nextcloud but haven't been tracked in file_texts table
	 *
	 * @return int Number of untracked files
	 */
	public function countUntrackedFiles(): int;
}//end interface
