<?php

/**
 * Listing files as arrays, by node, by id or by object.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;

/**
 * The file rows a listing or an object's file tab shows.
 *
 * Every method is described on the implementation of FileMapperInterface.
 *
 * @phpstan-import-type FilecacheRow from FileMapper
 */
interface FileListingInterface extends ObjectFileRecordsInterface {

	/**
	 * Get all files for a given node (parent) and/or file IDs with share information and owner data.
	 *
	 * @param int|null $node The parent node ID (optional)
	 * @param array|null $ids The file IDs to filter (optional)
	 *
	 * @return array<int, array> List of files as associative arrays with share information and owner data
	 *
	 * @phpstan-param  int|null $node
	 * @phpstan-param  array<int>|null $ids
	 * @phpstan-return list<FilecacheRow>
	 */
	public function getFiles(?int $node = null, ?array $ids = null): array;

	/**
	 * Get a single file by its fileid with share information and owner data.
	 *
	 * @param int $fileId The file ID
	 *
	 * @return array|null The file as an associative array with share information and owner data, or null if not found
	 *
	 * @phpstan-param  int $fileId
	 * @phpstan-return FilecacheRow|null
	 */
	#[\Override]
	public function getFile(int $fileId): ?array;

	/**
	 * Batch-load multiple files by their fileids in a single query (PERF-1).
	 *
	 * Avoids the N+1 pattern of calling getFile() once per file during list rendering.
	 * Returns a map keyed by the (string) fileid so callers can do O(1) lookups, with
	 * the same per-file shape (share urls, owner, published, etc.) as getFile().
	 *
	 * @param array $fileIds List of file ids (int|string) to load
	 *
	 * @return array<int|string, array> Map of fileid => file record. The key type
	 *         is int|string, not string: a stringified fileid is a canonical
	 *         numeric string, which PHP coerces to an int array key.
	 *
	 * @phpstan-param  array<int, int|string> $fileIds
	 * @phpstan-return array<int|string, FilecacheRow>
	 */
	#[\Override]
	public function getFilesByIds(array $fileIds): array;

	/**
	 * Get all files for a given ObjectEntity by using its folder property as the node id.
	 * If the folder property is empty, search oc_filecache for a row where name matches the object's uuid.
	 * If one result, use its fileid as node id; if more than one, throw an error; if zero, return empty array.
	 *
	 * @param ObjectEntity $object The object entity whose folder property is used as node id
	 *
	 * @return array<int, array> List of files as associative arrays with share information
	 *
	 * @throws \RuntimeException If more than one node is found for the object's uuid
	 *
	 * @phpstan-param  ObjectEntity $object
	 * @phpstan-return list<FilecacheRow>
	 */
	#[\Override]
	public function getFilesForObject(ObjectEntity $object): array;

	/**
	 * Batched lookup: file IDs for a list of object UUIDs.
	 *
	 * Resolves UUID -> folder node via oc_filecache.name (matching the fallback path of
	 * getFilesForObject), then fetches all child file IDs in a second query. Total of
	 * two queries regardless of input size, vs. N+1 if callers loop over getFilesForObject.
	 *
	 * Note: this method does NOT consider an object's explicit `folder` property — only
	 * pass UUIDs. Full file metadata (renderFiles via _extend[]=@self.files) still uses
	 * getFilesForObject which respects the explicit folder property.
	 *
	 * @param string[] $uuids Object UUIDs to look up.
	 *
	 * @return array<string, int[]> Map of UUID -> list of file IDs (empty array if none).
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Two-step batched lookup with input
	 *                                               validation; complexity is intrinsic.
	 */
	#[\Override]
	public function getFileIdsForObjects(array $uuids): array;
}//end interface
