<?php

/**
 * FileMapper
 *
 * This file contains the class for handling read-only file operations
 * on the oc_filecache table with share information from oc_share table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

namespace OCA\OpenRegister\Files\Db;

use DateTime;
use Exception;
use OCA\OpenRegister\Files\Service\File\ShareUrlBuilder;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Class FileMapper
 *
 * Handles read-only operations for the oc_filecache table with share information.
 *
 * @category  Database
 * @package   OCA\OpenRegister\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * The alias below describes a filecache ROW, not the {@see File} entity. It was
 * named `File`, which shadowed that entity in every docblock in this file: a
 * mapper method annotated `@return File` read as an array shape, which is why
 * the phpstan baseline carried an entry for each one. Renamed rather than
 * baselined.
 *
 * @phpstan-type FilecacheRow array{
 *   fileid: int,
 *   storage: int,
 *   path: string,
 *   path_hash: string,
 *   parent: int,
 *   name: string,
 *   mimetype: string,
 *   mimepart: string,
 *   size: int,
 *   mtime: int,
 *   storage_mtime: int,
 *   encrypted: int,
 *   unencrypted_size: int,
 *   etag: string,
 *   permissions: int,
 *   checksum: string,
 *   share_token: string|null,
 *   share_stime: int|null,
 *   storage_id: string|null,
 *   owner: string|null,
 *   accessUrl: string|null,
 *   downloadUrl: string|null,
 *   published: string|null
 * }
 *
 * @template-extends QBMapper<File>
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)     Read-only filecache/oc_share query surface;
 *   each method is one focused query, splitting the mapper would scatter it without
 *   reducing complexity.
 */
class FileMapper extends QBMapper implements FileMapperInterface {

	/**
	 * The filecache, mimetype, share and storage columns a file read returns.
	 */
	private const FILECACHE_COLUMNS = [
		'fc.fileid',
		'fc.storage',
		'fc.path',
		'fc.path_hash',
		'fc.parent',
		'fc.name',
		'mt.mimetype',
		'mp.mimetype as mimepart',
		'fc.size',
		'fc.mtime',
		'fc.storage_mtime',
		'fc.encrypted',
		'fc.unencrypted_size',
		'fc.etag',
		'fc.permissions',
		'fc.checksum',
		's.token as share_token',
		's.stime as share_stime',
		'st.id as storage_id',
	];

	/**
	 * Builds share and file links for the host the visitor used
	 *
	 * @var ShareUrlBuilder
	 */
	private readonly ShareUrlBuilder $shareUrls;

	/**
	 * The public link shares of files.
	 *
	 * @var FilePublicShares
	 */
	private readonly FilePublicShares $publicShares;

	/**
	 * Filecache reads outside the file rows: object folders and the inventory.
	 *
	 * @var FilecacheReads
	 */
	private readonly FilecacheReads $filecache;

	/**
	 * Constructor
	 *
	 * @param IDBConnection $db Database connection
	 * @param ShareUrlBuilder $shareUrls Share and file link builder
	 */
	public function __construct(
		IDBConnection $db,
		ShareUrlBuilder $shareUrls,
	) {
		parent::__construct(db: $db, tableName: 'openregister_files', entityClass: File::class);
		$this->shareUrls     = $shareUrls;
		$this->publicShares  = new FilePublicShares(db: $db, shareUrls: $shareUrls);
		$this->filecache     = new FilecacheReads(db: $db);
	}//end __construct()

	/**
	 * Find an OR-side `File` row by its Nextcloud `filecache.fileid`.
	 *
	 * @param int $fileId The Nextcloud filecache fileid to look up.
	 *
	 * @return File|null The OR-side metadata row, or null when no row exists yet.
	 */
	#[\Override]
	public function findByFileId(int $fileId): ?File {
		try {
			return $this->findEntity(query: $this->fileIdQuery(fileId: $fileId));
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return null;
		}
	}//end findByFileId()

	/**
	 * The query for the `File` row of one Nextcloud fileid.
	 *
	 * @param int $fileId The Nextcloud filecache fileid.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function fileIdQuery(int $fileId): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_files')
			->where(
				$qb->expr()->eq(
					'file_id',
					$qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)
				)
			);

		return $qb;
	}//end fileIdQuery()

	/**
	 * Find or lazily create an OR-side `File` row for the given
	 * Nextcloud `filecache.fileid`. Useful when a write path
	 * (set description, increment download_count, acquire lock)
	 * needs an entity to mutate but the row may not exist yet.
	 *
	 * @param int $fileId The Nextcloud filecache fileid.
	 *
	 * @return File The persisted entity (existing or freshly created).
	 */
	#[\Override]
	public function findOrCreateByFileId(int $fileId): File {
		$existing = $this->findByFileId(fileId: $fileId);
		if ($existing !== null) {
			return $existing;
		}

		$file = new File();
		$file->setFileId($fileId);
		$file->setDownloadCount(0);
		$file->setCreated(new DateTime());

		return $this->insert(entity: $file);
	}//end findOrCreateByFileId()

	/**
	 * Set the OR-side description metadata for a Nextcloud file.
	 *
	 * @param int $fileId The Nextcloud filecache fileid.
	 * @param string|null $description The description, or null to clear.
	 *
	 * @return File The updated entity.
	 */
	#[\Override]
	public function setDescriptionForFile(int $fileId, ?string $description): File {
		$file = $this->findOrCreateByFileId(fileId: $fileId);
		$file->setDescription($description);
		$file->setUpdated(new DateTime());
		return $this->update(entity: $file);
	}//end setDescriptionForFile()

	/**
	 * Set the OR-side category for a Nextcloud file.
	 *
	 * @param int $fileId The Nextcloud filecache fileid.
	 * @param string|null $category The category, or null to clear.
	 *
	 * @return File The updated entity.
	 */
	#[\Override]
	public function setCategoryForFile(int $fileId, ?string $category): File {
		$file = $this->findOrCreateByFileId(fileId: $fileId);
		$file->setCategory($category);
		$file->setUpdated(new DateTime());
		return $this->update(entity: $file);
	}//end setCategoryForFile()

	/**
	 * Set the OR-side labels for a Nextcloud file.
	 *
	 * @param int $fileId The Nextcloud filecache fileid.
	 * @param array|null $labels Labels (JSON-serialisable), or null to clear.
	 *
	 * @return File The updated entity.
	 */
	#[\Override]
	public function setLabelsForFile(int $fileId, ?array $labels): File {
		$file = $this->findOrCreateByFileId(fileId: $fileId);
		$file->setLabels($labels);
		$file->setUpdated(new DateTime());
		return $this->update(entity: $file);
	}//end setLabelsForFile()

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
	#[\Override]
	public function setPublicationWindowForFile(int $fileId, PublicationWindow $window): File {
		$file = $this->findOrCreateByFileId(fileId: $fileId);
		$file->setPublished($window->published);
		$file->setDepublished($window->depublished);
		$file->setUpdated(new DateTime());
		return $this->update(entity: $file);
	}//end setPublicationWindowForFile()

	/**
	 * Increment the cached download count for a Nextcloud file.
	 * Idempotent: creates the row on first download.
	 *
	 * @param int $fileId The Nextcloud filecache fileid.
	 *
	 * @return File The updated entity with the incremented counter.
	 */
	#[\Override]
	public function incrementDownloadCount(int $fileId): File {
		$file = $this->findOrCreateByFileId(fileId: $fileId);
		$current = ($file->getDownloadCount() ?? 0);
		$file->setDownloadCount($current + 1);
		$file->setUpdated(new DateTime());
		return $this->update(entity: $file);
	}//end incrementDownloadCount()

	/**
	 * Bulk fetch OR-side `File` rows for a list of Nextcloud fileids.
	 * One round trip vs. N+1.
	 *
	 * @param int[] $fileIds The Nextcloud filecache fileids to look up.
	 *
	 * @return array<int, File> Map of fileId => File for rows that exist.
	 */
	#[\Override]
	public function findByFileIds(array $fileIds): array {
		if (empty($fileIds) === true) {
			return [];
		}

		$map = [];
		foreach ($this->findEntities(query: $this->fileIdsQuery(fileIds: $fileIds)) as $entity) {
			$map[(int)$entity->getFileId()] = $entity;
		}

		return $map;
	}//end findByFileIds()

	/**
	 * The query for the `File` rows of a list of Nextcloud fileids.
	 *
	 * @param int[] $fileIds The Nextcloud filecache fileids.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function fileIdsQuery(array $fileIds): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_files')
			->where(
				$qb->expr()->in(
					'file_id',
					$qb->createNamedParameter($fileIds, IQueryBuilder::PARAM_INT_ARRAY)
				)
			);

		return $qb;
	}//end fileIdsQuery()

	/**
	 * The category of each file that has an OR-side row, keyed by file id.
	 *
	 * Reads the rows findByFileIds() returns, in the same single query.
	 *
	 * @param int[] $fileIds The Nextcloud filecache fileids to look up.
	 *
	 * @return array<int, string|null> Map of fileId => category for rows that exist.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function findCategoriesByFileIds(array $fileIds): array {
		$categories = [];
		foreach ($this->findByFileIds(fileIds: $fileIds) as $fileId => $row) {
			$categories[$fileId] = $row->getCategory();
		}

		return $categories;
	}//end findCategoriesByFileIds()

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
	#[\Override]
	public function getFiles(?int $node = null, ?array $ids = null): array {
		$qb = $this->db->getQueryBuilder();
		$this->selectFilecacheWithShares(qb: $qb);
		$this->whereParentNode(qb: $qb, node: $node);
		$this->whereFileIdIn(qb: $qb, ids: $ids);

		return array_map(fn (array $row): array => $this->withLinksAndOwner(row: $row), $this->fetchRows(qb: $qb));
	}//end getFiles()

	/**
	 * Narrow a filecache select to the children of one node, when a node is given.
	 *
	 * @param IQueryBuilder $qb   The select.
	 * @param int|null      $node The parent node ID, or null for no narrowing.
	 *
	 * @return void
	 */
	private function whereParentNode(IQueryBuilder $qb, ?int $node): void {
		if ($node === null) {
			return;
		}

		$qb->andWhere($qb->expr()->eq('fc.parent', $qb->createNamedParameter($node, IQueryBuilder::PARAM_INT)));
	}//end whereParentNode()

	/**
	 * Narrow a filecache select to the given file IDs, when any are given.
	 *
	 * @param IQueryBuilder   $qb  The select.
	 * @param array<int>|null $ids The file IDs, or null or empty for no narrowing.
	 *
	 * @return void
	 */
	private function whereFileIdIn(IQueryBuilder $qb, ?array $ids): void {
		if ($ids === null || count($ids) === 0) {
			return;
		}

		$qb->andWhere($qb->expr()->in('fc.fileid', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)));
	}//end whereFileIdIn()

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
	public function getFile(int $fileId): ?array {
		// Create a new query builder instance.
		$qb = $this->db->getQueryBuilder();

		$this->selectFilecacheWithShares(qb: $qb);
		$qb->where($qb->expr()->eq('fc.fileid', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));

		// Execute the query and fetch the result using proper Nextcloud method.
		$result = $qb->executeQuery();
		$file = $result->fetch();
		$result->closeCursor();

		// Return null if file not found.
		if ($file === false) {
			return null;
		}

		return $this->withLinksAndOwner(row: $file);
	}//end getFile()

	/**
	 * Select filecache rows with their mimetype, public link share and storage.
	 *
	 * @param IQueryBuilder $qb The builder to select on.
	 *
	 * @return void
	 */
	private function selectFilecacheWithShares(IQueryBuilder $qb): void {
		$qb->select(...self::FILECACHE_COLUMNS)
			->from('filecache', 'fc')
			->leftJoin('fc', 'mimetypes', 'mt', $qb->expr()->eq('fc.mimetype', 'mt.id'))
			->leftJoin('fc', 'mimetypes', 'mp', $qb->expr()->eq('fc.mimepart', 'mp.id'));
		$publicLink = $qb->expr()->andX(
			$qb->expr()->eq('s.file_source', 'fc.fileid'),
			$qb->expr()->eq('s.share_type', $qb->createNamedParameter(3, IQueryBuilder::PARAM_INT))
		);
		$qb->leftJoin('fc', 'share', 's', $publicLink)
			->leftJoin('fc', 'storages', 'st', $qb->expr()->eq('fc.storage', 'st.numeric_id'));
	}//end selectFilecacheWithShares()

	/**
	 * Add the access and download links, publication time and owner to a filecache row.
	 *
	 * A row with a public link share gets the share links, any other row the
	 * links that need a login.
	 *
	 * @param array $row The filecache row as selected by selectFilecacheWithShares().
	 *
	 * @return array The row with accessUrl, downloadUrl, published and owner.
	 */
	private function withLinksAndOwner(array $row): array {
		$row['accessUrl'] = $this->generateAuthenticatedAccessUrl(fileId: $row['fileid']);
		$row['downloadUrl'] = $this->generateAuthenticatedDownloadUrl(fileId: $row['fileid']);
		if (empty($row['share_token']) === false) {
			$row['accessUrl'] = $this->generateShareUrl(token: $row['share_token']);
			$row['downloadUrl'] = $this->generateShareUrl(token: $row['share_token']) . '/download';
		}

		$row['published'] = null;
		if (empty($row['share_stime']) === false) {
			$row['published'] = (new DateTime())->setTimestamp($row['share_stime'])->format('c');
		}

		$row['owner'] = $this->storageOwner(storageId: $row['storage_id']);
		return $row;
	}//end withLinksAndOwner()

	/**
	 * The owner a storage id names: the user of a `home::<user>` storage, else the id itself.
	 *
	 * @param string|null $storageId The storage id.
	 *
	 * @return string|null The owner, or null for an empty storage id.
	 */
	private function storageOwner(?string $storageId): ?string {
		if (empty($storageId) === true) {
			return null;
		}

		if (str_starts_with($storageId, 'home::') === true) {
			return substr($storageId, 6);
		}

		return $storageId;
	}//end storageOwner()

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
	public function getFilesByIds(array $fileIds): array {
		$normalisedIds = $this->normalisedFileIds(fileIds: $fileIds);
		if (empty($normalisedIds) === true) {
			return [];
		}

		// Reuse the existing batch query (single WHERE fileid IN (...)).
		$files = $this->getFiles(node: null, ids: $normalisedIds);

		$filesById = [];
		foreach ($files as $file) {
			$filesById[(string)$file['fileid']] = $file;
		}

		return $filesById;
	}//end getFilesByIds()

	/**
	 * The numeric entries of a fileid list as unique integers, in first-seen order.
	 *
	 * @param array<int, int|string> $fileIds The fileids; non-numeric entries are ignored.
	 *
	 * @return array<int, int> The unique ids.
	 */
	private function normalisedFileIds(array $fileIds): array {
		$normalisedIds = [];
		foreach ($fileIds as $fileId) {
			if (is_numeric($fileId) === true) {
				$normalisedIds[(int)$fileId] = (int)$fileId;
			}
		}

		return array_values($normalisedIds);
	}//end normalisedFileIds()

	/**
	 * Get all files for a given ObjectEntity by using its folder property as the node id.
	 * If the folder property is empty, search oc_filecache for a row where name matches the object's uuid.
	 * When several folders carry that name the oldest (lowest fileid) wins; with none, the result is empty.
	 *
	 * @param ObjectEntity $object The object entity whose folder property is used as node id
	 *
	 * @return array<int, array> List of files as associative arrays with share information
	 *
	 * @phpstan-param  ObjectEntity $object
	 * @phpstan-return list<FilecacheRow>
	 */
	#[\Override]
	public function getFilesForObject(ObjectEntity $object): array {
		// If the folder property is set, it is the node id.
		$folder = $object->getFolder();
		if ($folder !== null) {
			return $this->getFiles(node: (int)$folder);
		}

		// Otherwise the folder named after the object's uuid, if there is one.
		$nodeId = $this->filecache->folderIdForUuid(uuid: $object->getUuid());
		if ($nodeId === null) {
			return [];
		}

		return $this->getFiles(node: $nodeId);
	}//end getFilesForObject()

	/**
	 * Batched lookup: file IDs for a list of object UUIDs, in two queries.
	 *
	 * Only the folder named after each uuid counts, not an object's explicit
	 * `folder` property; see {@see FilecacheReads::fileIdsForObjects()}.
	 *
	 * @param string[] $uuids Object UUIDs to look up.
	 *
	 * @return array<string, int[]> Map of UUID -> list of file IDs (empty array if none).
	 */
	#[\Override]
	public function getFileIdsForObjects(array $uuids): array {
		return $this->filecache->fileIdsForObjects(uuids: $uuids);
	}//end getFileIdsForObjects()

	/**
	 * Resolve the owning object's UUID for a Nextcloud `filecache.fileid`.
	 *
	 * SECURITY BOUNDARY: the lookup is not scoped by storage, tenant or owner;
	 * the uuid is an unauthenticated candidate. Read the full warning on
	 * {@see FilecacheReads::owningObjectUuid()} before calling this.
	 *
	 * @param int $fileId The Nextcloud filecache fileid to resolve.
	 *
	 * @return string|null The owning object's UUID, or null when it cannot be resolved.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	#[\Override]
	public function findOwningObjectUuid(int $fileId): ?string {
		return $this->filecache->owningObjectUuid(fileId: $fileId);
	}//end findOwningObjectUuid()

	/**
	 * Generate a share URL from a share token.
	 *
	 * @param string $token The share token
	 *
	 * @phpstan-param string $token
	 *
	 * @return string
	 *
	 * @phpstan-return string
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-file-link-points-at-the-host-the-visitor-used
	 */
	private function generateShareUrl(string $token): string {
		return $this->shareUrls->shareLink(token: $token);
	}//end generateShareUrl()

	/**
	 * Generate an authenticated access URL for a file (requires login).
	 *
	 * This URL uses Nextcloud's file preview/access endpoint which requires
	 * the user to be authenticated to access the file.
	 *
	 * @param int $fileId The file ID
	 *
	 * @phpstan-param int $fileId
	 *
	 * @return string
	 *
	 * @phpstan-return string
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-file-link-points-at-the-host-the-visitor-used
	 */
	private function generateAuthenticatedAccessUrl(int $fileId): string {
		return $this->shareUrls->absolute(path: '/index.php/core/preview?fileId=' . $fileId . '&x=1920&y=1080&a=1');
	}//end generateAuthenticatedAccessUrl()

	/**
	 * Generate an authenticated download URL for a file (requires login).
	 *
	 * This URL uses Nextcloud's direct download endpoint which requires
	 * the user to be authenticated to download the file.
	 *
	 * @param int $fileId The file ID
	 *
	 * @phpstan-param int $fileId
	 *
	 * @return string
	 *
	 * @phpstan-return string
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-file-link-points-at-the-host-the-visitor-used
	 */
	private function generateAuthenticatedDownloadUrl(int $fileId): string {
		return $this->shareUrls->absolute(path: '/index.php/apps/openregister/api/files/' . $fileId . '/download');
	}//end generateAuthenticatedDownloadUrl()

	/**
	 * Publish a file through a public link share, reusing the existing one.
	 *
	 * @param PublicShareRequest $request The file, its owner, who shares it and when it is depublished.
	 *
	 * @return array The share's id, token, links and publication moment.
	 *
	 * @throws Exception When the share cannot be written.
	 */
	#[\Override]
	public function publishFile(PublicShareRequest $request): array {
		return $this->publicShares->publish(request: $request);
	}//end publishFile()

	/**
	 * Remove every public link share of a file.
	 *
	 * @param int $fileId The file.
	 *
	 * @return array The number of deleted shares and the file id.
	 */
	#[\Override]
	public function depublishFile(int $fileId): array {
		return $this->publicShares->depublish(fileId: $fileId);
	}//end depublishFile()

	/**
	 * Whether a file has a public link share.
	 *
	 * @param int $fileId The file.
	 *
	 * @return bool True when it is published.
	 */
	#[\Override]
	public function isFilePublished(int $fileId): bool {
		return $this->publicShares->isPublished(fileId: $fileId);
	}//end isFilePublished()

	/**
	 * Count all files in the Nextcloud installation
	 *
	 * @return int Total number of files in oc_filecache
	 *
	 * @phpstan-return int
	 */
	#[\Override]
	public function countAllFiles(): int {
		return $this->filecache->countAllFiles();
	}//end countAllFiles()

	/**
	 * Get total storage size of all files in the Nextcloud installation
	 *
	 * @return int Total size in bytes of all files in oc_filecache
	 *
	 * @phpstan-return int
	 */
	#[\Override]
	public function getTotalFilesSize(): int {
		return $this->filecache->getTotalFilesSize();
	}//end getTotalFilesSize()

	/**
	 * The summed size of the given files or folders.
	 *
	 * A folder's size in the file cache is the size of everything under it. A
	 * negative size means the entry was never scanned and is left out.
	 *
	 * @param list<int> $fileIds The file cache ids.
	 *
	 * @return int The total size in bytes, 0 for no ids.
	 *
	 * @spec openspec/specs/organisation-usage-measured/spec.md
	 */
	#[\Override]
	public function sumSizesByFileIds(array $fileIds): int {
		$total = 0;
		foreach (array_chunk(array_values(array_unique($fileIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->selectAlias($qb->createFunction('SUM(fc.size)'), 'total_size')
				->from('filecache', 'fc')
				->where($qb->expr()->in('fc.fileid', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->andWhere($qb->expr()->gte('fc.size', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)));
			$result = $qb->executeQuery();
			$row = $result->fetch();
			$result->closeCursor();
			$total += (int)($row['total_size'] ?? 0);
		}

		return $total;
	}//end sumSizesByFileIds()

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
	#[\Override]
	public function findUntrackedFiles(int $limit = 100, int $offset = 0): array {
		return $this->filecache->findUntrackedFiles(limit: $limit, offset: $offset);
	}//end findUntrackedFiles()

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

	/**
	 * Count untracked files
	 *
	 * Count files that exist in Nextcloud but haven't been tracked in file_texts table
	 *
	 * @return int Number of untracked files
	 */
	#[\Override]
	public function countUntrackedFiles(): int {
		return $this->filecache->countUntrackedFiles();
	}//end countUntrackedFiles()

}//end class
