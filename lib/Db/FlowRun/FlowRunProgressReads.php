<?php

/**
 * OpenRegister FlowRunProgressReads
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
 * The run reads behind a flow's progress report: run counts per flow and
 * status, and when each completed run started, both limited to one
 * organisation's runs created in a window.
 *
 * Split out of FlowRunMapper so the mapper stays within phpmd's coupling
 * limit; the mapper keeps the methods of its interface and hands them here.
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
 */
final class FlowRunProgressReads {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection        $db      The database connection.
	 * @param string               $table   The run table, unprefixed.
	 * @param FlowRunMapperSupport $support Folds the grouped rows into counts and moments.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly string $table,
		private readonly FlowRunMapperSupport $support,
	) {
	}//end __construct()

	/**
	 * Run counts per flow and status, for the window's organisation and creation window.
	 *
	 * @param array<int, string> $flowIds The flows to count.
	 * @param FlowRunWindow      $window  Count only this organisation's runs created in this window.
	 *
	 * @return array<string, array<string, int>> Run counts by status, keyed by flow id; flows without runs are absent.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
	 */
	public function countByStatus(array $flowIds, FlowRunWindow $window): array {
		if ($flowIds === []) {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('flow_id', 'status')
			->selectAlias($qb->func()->count('id'), 'total')
			->from($this->table);
		$this->narrow(qb: $qb, query: [$flowIds, $window]);
		$qb->groupBy('flow_id', 'status');

		return $this->support->statusCounts(qb: $qb);
	}//end countByStatus()

	/**
	 * When each completed run of the window was created, by run uuid.
	 *
	 * @param string        $flowId The flow.
	 * @param FlowRunWindow $window Count only this organisation's runs created in this window.
	 *
	 * @return array<string, DateTime> Creation moment keyed by run uuid.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
	 */
	public function completedStarts(string $flowId, FlowRunWindow $window): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('uuid', 'created')->from($this->table);
		$this->narrow(qb: $qb, query: [[$flowId], $window]);
		$qb->andWhere($qb->expr()->eq('status', $qb->createNamedParameter(FlowRun::STATUS_COMPLETED)));

		return $this->support->starts(qb: $qb);
	}//end completedStarts()

	/**
	 * Narrow a run query to the window's flows, organisation and creation window.
	 *
	 * @param IQueryBuilder                                   $qb    The query being built.
	 * @param array{0: array<int, string>, 1: FlowRunWindow} $query The flows and the window.
	 *
	 * @return void
	 */
	private function narrow(IQueryBuilder $qb, array $query): void {
		[$flowIds, $window] = $query;
		$qb->where($qb->expr()->in('flow_id', $qb->createNamedParameter($flowIds, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->eq('organisation', $qb->createNamedParameter($window->organisation)))
			->andWhere($qb->expr()->gte('created', $qb->createNamedParameter($window->from, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->andWhere($qb->expr()->lte('created', $qb->createNamedParameter($window->to, IQueryBuilder::PARAM_DATETIME_MUTABLE)));
	}//end narrow()
}//end class
