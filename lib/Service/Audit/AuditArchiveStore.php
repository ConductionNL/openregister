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
	 * Rows moved per batch.
	 *
	 * @var integer
	 */
	public const BATCH_SIZE = 500;

	/**
	 * The archive filters: the PHP type each value is cast to, and how it is bound.
	 *
	 * @var array<string, array{string, int}>
	 */
	private const FILTER_TYPES = [
		'register'    => ['integer', IQueryBuilder::PARAM_INT],
		'schema'      => ['integer', IQueryBuilder::PARAM_INT],
		'object_uuid' => ['string', IQueryBuilder::PARAM_STR],
		'action'      => ['string', IQueryBuilder::PARAM_STR],
		'user'        => ['string', IQueryBuilder::PARAM_STR],
	];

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
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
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
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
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
	 * Sealed live rows created before a moment and below an id, oldest first, one batch.
	 *
	 * Only sealed rows move: the seal sweep reads the live table alone, so a row
	 * archived before it was sealed would stay unsealed and break the chain.
	 *
	 * @param DateTimeImmutable $cutoff  Rows created before this move.
	 * @param int               $belowId Only rows with a lower id.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	public function rowsCreatedBefore(DateTimeImmutable $cutoff, int $belowId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::LIVE)
			->where($qb->expr()->lt('created', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_DATETIME_IMMUTABLE)))
			->andWhere($qb->expr()->lt('id', $qb->createNamedParameter($belowId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNotNull('hash'))
			->andWhere($qb->expr()->neq('hash', $qb->createNamedParameter('')))
			->orderBy('id', 'ASC')
			->setMaxResults(self::BATCH_SIZE);

		return $this->fetchRows(qb: $qb);
	}//end rowsCreatedBefore()

	/**
	 * Copy rows to the archive and delete them from the live table, all or nothing.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows, as read from the live table.
	 *
	 * @return void
	 *
	 * @throws Throwable When a write fails; nothing is moved then.
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	public function move(array $rows): void {
		$this->db->beginTransaction();
		try {
			$ids = array_map(fn (array $row): int => $this->copyToArchive(row: $row), $rows);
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
	 * @param array{limit: int, cursor: int} $page The most rows in the page, and the id to read below (0 starts at the newest).
	 *
	 * @return array{results: array<int, array<string, mixed>>, limit: int, cursor: int, nextCursor: int|null}
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	public function archivePage(array $filters, array $page): array {
		$limit = max(1, min($page['limit'], 500));
		$qb    = $this->archiveQuery(filters: $filters, cursor: $page['cursor'])->setMaxResults($limit + 1);
		$rows  = $this->fetchRows(qb: $qb);
		$next  = null;
		if (count($rows) > $limit) {
			$rows = array_slice($rows, 0, $limit);
			$next = (int)end($rows)['id'];
		}

		return ['results' => $rows, 'limit' => $limit, 'cursor' => $page['cursor'], 'nextCursor' => $next];
	}//end archivePage()

	/**
	 * The archive query newest first, below a cursor and narrowed by the filters.
	 *
	 * @param array<string, string|int> $filters The filters.
	 * @param int                       $cursor  Only rows with a lower id; 0 for all.
	 *
	 * @return IQueryBuilder
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	private function archiveQuery(array $filters, int $cursor): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::ARCHIVE)->orderBy('id', 'DESC');
		if ($cursor > 0) {
			$qb->andWhere($qb->expr()->lt('id', $qb->createNamedParameter($cursor, IQueryBuilder::PARAM_INT)));
		}

		foreach (self::FILTER_TYPES as $column => [$phpType, $bindType]) {
			if (isset($filters[$column]) === true && $filters[$column] !== '') {
				$value = $filters[$column];
				settype($value, $phpType);
				$qb->andWhere($qb->expr()->eq($column, $qb->createNamedParameter($value, $bindType)));
			}
		}

		return $qb;
	}//end archiveQuery()

	/**
	 * Insert one row into the archive.
	 *
	 * @param array<string, mixed> $row The row as read from the live table.
	 *
	 * @return int The row's id.
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	private function copyToArchive(array $row): int {
		$insert = $this->db->getQueryBuilder()->insert(self::ARCHIVE);
		foreach ($row as $column => $value) {
			$insert->setValue($column, $insert->createNamedParameter($value));
		}

		$insert->executeStatement();

		return (int)$row['id'];
	}//end copyToArchive()

	/**
	 * Run a select and return its rows.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	private function fetchRows(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end fetchRows()
}//end class
