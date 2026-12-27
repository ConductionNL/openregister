<?php

/**
 * OpenRegister FlowRunStoredColumns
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

use OCA\OpenRegister\Db\FlowRun;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Answers what a run read without its heavy columns holds: how it ended and
 * how far a suspended run got, reading the log or context column on its own
 * only when the run was read without it.
 *
 * Split out of FlowRunMapper so the mapper stays within phpmd's class
 * complexity limit.
 *
 * @spec openspec/specs/flow-run-summary/spec.md
 */
final class FlowRunStoredColumns {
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
	 * How a run ended, for a run read without its log.
	 *
	 * Only a stopped run read without its log needs the stored log: how it
	 * ended is written only there.
	 *
	 * @param FlowRun $run The run, read with or without its log.
	 *
	 * @return string The outcome, from the status vocabulary.
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	public function outcomeOf(FlowRun $run): string {
		if ((string)$run->getStatus() !== FlowRun::STATUS_STOPPED || $run->getLog() !== null) {
			return $run->getOutcome();
		}

		$withLog = clone $run;
		$withLog->setLog($this->log(runId: (int)$run->getId()));

		return $withLog->getOutcome();
	}//end outcomeOf()

	/**
	 * How far a suspended run got, per step that keeps progress; null for any other run.
	 *
	 * @param FlowRun $run The run, read with or without its context.
	 *
	 * @return array<string, array>|null The progress by step id, or null.
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
	 */
	public function progressOf(FlowRun $run): ?array {
		if ((string)$run->getStatus() !== FlowRun::STATUS_SUSPENDED) {
			return null;
		}

		$context = ($run->getContext() ?? $this->context(runId: (int)$run->getId()));
		$slots   = array_filter(
			(array)($context[FlowRun::RESUME_STATE_KEY] ?? []),
			static fn (mixed $slot): bool => is_array($slot[FlowRun::PROGRESS_KEY] ?? null)
		);

		return array_map(static fn (array $slot): array => $slot[FlowRun::PROGRESS_KEY], $slots);
	}//end progressOf()

	/**
	 * A run's stored context, read on its own.
	 *
	 * @param int $runId The run's id.
	 *
	 * @return array The context.
	 */
	private function context(int $runId): array {
		return (array)json_decode((string)$this->column(column: 'context', runId: $runId), true);
	}//end context()

	/**
	 * The log column of one run as stored, an empty list when it holds none.
	 *
	 * @param int $runId The run.
	 *
	 * @return array<mixed> The log.
	 */
	private function log(int $runId): array {
		$log = json_decode((string)$this->column(column: 'log', runId: $runId), true);
		if (is_array($log) === false) {
			return [];
		}

		return $log;
	}//end log()

	/**
	 * One column of one run, as stored.
	 *
	 * @param string $column The column.
	 * @param int    $runId  The run's id.
	 *
	 * @return mixed The raw value, false when the run is gone.
	 */
	private function column(string $column, int $runId): mixed {
		$qb = $this->db->getQueryBuilder();
		$qb->select($column)
			->from($this->table)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($runId, IQueryBuilder::PARAM_INT)));

		$result = $qb->executeQuery();
		$raw    = $result->fetchOne();
		$result->closeCursor();

		return $raw;
	}//end column()
}//end class
