<?php

/**
 * OpenRegister FlowRunRowWrites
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
 * The single-statement writes on the run table that bypass the entity:
 * a running run's heartbeat, a run's subjects column, pinning unversioned
 * active runs to a flow version, and pruning old terminal runs.
 *
 * Split out of FlowRunMapper so the mapper stays within phpmd's coupling
 * limit; the mapper keeps the methods of its interface and hands them here.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final class FlowRunRowWrites {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection     $db         The database connection.
	 * @param string            $table      The run table, unprefixed.
	 * @param FlowRunConditions $conditions The shared status and age conditions.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly string $table,
		private readonly FlowRunConditions $conditions,
	) {
	}//end __construct()

	/**
	 * Move a running run's `updated` to a moment.
	 *
	 * Only while it is RUNNING. Without this a late beat from an executor that
	 * has already been reaped would push `updated` forward on a row the reaper
	 * has marked failed, hiding the abandonment it just recorded, and a beat
	 * arriving after a legitimate finish would disturb a terminal row.
	 *
	 * @param string   $uuid The run's uuid; empty touches nothing.
	 * @param DateTime $when The new `updated` moment.
	 *
	 * @return bool True when a running run was touched.
	 *
	 * @spec openspec/specs/flow-stale-runs/spec.md
	 */
	public function touch(string $uuid, DateTime $when): bool {
		if ($uuid === '') {
			return false;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->update($this->table)
			->set('updated', $qb->createNamedParameter($when, IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter(FlowRun::STATUS_RUNNING)));

		return $qb->executeStatement() > 0;
	}//end touch()

	/**
	 * Write only a run's subjects column.
	 *
	 * @param FlowRun $run The run, carrying its id and subjects.
	 *
	 * @return bool True when a row was written.
	 *
	 * @spec openspec/specs/flow-run-subjects/spec.md
	 */
	public function writeSubjects(FlowRun $run): bool {
		$subjects = $run->getSubjects();
		$encoded  = null;
		if ($subjects !== null) {
			$encoded = json_encode($subjects, JSON_THROW_ON_ERROR);
		}

		$qb = $this->db->getQueryBuilder();
		$qb->update($this->table)
			->set('subjects', $qb->createNamedParameter($encoded))
			->where($qb->expr()->eq('id', $qb->createNamedParameter((int)$run->getId(), IQueryBuilder::PARAM_INT)));

		return $qb->executeStatement() > 0;
	}//end writeSubjects()

	/**
	 * Delete terminal runs last touched before a moment.
	 *
	 * @param DateTime $before The moment.
	 *
	 * @return int The number of runs deleted.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function pruneBefore(DateTime $before): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->table)
			->where($qb->expr()->in('status', $qb->createNamedParameter(FlowRun::TERMINAL, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($this->conditions->untouchedSince(qb: $qb, before: $before));

		return (int)$qb->executeStatement();
	}//end pruneBefore()

	/**
	 * Pin a flow's active runs that carry no flow version to a version.
	 *
	 * @param string $flowUuid The flow.
	 * @param int    $version  The version to pin them to.
	 *
	 * @return int The number of runs pinned.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function pinUnversionedActive(string $flowUuid, int $version): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->table)
			->set('flow_version', $qb->createNamedParameter($version, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('flow_id', $qb->createNamedParameter($flowUuid)))
			->andWhere($qb->expr()->isNull('flow_version'))
			->andWhere($this->conditions->hasActiveStatus(qb: $qb));

		return (int)$qb->executeStatement();
	}//end pinUnversionedActive()
}//end class
