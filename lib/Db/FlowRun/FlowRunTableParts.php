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
 * the per-flow summary reads and the retention deletes. Built together from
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
	}//end __construct()
}//end class
