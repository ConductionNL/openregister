<?php

/**
 * FilecacheReads
 *
 * Reads the Nextcloud filecache for the file mapper: an object's folder by its
 * uuid, the child file ids of many folders, and the untracked user files.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Files\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Filecache reads behind FileMapper: folders, child file ids and untracked files.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-object-and-register-folder-provisioning
 */
final class FilecacheReads {

	/**
	 * The text patterns of the untracked-file filter, in the order they are bound.
	 */
	private const UNTRACKED_FILE_PATTERNS = [
		'dirType'     => 'httpd/unix-directory',
		'homePattern' => 'home::%',
		'trashPat'    => '%files_trashbin%',
		'appdataPat'  => 'appdata_%',
		'versionPat'  => '%files_versions%',
		'cachePat'    => '%cache%',
		'thumbPat'    => '%thumbnails%',
		'filesPat'    => 'files/%',
	];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 *
	 * @return void
	 */
	public function __construct(private readonly IDBConnection $db) {
	}//end __construct()

	/**
	 * The child file ids of each object's folder, by object uuid; a uuid without a folder maps to [].
	 *
	 * @param array<int,mixed> $uuids The object uuids; non-string and empty entries are skipped.
	 *
	 * @return array<string,array<int,int>>
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-object-and-register-folder-provisioning
	 */
	public function fileIdsPerUuid(array $uuids): array {
		$result = $this->emptyFileIdsPerUuid(uuids: $uuids);
		if (empty($result) === true) {
			return [];
		}

		// Step 1: resolve UUIDs to folder node IDs via filecache.name.
		$uuidToNodeId = $this->oldestFolderPerName(names: array_keys($result));
		if (empty($uuidToNodeId) === true) {
			return $result;
		}

		// Step 2: fetch child file IDs for each folder node in one query.
		$nodeIdToFileIds = $this->childFileIdsPerParent(nodeIds: array_values($uuidToNodeId));

		// Step 3: project node IDs back to UUIDs.
		foreach ($uuidToNodeId as $uuid => $nodeId) {
			$result[$uuid] = $nodeIdToFileIds[$nodeId] ?? [];
		}

		return $result;
	}//end fileIdsPerUuid()

	/**
	 * Limit a filecache query to untracked user files: no chunks yet, in a home storage under files/,
	 * not a directory, not empty, and not in the trash, versions, appdata, cache or thumbnails.
	 *
	 * @param IQueryBuilder $qb     The query to add the select, from, joins and filters to.
	 * @param callable      $select Adds the select to the query, after the filter parameters are bound.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
	 */
	public function untrackedUserFiles(IQueryBuilder $qb, callable $select): void {
		$params = $this->untrackedFileParameters(qb: $qb);
		$select($qb);
		$this->joinFilesWithoutChunks(qb: $qb);
		$this->whereUntrackedUserFile(qb: $qb, params: $params);
	}//end untrackedUserFiles()


	/**
	 * The folder named after an object's uuid.
	 *
	 * Several folders may share the uuid name: the oldest one (lowest fileid) wins.
	 * TODO: Add nightly cron job to cleanup orphaned folders and logs.
	 *
	 * @param string|null $uuid The object's uuid, or null when it has none.
	 *
	 * @return int|null The folder's fileid, or null when there is no uuid or no such folder.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-object-and-register-folder-provisioning
	 */
	public function folderIdForUuid(?string $uuid): ?int {
		if ($uuid === null) {
			return null;
		}

		return $this->oldestFolderNamed(uuid: $uuid);
	}//end folderIdForUuid()

	/**
	 * The fileid of the oldest filecache node named after an object uuid.
	 *
	 * @param string $uuid The object uuid.
	 *
	 * @return int|null The lowest matching fileid, or null when no node has that name.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
	 */
	private function oldestFolderNamed(string $uuid): ?int {
		$qb = $this->db->getQueryBuilder();
		$qb->select('fileid')
			->from('filecache')
			->where($qb->expr()->eq('name', $qb->createNamedParameter($uuid)));

		$fileIds = array_map(fn (array $row): int => (int)$row['fileid'], $this->rows(qb: $qb));
		if ($fileIds === []) {
			return null;
		}

		return min($fileIds);
	}//end oldestFolderNamed()

	/**
	 * An empty file-ID list for every usable uuid; non-strings and empty strings are dropped.
	 *
	 * @param array<mixed> $uuids The requested uuids.
	 *
	 * @return array<string, int[]> Map of UUID -> empty list.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
	 */
	private function emptyFileIdsPerUuid(array $uuids): array {
		$result = [];
		foreach ($uuids as $uuid) {
			if (is_string($uuid) === true && $uuid !== '') {
				$result[$uuid] = [];
			}
		}

		return $result;
	}//end emptyFileIdsPerUuid()

	/**
	 * The folder node ID per name; when several folders share a name the oldest
	 * (lowest fileid) wins, matching the resolution rule in getFilesForObject.
	 *
	 * @param array<string> $names The folder names (object uuids).
	 *
	 * @return array<string, int> Map of name -> folder fileid, for names that have a folder.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
	 */
	private function oldestFolderPerName(array $names): array {
		$uuidToNodeId = [];
		foreach ($this->rows(qb: $this->foldersNamedOldestFirst(names: $names)) as $row) {
			$name = (string)$row['name'];
			if (isset($uuidToNodeId[$name]) === false) {
				$uuidToNodeId[$name] = (int)$row['fileid'];
			}
		}

		return $uuidToNodeId;
	}//end oldestFolderPerName()

	/**
	 * The select of the filecache nodes with one of the given names, oldest first.
	 *
	 * @param array<string> $names The folder names (object uuids).
	 *
	 * @return IQueryBuilder The select.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
	 */
	private function foldersNamedOldestFirst(array $names): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('fileid', 'name')
			->from('filecache')
			->where(
				$qb->expr()->in(
					'name',
					$qb->createNamedParameter($names, IQueryBuilder::PARAM_STR_ARRAY)
				)
			)
			->orderBy('fileid', 'ASC');

		return $qb;
	}//end foldersNamedOldestFirst()

	/**
	 * The child file IDs of the given folder nodes, in one query.
	 *
	 * @param array<int> $nodeIds The folder node IDs.
	 *
	 * @return array<int, int[]> Map of folder node ID -> child file IDs.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
	 */
	private function childFileIdsPerParent(array $nodeIds): array {
		$nodeIdToFileIds = [];
		foreach ($this->rows(qb: $this->childrenOfFolders(nodeIds: $nodeIds)) as $childRow) {
			$nodeIdToFileIds[(int)$childRow['parent']][] = (int)$childRow['fileid'];
		}

		return $nodeIdToFileIds;
	}//end childFileIdsPerParent()

	/**
	 * The select of the filecache children of the given folder nodes.
	 *
	 * @param array<int> $nodeIds The folder node IDs.
	 *
	 * @return IQueryBuilder The select.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
	 */
	private function childrenOfFolders(array $nodeIds): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('fileid', 'parent')
			->from('filecache')
			->where(
				$qb->expr()->in(
					'parent',
					$qb->createNamedParameter($nodeIds, IQueryBuilder::PARAM_INT_ARRAY)
				)
			);

		return $qb;
	}//end childrenOfFolders()

	/**
	 * The bound values of the untracked-file filter, created in a fixed order.
	 *
	 * @param IQueryBuilder $qb The builder the parameters belong to.
	 *
	 * @return array<string, mixed> The parameters by name.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
	 */
	private function untrackedFileParameters(IQueryBuilder $qb): array {
		$params = [];
		foreach (self::UNTRACKED_FILE_PATTERNS as $name => $pattern) {
			$params[$name] = $qb->createNamedParameter($pattern, IQueryBuilder::PARAM_STR);
		}

		$params['zeroSize'] = $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT);
		return $params;
	}//end untrackedFileParameters()

	/**
	 * Read filecache rows with their mimetype and storage, keeping only files without a chunk.
	 *
	 * @param IQueryBuilder $qb The builder to add the source and joins to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
	 */
	private function joinFilesWithoutChunks(IQueryBuilder $qb): void {
		$qb->from('filecache', 'fc')
			->leftJoin('fc', 'mimetypes', 'mt', $qb->expr()->eq('fc.mimetype', 'mt.id'))
			->leftJoin('fc', 'storages', 'st', $qb->expr()->eq('fc.storage', 'st.numeric_id'));
		$fileChunk = $qb->expr()->andX(
			$qb->expr()->eq('fc.fileid', 'ch.source_id'),
			$qb->expr()->eq('ch.source_type', $qb->createNamedParameter('file', IQueryBuilder::PARAM_STR))
		);
		$qb->leftJoin('fc', 'openregister_chunks', 'ch', $fileChunk)
			->where($qb->expr()->isNull('ch.id'));
	}//end joinFilesWithoutChunks()

	/**
	 * Keep non-empty files under a user's `files/` folder, outside trash, appdata,
	 * versions, caches and thumbnails, and never directories.
	 *
	 * @param IQueryBuilder $qb The builder to filter.
	 * @param array<string, mixed> $params The parameters from untrackedFileParameters().
	 *
	 * @return void
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
	 */
	private function whereUntrackedUserFile(IQueryBuilder $qb, array $params): void {
		$qb->andWhere($qb->expr()->neq('mt.mimetype', $params['dirType']))
			->andWhere($qb->expr()->like('st.id', $params['homePattern']));
		foreach (['trashPat', 'appdataPat', 'versionPat', 'cachePat', 'thumbPat'] as $excluded) {
			$qb->andWhere($qb->expr()->notLike('fc.path', $params[$excluded]));
		}

		$qb->andWhere($qb->expr()->like('fc.path', $params['filesPat']))
			->andWhere($qb->expr()->gt('fc.size', $params['zeroSize']));
	}//end whereUntrackedUserFile()

	/**
	 * Run a select and return all of its rows.
	 *
	 * @param IQueryBuilder $qb The select.
	 *
	 * @return array<int, array<string, mixed>> The rows, in order.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
	 */
	public function rows(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows = [];
		$row = $result->fetch();
		while ($row !== false) {
			$rows[] = $row;
			$row = $result->fetch();
		}

		$result->closeCursor();
		return $rows;
	}//end rows()
}//end class
