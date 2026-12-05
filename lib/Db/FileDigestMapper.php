<?php

/**
 * Mapper for FileDigest entities (`openregister_file_digests`).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/published-file-digest/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Class FileDigestMapper
 *
 * @method FileDigest insert(\OCP\AppFramework\Db\Entity $entity)
 * @method FileDigest update(\OCP\AppFramework\Db\Entity $entity)
 * @method FileDigest delete(\OCP\AppFramework\Db\Entity $entity)
 *
 * @template-extends QBMapper<FileDigest>
 *
 * @spec openspec/changes/published-file-digest/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
 */
class FileDigestMapper extends QBMapper {

	/**
	 * The table this mapper holds.
	 *
	 * @var string
	 */
	public const TABLE = 'openregister_file_digests';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(db: $db, tableName: self::TABLE, entityClass: FileDigest::class);

	}//end __construct()

	/**
	 * Close every open record of a file but one.
	 *
	 * Publishing again opens a new record; the ones before it stop being valid
	 * at the same moment. Unpublishing closes them all (no record is kept open).
	 *
	 * @param int      $fileId The Nextcloud file id.
	 * @param DateTime $moment The moment the records stop being valid.
	 * @param int|null $keepId The id of the record to leave open, or null to close all.
	 *
	 * @return int The number of records closed.
	 *
	 * @spec openspec/changes/published-file-digest/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function closeOpenForFile(int $fileId, DateTime $moment, ?int $keepId = null): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('unpublished_at', $qb->createNamedParameter($moment, IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('unpublished_at'));

		if ($keepId !== null) {
			$qb->andWhere($qb->expr()->neq('id', $qb->createNamedParameter($keepId, IQueryBuilder::PARAM_INT)));
		}

		return $qb->executeStatement();

	}//end closeOpenForFile()

	/**
	 * One page of the open records (files published now), in id order.
	 *
	 * @param int $afterId The last id of the previous page, 0 for the first.
	 * @param int $limit   The page size.
	 *
	 * @return FileDigest[] The records.
	 *
	 * @spec openspec/changes/published-file-digest/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function findOpenAfter(int $afterId, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->isNull('unpublished_at'))
			->andWhere($qb->expr()->gt('id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities(query: $qb);

	}//end findOpenAfter()

	/**
	 * Mark a record as no longer matching its file, keeping the first moment it was found.
	 *
	 * Only a record without a mismatch is written: a file refused on every
	 * download stays flagged from the first refusal, not from the latest one.
	 *
	 * @param int      $id      The record id.
	 * @param DateTime $moment  When the mismatch was found.
	 * @param string   $current The digest the file has now, '' when it is gone or unreadable.
	 *
	 * @return int The number of records marked: 1, or 0 when it already was.
	 *
	 * @spec openspec/changes/published-file-digest/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function flagMismatch(int $id, DateTime $moment, string $current): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('mismatch_at', $qb->createNamedParameter($moment, IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->set('mismatch_sha256', $qb->createNamedParameter($current, IQueryBuilder::PARAM_STR))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('mismatch_at'));

		return $qb->executeStatement();

	}//end flagMismatch()
	/**
	 * The open record of a file: the publication it is in now, or null when it is not published.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return FileDigest|null The newest record without an unpublication date, or null.
	 *
	 * @spec openspec/changes/published-file-digest/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function findOpenForFile(int $fileId): ?FileDigest {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('unpublished_at'))
			->orderBy('id', 'DESC')
			->setMaxResults(1);

		$found = $this->findEntities(query: $qb);

		return ($found[0] ?? null);

	}//end findOpenForFile()
}//end class
