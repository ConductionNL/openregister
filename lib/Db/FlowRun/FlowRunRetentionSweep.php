<?php

/**
 * OpenRegister FlowRunRetentionSweep
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\FlowRun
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

namespace OCA\OpenRegister\Db\FlowRun;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Deletes runs from the run table and answers which ones it deleted.
 *
 * Only TERMINAL runs are swept by age. A `queued` or `suspended` run is work
 * that has not happened yet: a flow waiting on a timer can legitimately be
 * older than the retention window, and deleting it would silently cancel it
 * rather than expire its history.
 *
 * Every delete answers the uuids it removed, so the caller can remove the
 * runs' step rows too. Split out of FlowRunMapper so the mapper stays within
 * phpmd's class complexity limit.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
 */
final class FlowRunRetentionSweep {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db    The database connection.
	 * @param string        $table The run table, unprefixed.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly string $table,
	) {
	}//end __construct()

	/**
	 * Delete terminal runs older than a cutoff, optionally for one flow only.
	 *
	 * @param DateTime    $cutoff Runs updated before this are removed.
	 * @param string|null $flowId Restrict the deletion to one flow; null or '' is every flow.
	 *
	 * @return array<int, string> The uuids of the deleted runs.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	public function terminalOlderThan(DateTime $cutoff, ?string $flowId = null): array {
		$qb = $this->terminalUuidsBefore(cutoff: $cutoff);

		if ($flowId !== null && $flowId !== '') {
			$qb->andWhere($qb->expr()->eq('flow_id', $qb->createNamedParameter($flowId)));
		}

		return $this->deleteSelected(select: $qb);
	}//end terminalOlderThan()

	/**
	 * Delete terminal runs older than a cutoff, EXCLUDING a set of flows.
	 *
	 * @param DateTime           $cutoff         Runs updated before this are removed.
	 * @param array<int, string> $excludeFlowIds Flow ids with their own retention.
	 *
	 * @return array<int, string> The uuids of the deleted runs.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	public function terminalOlderThanExcluding(DateTime $cutoff, array $excludeFlowIds): array {
		$qb = $this->terminalUuidsBefore(cutoff: $cutoff);

		if (empty($excludeFlowIds) === false) {
			$qb->andWhere(
				$qb->expr()->notIn(
					'flow_id',
					$qb->createNamedParameter($excludeFlowIds, IQueryBuilder::PARAM_STR_ARRAY)
				)
			);
		}

		return $this->deleteSelected(select: $qb);
	}//end terminalOlderThanExcluding()

	/**
	 * Delete every run of one flow; an empty flow id deletes nothing.
	 *
	 * @param string $flowId The flow uuid.
	 *
	 * @return array<int, string> The deleted runs' uuids.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	public function byFlow(string $flowId): array {
		if ($flowId === '') {
			// Never let an empty id widen into "every run on the instance".
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('uuid')
			->from($this->table)
			->where($qb->expr()->eq('flow_id', $qb->createNamedParameter($flowId)));

		return $this->deleteSelected(select: $qb);
	}//end byFlow()

	/**
	 * A select of the uuids of terminal runs last updated before a cutoff.
	 *
	 * @param DateTime $cutoff Runs updated before this are selected.
	 *
	 * @return IQueryBuilder The select, open for more conditions.
	 */
	private function terminalUuidsBefore(DateTime $cutoff): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('uuid')
			->from($this->table)
			->where($qb->expr()->lt('updated', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->andWhere($qb->expr()->in('status', $qb->createNamedParameter(FlowRun::TERMINAL, IQueryBuilder::PARAM_STR_ARRAY)));

		return $qb;
	}//end terminalUuidsBefore()

	/**
	 * Run a select of run uuids, then delete those runs in one statement.
	 *
	 * @param IQueryBuilder $select A select of the `uuid` column.
	 *
	 * @return array<int, string> The uuids of the deleted runs.
	 */
	private function deleteSelected(IQueryBuilder $select): array {
		$uuids = $this->selectedUuids(select: $select);
		if (empty($uuids) === true) {
			return [];
		}

		$del = $this->db->getQueryBuilder();
		$del->delete($this->table)
			->where($del->expr()->in('uuid', $del->createNamedParameter($uuids, IQueryBuilder::PARAM_STR_ARRAY)));
		$del->executeStatement();
		return $uuids;
	}//end deleteSelected()

	/**
	 * Run a select of the `uuid` column and return the uuids as strings.
	 *
	 * @param IQueryBuilder $select The select.
	 *
	 * @return array<int, string> The uuids.
	 */
	private function selectedUuids(IQueryBuilder $select): array {
		$result = $select->executeQuery();
		$uuids  = [];
		while (($row = $result->fetch()) !== false) {
			$uuids[] = (string)$row['uuid'];
		}

		$result->closeCursor();
		return $uuids;
	}//end selectedUuids()
}//end class
