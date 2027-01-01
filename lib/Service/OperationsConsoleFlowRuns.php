<?php

/**
 * The flow run history the operations console counts failures from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTimeInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Kernel\Contracts\Processes\FailedFlowRunsInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Counts the flow runs that failed in a window, for the console's Jobs pane.
 *
 * The flow workers record no job outcome of their own: their runs are the flow
 * run history, so a failure there is what the console has to surface.
 *
 * @spec openspec/specs/operations-console/spec.md
 */
class OperationsConsoleFlowRuns implements FailedFlowRunsInterface {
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
	 * How many flow runs failed since a moment.
	 *
	 * @param DateTimeInterface $since The start of the window.
	 *
	 * @return int The number of failed runs created in the window.
	 *
	 * @spec openspec/specs/operations-console/spec.md
	 */
	#[\Override]
	public function failedSince(DateTimeInterface $since): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->createFunction('COUNT(*) AS `total`'))
			->from('openregister_flow_runs')
			->where($qb->expr()->eq('status', $qb->createNamedParameter(FlowRun::STATUS_FAILED)))
			->andWhere($qb->expr()->gte('created', $qb->createNamedParameter($since, IQueryBuilder::PARAM_DATETIME_IMMUTABLE)));

		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		return (int)($row['total'] ?? 0);
	}//end failedSince()
}//end class
