<?php

/**
 * Reads of Nextcloud's filecache that do not touch OpenRegister's own file rows.
 *
 * Two groups. Object folders: an object's files live under a folder node
 * whose `filecache.name` is the object's uuid, so this resolves that folder
 * for one object, the child file ids for many objects at once, and the
 * owning object of one file. Inventory: file counts, total size and the
 * files text extraction has not seen yet. Split out of {@see FileMapper},
 * which delegates here and keeps the OpenRegister file rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Files\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Object folders and instance-wide inventory in the filecache.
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
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * The folder named after an object's uuid.
	 *
	 * Several folders may share the uuid name: the oldest one (lowest fileid) wins.
	 * TODO: Add nightly cron job to cleanup orphaned folders and logs.
	 *
	 * @param string|null $uuid The object's uuid, or null when it has none.
	 *
	 * @return int|null The folder's fileid, or null when there is no uuid or no such folder.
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
	 */
	private function oldestFolderNamed(string $uuid): ?int {
		$qb = $this->db->getQueryBuilder();
		$qb->select('fileid')
			->from('filecache')
			->where($qb->expr()->eq('name', $qb->createNamedParameter($uuid)));

		$fileIds = array_map(fn (array $row): int => (int)$row['fileid'], $this->fetchRows(qb: $qb));
		if ($fileIds === []) {
			return null;
		}

		return min($fileIds);
	}//end oldestFolderNamed()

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
	 */
	public function fileIdsForObjects(array $uuids): array {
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
	}//end fileIdsForObjects()

	/**
	 * An empty file-ID list for every usable uuid; non-strings and empty strings are dropped.
	 *
	 * @param array<mixed> $uuids The requested uuids.
	 *
	 * @return array<string, int[]> Map of UUID -> empty list.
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
	 */
	private function oldestFolderPerName(array $names): array {
		$uuidToNodeId = [];
		foreach ($this->fetchRows(qb: $this->foldersNamedOldestFirst(names: $names)) as $row) {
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
	 */
	private function childFileIdsPerParent(array $nodeIds): array {
		$nodeIdToFileIds = [];
		foreach ($this->fetchRows(qb: $this->childrenOfFolders(nodeIds: $nodeIds)) as $childRow) {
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
	 * Resolve the owning object's UUID for a Nextcloud `filecache.fileid`.
	 *
	 * Inverse of the {@see getFilesForObject()} fallback path: an object's attached
	 * files live under a folder node whose `filecache.name` equals the object's UUID.
	 * This looks up the file's parent folder and returns that folder's name.
	 *
	 * Best-effort only: an object with an explicit `folder` property pointing at a
	 * node whose name is NOT the object UUID (e.g. a manually re-parented folder)
	 * will not resolve here. Callers MUST treat a `null` return as "no owning object
	 * found" and skip silently rather than error — this mirrors the same convention
	 * `getFilesForObject()` already relies on for its own fallback path.
	 *
	 * SECURITY BOUNDARY: this join is intentionally NOT scoped by storage / tenant /
	 * owner — `filecache.fileid` is globally unique across all storages and any
	 * returned UUID is treated as an *unauthenticated candidate*. The RBAC /
	 * multitenancy safety net lives ONE layer up in
	 * {@see ContentSearchHandler::resolveOwningObject()}, which passes the UUID to
	 * `MagicMapper::find($uuid, _rbac: $callerRbac, _multitenancy: $callerMultitenancy)`.
	 * Those flags are propagated from the outer caller (see
	 * `QueryHandler::searchObjectsPaginatedDatabase`) and default to `true` on the
	 * ContentSearchHandler entry point. **When the outer caller opts out of either
	 * flag** (system contexts, batch jobs, some test paths using
	 * `searchObjectsPaginatedDatabase(_rbac: false, _multitenancy: false)`) **this
	 * method's join becomes an unbounded read across tenants and the caller must
	 * supply its own scope guard** — the built-in safety net collapses. Do NOT
	 * reuse this method in contexts that bypass the follow-up `MagicMapper::find()`
	 * call OR that call it with the RBAC/multitenancy flags disabled, or a
	 * low-privileged user could probe cross-tenant chunk-content by guessing
	 * monotonic fileids. Defence-in-depth (join in `oc_storages` and filter to
	 * accessible storages up-front) is a follow-up if we ever call this from a
	 * hotter path or expose it to callers that opt out of RBAC.
	 *
	 * @param int $fileId The Nextcloud filecache fileid to resolve.
	 *
	 * @return string|null The owning object's UUID, or null when it cannot be resolved.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function owningObjectUuid(int $fileId): ?string {
		$qb = $this->db->getQueryBuilder();
		// SECURITY: unscoped filecache join — see docblock. Safety comes from
		// the MagicMapper::find() call in the sole caller (ContentSearchHandler).
		$qb->select('parentNode.name')
			->from('filecache', 'file')
			->innerJoin('file', 'filecache', 'parentNode', $qb->expr()->eq('file.parent', 'parentNode.fileid'))
			->where($qb->expr()->eq('file.fileid', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));

		$result = $qb->executeQuery();
		$name = $result->fetchOne();
		$result->closeCursor();

		if ($name === false || $name === null || $name === '') {
			return null;
		}

		return (string)$name;
	}//end owningObjectUuid()


	/**
	 * Count all files in the Nextcloud installation
	 *
	 * @return int Total number of files in oc_filecache
	 *
	 * @phpstan-return int
	 */
	public function countAllFiles(): int {
		$qb = $this->db->getQueryBuilder();
		$dirType = $qb->createNamedParameter('httpd/unix-directory', IQueryBuilder::PARAM_STR);
		$qb->select($qb->func()->count('fc.fileid', 'count'))
			->from('filecache', 'fc')
			->leftJoin('fc', 'mimetypes', 'mt', $qb->expr()->eq('fc.mimetype', 'mt.id'))
			->where($qb->expr()->neq('mt.mimetype', $dirType));
		// Exclude directories.
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		return (int)($row['count'] ?? 0);
	}//end countAllFiles()

	/**
	 * Get total storage size of all files in the Nextcloud installation
	 *
	 * @return int Total size in bytes of all files in oc_filecache
	 *
	 * @phpstan-return int
	 */
	public function getTotalFilesSize(): int {
		$qb = $this->db->getQueryBuilder();
		$dirType = $qb->createNamedParameter('httpd/unix-directory', IQueryBuilder::PARAM_STR);
		$qb->selectAlias($qb->createFunction('SUM(fc.size)'), 'total_size')
			->from('filecache', 'fc')
			->leftJoin('fc', 'mimetypes', 'mt', $qb->expr()->eq('fc.mimetype', 'mt.id'))
			->where($qb->expr()->neq('mt.mimetype', $dirType));
		// Exclude directories.
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		return (int)($row['total_size'] ?? 0);
	}//end getTotalFilesSize()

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
	public function findUntrackedFiles(int $limit = 100, int $offset = 0): array {
		$qb = $this->db->getQueryBuilder();

		$params = $this->untrackedFileParameters(qb: $qb);
		$qb->select('fc.fileid', 'fc.path', 'fc.name', 'mt.mimetype', 'fc.size', 'fc.mtime', 'fc.checksum');
		$this->joinFilesWithoutChunks(qb: $qb);
		$this->whereUntrackedUserFile(qb: $qb, params: $params);
		$qb->setMaxResults($limit)
			->setFirstResult($offset)
			->orderBy('fc.fileid', 'ASC');

		return $this->fetchRows(qb: $qb);
	}//end findUntrackedFiles()

	/**
	 * Count untracked files
	 *
	 * Count files that exist in Nextcloud but haven't been tracked in file_texts table
	 *
	 * @return int Number of untracked files
	 */
	public function countUntrackedFiles(): int {
		$qb = $this->db->getQueryBuilder();

		$params = $this->untrackedFileParameters(qb: $qb);
		$qb->select($qb->createFunction('COUNT(DISTINCT fc.fileid) as count'));
		$this->joinFilesWithoutChunks(qb: $qb);
		$this->whereUntrackedUserFile(qb: $qb, params: $params);

		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();

		return $count;
	}//end countUntrackedFiles()

	/**
	 * The bound values of the untracked-file filter, created in a fixed order.
	 *
	 * @param IQueryBuilder $qb The builder the parameters belong to.
	 *
	 * @return array<string, mixed> The parameters by name.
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
	 */
	private function fetchRows(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows = [];
		$row = $result->fetch();
		while ($row !== false) {
			$rows[] = $row;
			$row = $result->fetch();
		}

		$result->closeCursor();
		return $rows;
	}//end fetchRows()
}//end class
