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
 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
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
 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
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
	 * Close every open record of a file.
	 *
	 * Unpublishing closes them all: no record of the file stays open.
	 *
	 * @param int      $fileId The Nextcloud file id.
	 * @param DateTime $moment The moment the records stop being valid.
	 *
	 * @return int The number of records closed.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function closeOpenForFile(int $fileId, DateTime $moment): int {
		return $this->closeOpenQuery(fileId: $fileId, moment: $moment)->executeStatement();

	}//end closeOpenForFile()

	/**
	 * Close every open record of a file but the one just recorded.
	 *
	 * Publishing again opens a new record; the ones before it stop being valid
	 * at the moment the new one was published.
	 *
	 * @param FileDigest $kept The new record, which stays open.
	 *
	 * @return int The number of records closed.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function closeOthersThan(FileDigest $kept): int {
		$qb = $this->closeOpenQuery(fileId: (int)$kept->getFileId(), moment: $kept->getPublishedAt());
		$qb->andWhere($qb->expr()->neq('id', $qb->createNamedParameter($kept->getId(), IQueryBuilder::PARAM_INT)));

		return $qb->executeStatement();

	}//end closeOthersThan()

	/**
	 * The update that closes the open records of a file, not yet run.
	 *
	 * @param int      $fileId The Nextcloud file id.
	 * @param DateTime $moment The moment the records stop being valid.
	 *
	 * @return IQueryBuilder The update.
	 */
	private function closeOpenQuery(int $fileId, DateTime $moment): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('unpublished_at', $qb->createNamedParameter($moment, IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('unpublished_at'));

		return $qb;

	}//end closeOpenQuery()

	/**
	 * One page of the open records (files published now), in id order.
	 *
	 * @param int $afterId The last id of the previous page, 0 for the first.
	 * @param int $limit   The page size.
	 *
	 * @return FileDigest[] The records.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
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
	 * @param FileDigest $found The record's id, with the moment the mismatch was found as
	 *                          its mismatchAt and the digest the file has now ('' when it is
	 *                          gone or unreadable) as its mismatchSha256.
	 *
	 * @return int The number of records marked: 1, or 0 when it already was.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function flagMismatch(FileDigest $found): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('mismatch_at', $qb->createNamedParameter($found->getMismatchAt(), IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->set('mismatch_sha256', $qb->createNamedParameter((string)$found->getMismatchSha256(), IQueryBuilder::PARAM_STR))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($found->getId(), IQueryBuilder::PARAM_INT)))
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
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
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
