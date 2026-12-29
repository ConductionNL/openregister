<?php

/**
 * OpenRegister FlowRunFlowCounts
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

use OCA\OpenRegister\Db\FlowActivityWindow;
use OCA\OpenRegister\Db\FlowRunViewer;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * The per-flow reads behind a flow summary ({@see FlowRunActivitySummary}):
 * how many visible runs each flow started since a moment, and the id of each
 * flow's newest visible run. Both are one grouped query each, scoped to what
 * the viewer may see.
 *
 * Split out of FlowRunMapper so the mapper stays within phpmd's class
 * complexity limit; the mapper reads the newest runs' rows itself.
 *
 * @spec openspec/specs/flow-run-summary/spec.md
 */
final class FlowRunFlowCounts {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection     $db         The database connection.
	 * @param string            $table      The run table, unprefixed.
	 * @param FlowRunConditions $conditions Scopes a query to what a viewer may see.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly string $table,
		private readonly FlowRunConditions $conditions,
	) {
	}//end __construct()

	/**
	 * How many visible runs each flow started since a moment.
	 *
	 * @param FlowActivityWindow $window The flows to count and the moment to count from.
	 * @param FlowRunViewer      $viewer The caller and the flows they own; a null requester means no scoping.
	 *
	 * @return array<string, int> Run count keyed by flow id; flows without runs are absent.
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	public function countSince(FlowActivityWindow $window, FlowRunViewer $viewer): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('flow_id')
			->selectAlias($qb->func()->count('id'), 'total')
			->from($this->table)
			->where($qb->expr()->in('flow_id', $qb->createNamedParameter($window->flowIds, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->gte('created', $qb->createNamedParameter($window->since, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->groupBy('flow_id');
		$this->conditions->scopeToVisible(qb: $qb, viewer: $viewer);

		return self::countsOf(result: $qb->executeQuery());
	}//end countSince()

	/**
	 * The run count per flow id a grouped count query returned; the cursor is closed afterwards.
	 *
	 * @param IResult $result The result, one row per flow with its `total`.
	 *
	 * @return array<string, int>
	 */
	private static function countsOf(IResult $result): array {
		$counts = [];
		while (($row = $result->fetch()) !== false) {
			$counts[(string)$row['flow_id']] = (int)$row['total'];
		}

		$result->closeCursor();

		return $counts;
	}//end countsOf()

	/**
	 * The id of each flow's newest visible run.
	 *
	 * @param array<int, string> $flowIds The flows to read.
	 * @param FlowRunViewer      $viewer  The caller and the flows they own; a null requester means no scoping.
	 *
	 * @return array<int, int> The newest run id of each flow that has one.
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	public function latestIds(array $flowIds, FlowRunViewer $viewer): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->max('id'), 'latest')
			->from($this->table)
			->where($qb->expr()->in('flow_id', $qb->createNamedParameter($flowIds, IQueryBuilder::PARAM_STR_ARRAY)))
			->groupBy('flow_id');
		$this->conditions->scopeToVisible(qb: $qb, viewer: $viewer);

		$latest = [];
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$latest[] = (int)$row['latest'];
		}

		$result->closeCursor();

		return $latest;
	}//end latestIds()
}//end class
