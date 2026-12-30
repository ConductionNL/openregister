<?php

/**
 * OpenRegister FlowRunTableParts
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

use OCA\OpenRegister\Kernel\Contracts\EntityEvents\RecordEventsInterface;
use OCP\IDBConnection;

/**
 * The parts FlowRunMapper delegates to: its support (terminal handling,
 * filter narrowing and row folding), reading a run's stored log or context,
 * the per-flow summary and progress reads, the single-statement writes and the
 * retention deletes. Built together from
 * one connection and table so the mapper holds one collaborator for them and
 * stays within phpmd's coupling limit.
 *
 * @spec openspec/specs/flow-run-summary/spec.md
 */
final class FlowRunTableParts {
	/**
	 * Terminal handling, filter narrowing and row folding.
	 *
	 * @var FlowRunMapperSupport
	 */
	public readonly FlowRunMapperSupport $support;

	/**
	 * Reads the log or context column of a run read without it.
	 *
	 * @var FlowRunStoredColumns
	 */
	public readonly FlowRunStoredColumns $storedColumns;

	/**
	 * The per-flow counts and newest ids behind a flow summary.
	 *
	 * @var FlowRunFlowCounts
	 */
	public readonly FlowRunFlowCounts $flowCounts;

	/**
	 * Deletes runs by age or by flow.
	 *
	 * @var FlowRunRetentionSweep
	 */
	public readonly FlowRunRetentionSweep $retention;

	/**
	 * The per-flow status counts and run starts behind a progress report.
	 *
	 * @var FlowRunProgressReads
	 */
	public readonly FlowRunProgressReads $progress;

	/**
	 * The single-statement writes: heartbeat, subjects, version pin and prune.
	 *
	 * @var FlowRunRowWrites
	 */
	public readonly FlowRunRowWrites $writes;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection              $db           The database connection.
	 * @param string                     $table        The run table, unprefixed.
	 * @param RecordEventsInterface|null $entityEvents Publishes run terminality; absent, it goes unannounced.
	 */
	public function __construct(IDBConnection $db, string $table, ?RecordEventsInterface $entityEvents = null) {
		$this->support       = new FlowRunMapperSupport(entityEvents: $entityEvents);
		$this->storedColumns = new FlowRunStoredColumns(db: $db, table: $table);
		$this->flowCounts    = new FlowRunFlowCounts(db: $db, table: $table, conditions: $this->support);
		$this->retention     = new FlowRunRetentionSweep(db: $db, table: $table);
		$this->progress      = new FlowRunProgressReads(db: $db, table: $table, support: $this->support);
		$this->writes        = new FlowRunRowWrites(db: $db, table: $table, conditions: $this->support);
	}//end __construct()

	/**
	 * The fair-share rule over the flows that have queued runs.
	 *
	 * Built here so the mapper hands it its two reads without naming the class.
	 *
	 * @param \Closure $waitingFlows Reads the flow ids that have queued runs, given a maximum.
	 * @param \Closure $queuedRuns   Reads one flow's queued runs, given the flow id and a maximum.
	 *
	 * @return FlowRunFairShares The rule.
	 *
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	public function fairShares(\Closure $waitingFlows, \Closure $queuedRuns): FlowRunFairShares {
		return new FlowRunFairShares(waitingFlows: $waitingFlows, queuedRuns: $queuedRuns);
	}//end fairShares()
}//end class
