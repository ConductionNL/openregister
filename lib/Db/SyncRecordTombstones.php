<?php

/**
 * OpenRegister Sync Record Tombstones
 *
 * The tombstone bookkeeping of the sync records table: after a complete
 * harvest run, mark the external ids the run did not see and revive those it
 * did, and list the objects a pass tombstoned. Split from SyncRecordMapper,
 * which keeps the per-record tracking writes and reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Tombstone writes and reads on openregister_sync_records.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
class SyncRecordTombstones implements SyncRecordTombstonesInterface {
	/**
	 * The sync records table, as SyncRecordMapper names it.
	 */
	private const TABLE = 'openregister_sync_records';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Tombstone every external id of a source a complete run did not see, and clear the tombstone of those it did.
	 *
	 * The latest record of an unseen id gets `tombstoned` and `tombstonedAt`;
	 * every tombstoned record of a seen id has both cleared.
	 *
	 * @param int                 $sourceId The source.
	 * @param array<string, true> $seenIds  External ids the run saw, as keys.
	 * @param DateTime            $at       The tombstone time.
	 *
	 * @return int How many external ids were newly tombstoned.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $at is a public parameter callers pass by name.
	 */
	#[\Override]
	public function markTombstones(int $sourceId, array $seenIds, DateTime $at): int {
		[$toTombstone, $toClear] = self::partitionBySeen(
			latest: $this->latestPerExternalId(sourceId: $sourceId),
			seenIds: $seenIds
		);

		foreach (array_chunk($toTombstone, 500) as $chunk) {
			$this->tombstoneRecords(recordIds: $chunk, at: $at);
		}

		foreach (array_chunk($toClear, 500) as $chunk) {
			$this->clearTombstones(sourceId: $sourceId, externalIds: $chunk);
		}

		return count($toTombstone);
	}//end markTombstones()

	/**
	 * Split a source's latest records into the record ids to tombstone and the external ids to revive.
	 *
	 * @param array<string, array{id: int|string, tombstoned: mixed}> $latest  Row per external id.
	 * @param array<string, true>                                     $seenIds External ids the run saw, as keys.
	 *
	 * @return array{0: list<int>, 1: list<string>} Record ids of unseen live ids, then the seen external ids.
	 */
	private static function partitionBySeen(array $latest, array $seenIds): array {
		$toTombstone = [];
		$toClear     = [];
		foreach ($latest as $externalId => $row) {
			if (isset($seenIds[$externalId]) === true) {
				$toClear[] = (string)$externalId;
				continue;
			}

			if ((bool)$row['tombstoned'] === false) {
				$toTombstone[] = (int)$row['id'];
			}
		}

		return [$toTombstone, $toClear];
	}//end partitionBySeen()

	/**
	 * Mark records tombstoned at one moment.
	 *
	 * @param list<int> $recordIds The records.
	 * @param DateTime  $at        The tombstone time.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $at matches markTombstones().
	 */
	private function tombstoneRecords(array $recordIds, DateTime $at): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('tombstoned', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
			->set('tombstoned_at', $qb->createNamedParameter($at, IQueryBuilder::PARAM_DATE))
			->where($qb->expr()->in('id', $qb->createNamedParameter($recordIds, IQueryBuilder::PARAM_INT_ARRAY)));
		$qb->executeStatement();
	}//end tombstoneRecords()

	/**
	 * Clear the tombstone of every tombstoned record of a source with one of the given external ids.
	 *
	 * @param int          $sourceId    The source.
	 * @param list<string> $externalIds The external ids.
	 *
	 * @return void
	 */
	private function clearTombstones(int $sourceId, array $externalIds): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('tombstoned', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL))
			->set('tombstoned_at', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
			->where($qb->expr()->eq('source_id', $qb->createNamedParameter($sourceId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('tombstoned', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->in('external_id', $qb->createNamedParameter($externalIds, IQueryBuilder::PARAM_STR_ARRAY)));
		$qb->executeStatement();
	}//end clearTombstones()

	/**
	 * The object uuids of a source's records tombstoned at one moment.
	 *
	 * @param int      $sourceId The source.
	 * @param DateTime $at       The tombstone time the pass wrote.
	 *
	 * @return list<string> The linked object uuids, without duplicates.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $at is a public parameter callers pass by name.
	 */
	#[\Override]
	public function objectUuidsTombstonedAt(int $sourceId, DateTime $at): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('object_uuid')
			->from(self::TABLE)
			->where($qb->expr()->eq('source_id', $qb->createNamedParameter($sourceId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('tombstoned', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->eq('tombstoned_at', $qb->createNamedParameter($at, IQueryBuilder::PARAM_DATE)))
			->andWhere($qb->expr()->isNotNull('object_uuid'));

		return self::nonEmptyColumn(result: $qb->executeQuery(), column: 'object_uuid');
	}//end objectUuidsTombstonedAt()

	/**
	 * The non-empty values of one column of a result, in row order; closes the result.
	 *
	 * @param IResult $result The result.
	 * @param string  $column The column.
	 *
	 * @return list<string>
	 */
	private static function nonEmptyColumn(IResult $result, string $column): array {
		$values = [];
		while (($row = $result->fetch()) !== false) {
			if ((string)$row[$column] !== '') {
				$values[] = (string)$row[$column];
			}
		}

		$result->closeCursor();

		return $values;
	}//end nonEmptyColumn()

	/**
	 * The latest record (id and tombstone flag) per external id of a source.
	 *
	 * @param int $sourceId The source.
	 *
	 * @return array<string, array{id: int|string, tombstoned: mixed}> Row per external id.
	 */
	private function latestPerExternalId(int $sourceId): array {
		$latest = [];
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'external_id', 'tombstoned')
			->from(self::TABLE)
			->where($qb->expr()->eq('source_id', $qb->createNamedParameter($sourceId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNotNull('external_id'))
			->orderBy('id', 'ASC');
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			// Ascending ids: the last row seen per external id is its latest record.
			$latest[(string)$row['external_id']] = ['id' => $row['id'], 'tombstoned' => $row['tombstoned']];
		}

		$result->closeCursor();

		return $latest;
	}//end latestPerExternalId()
}//end class
