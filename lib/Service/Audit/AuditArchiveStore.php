<?php

/**
 * AuditArchiveStore - the reads and the move behind the audit archive
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use DateTimeImmutable;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Throwable;

/**
 * Reads old rows of the live audit table and moves them to the archive table in one transaction.
 */
class AuditArchiveStore {

	public const LIVE = 'openregister_audit_trails';

	public const ARCHIVE = 'openregister_audit_trails_archive';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * The id of the newest live row, or null for an empty trail.
	 *
	 * @return int|null
	 */
	public function newestLiveId(): ?int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->max('id'))->from(self::LIVE);
		$result = $qb->executeQuery();
		$newest = $result->fetchOne();
		$result->closeCursor();

		if ($newest === false || $newest === null) {
			return null;
		}

		return (int)$newest;
	}//end newestLiveId()

	/**
	 * The id of the oldest unsealed live row, or null when every live row is sealed.
	 *
	 * The seal sweep rewrites every live row from this id on, so no row at or
	 * above it may move: the sweep would chain the live rows past the archived
	 * ones and break the chain at the boundary.
	 *
	 * @return int|null
	 */
	public function earliestUnsealedLiveId(): ?int {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from(self::LIVE)
			->where($qb->expr()->isNull('hash'))
			->orderBy('id', 'ASC')
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$earliest = $result->fetchOne();
		$result->closeCursor();

		if ($earliest === false || $earliest === null) {
			return null;
		}

		return (int)$earliest;
	}//end earliestUnsealedLiveId()

	/**
	 * Sealed live rows created before a moment and below an id, oldest first.
	 *
	 * Only sealed rows move: the seal sweep reads the live table alone, so a row
	 * archived before it was sealed would stay unsealed and break the chain.
	 *
	 * @param DateTimeImmutable $cutoff  Rows created before this move.
	 * @param int               $belowId Only rows with a lower id.
	 * @param int               $limit   The most rows to read.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function rowsCreatedBefore(DateTimeImmutable $cutoff, int $belowId, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::LIVE)
			->where($qb->expr()->lt('created', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_DATETIME_IMMUTABLE)))
			->andWhere($qb->expr()->lt('id', $qb->createNamedParameter($belowId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNotNull('hash'))
			->andWhere($qb->expr()->neq('hash', $qb->createNamedParameter('')))
			->orderBy('id', 'ASC')
			->setMaxResults($limit);
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end rowsCreatedBefore()

	/**
	 * Copy rows to the archive and delete them from the live table, all or nothing.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows, as read from the live table.
	 *
	 * @return void
	 *
	 * @throws Throwable When a write fails; nothing is moved then.
	 */
	public function move(array $rows): void {
		$this->db->beginTransaction();
		try {
			$ids = [];
			foreach ($rows as $row) {
				$insert = $this->db->getQueryBuilder()->insert(self::ARCHIVE);
				foreach ($row as $column => $value) {
					$insert->setValue($column, $insert->createNamedParameter($value));
				}

				$insert->executeStatement();
				$ids[] = (int)$row['id'];
			}

			$delete = $this->db->getQueryBuilder();
			$delete->delete(self::LIVE)
				->where($delete->expr()->in('id', $delete->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)))
				->executeStatement();
			$this->db->commit();
		} catch (Throwable $failure) {
			$this->db->rollBack();
			throw $failure;
		}
	}//end move()

	/**
	 * One page of archived rows, newest first by id, read after a cursor.
	 *
	 * @param array<string, string|int> $filters The filters: register, schema, object_uuid, action, user.
	 * @param int                       $limit   The most rows in the page.
	 * @param int                       $cursor  Only rows with a lower id; 0 starts at the newest.
	 *
	 * @return array{results: array<int, array<string, mixed>>, limit: int, cursor: int, nextCursor: int|null}
	 */
	public function archivePage(array $filters, int $limit, int $cursor): array {
		$limit = max(1, min($limit, 500));
		$qb    = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::ARCHIVE)->orderBy('id', 'DESC')->setMaxResults($limit + 1);
		if ($cursor > 0) {
			$qb->andWhere($qb->expr()->lt('id', $qb->createNamedParameter($cursor, IQueryBuilder::PARAM_INT)));
		}

		foreach (['register', 'schema'] as $numeric) {
			if (isset($filters[$numeric]) === true && $filters[$numeric] !== '') {
				$qb->andWhere($qb->expr()->eq($numeric, $qb->createNamedParameter((int)$filters[$numeric], IQueryBuilder::PARAM_INT)));
			}
		}

		foreach (['object_uuid', 'action', 'user'] as $text) {
			if (isset($filters[$text]) === true && $filters[$text] !== '') {
				$qb->andWhere($qb->expr()->eq($text, $qb->createNamedParameter((string)$filters[$text])));
			}
		}

		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		$next = null;
		if (count($rows) > $limit) {
			$rows = array_slice($rows, 0, $limit);
			$last = end($rows);
			$next = (int)$last['id'];
		}

		return ['results' => $rows, 'limit' => $limit, 'cursor' => $cursor, 'nextCursor' => $next];
	}//end archivePage()
}//end class
