<?php

/**
 * EntryRowReader: one TimeManager row, read by uuid for its owner, as link metadata.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\TimeTracker
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\TimeTracker;

use OCA\OpenRegister\Service\LinkServiceRuntimeInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Throwable;

/**
 * Reads one TimeManager row by uuid, scoped to the user it must belong to, and turns it into link metadata.
 *
 * Lifted out of TimeTrackerLinkService, which builds it.
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */
final class EntryRowReader {

	/**
	 * The collaborators.
	 *
	 * @param IDBConnection               $db        The database the TimeManager tables live in.
	 * @param TimeTrackerEntryInfo        $entryInfo Turns a row into link metadata.
	 * @param LinkServiceRuntimeInterface $runtime   The logger.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly TimeTrackerEntryInfo $entryInfo,
		private readonly LinkServiceRuntimeInterface $runtime,
	) {
	}//end __construct()

	/**
	 * Read one row by uuid and normalise it.
	 *
	 * @param EntryRowLookup $lookup The table, uuid and user.
	 *
	 * @return array<string, mixed>|null The normalised row, or null when not found.
	 */
	public function fetchRow(EntryRowLookup $lookup): ?array {
		$row = $this->queryRowByUuid(lookup: $lookup);
		if ($row === null) {
			return null;
		}

		return $this->entryInfo->fromRow(row: $row);
	}//end fetchRow()

	/**
	 * Read one row by uuid, restricted to the user's rows.
	 *
	 * @param EntryRowLookup $lookup The table, uuid and user.
	 *
	 * @return object|null The row, or null when absent or unreadable.
	 */
	private function queryRowByUuid(EntryRowLookup $lookup): ?object {
		try {
			$result = $this->rowByUuidQuery(lookup: $lookup)->executeQuery();
			$row    = $result->fetch();
			$result->closeCursor();

			if ($row === false) {
				return null;
			}

			return (object)$row;
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('TimeTrackerLinkService::queryRowByUuid failed: ' . $e->getMessage());
			return null;
		}
	}//end queryRowByUuid()

	/**
	 * The query for one row by uuid, restricted to the user's rows.
	 *
	 * @param EntryRowLookup $lookup The table, uuid and user.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function rowByUuidQuery(EntryRowLookup $lookup): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($lookup->table)
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($lookup->uuid)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($lookup->uid)))
			->setMaxResults(1);

		return $qb;
	}//end rowByUuidQuery()
}//end class
