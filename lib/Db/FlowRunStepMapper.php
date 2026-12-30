<?php

/**
 * Reads and writes flow-run steps.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use DateTimeInterface;
use OCA\OpenRegister\Db\FlowRun\FlowRunWindow;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Reads and writes flow-run steps.
 *
 * @template-extends QBMapper<FlowRunStep>
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
 */
class FlowRunStepMapper extends QBMapper implements FlowRunStepMapperInterface {

	use SelectByColumnTrait;
	use StoredMomentTrait;

	/**
	 * The table that holds flow runs, read to bound a step aggregate to a window.
	 *
	 * @var string
	 */
	private const RUNS_TABLE = 'openregister_flow_runs';

	/**
	 * The most delete statements one orphan sweep runs.
	 *
	 * @var int
	 */
	private const ORPHAN_MAX_BATCHES = 20;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(db: $db, tableName: 'openregister_flow_steps', entityClass: FlowRunStep::class);

	}//end __construct()

	/**
	 * Every step of one run, in walk order.
	 *
	 * @param string $runUuid The run uuid.
	 *
	 * @return array<int, FlowRunStep> The steps.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	public function findByRun(string $runUuid): array {
		$qb = $this->selectWhere(column: new LinkColumn(name: 'run_uuid', value: $runUuid));
		// CANONICAL order: by stream ordinal, then position within the
		// stream. A function of the path taken, never of which branch
		// returned first, so two runs of one flow read identically. Rows
		// written before streams existed carry the root path (back-filled)
		// and reproduce their old sequence order exactly.
		$qb->orderBy('ordinal_path', 'ASC')
			->addOrderBy('sequence', 'ASC')
			->addOrderBy('id', 'ASC');

		return $this->findEntities(query: $qb);
	}//end findByRun()

	/**
	 * The highest sequence recorded for a run so far.
	 *
	 * A resumed run must APPEND, so the walk continues numbering from here
	 * rather than restarting at zero — otherwise a suspended-then-resumed run
	 * reads as two overlapping histories and `ORDER BY sequence` interleaves
	 * them.
	 *
	 * @param string $runUuid The run uuid.
	 *
	 * @return integer The highest recorded sequence, or -1 when the run has no steps.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	#[\Override]
	public function highestSequence(string $runUuid): int {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->max('sequence'), 'top')
			->from($this->getTableName())
			->where($qb->expr()->eq('run_uuid', $qb->createNamedParameter($runUuid)));

		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		$top = ($row['top'] ?? null);
		if ($top === null) {
			return -1;
		}

		return (int)$top;
	}//end highestSequence()

	/**
	 * Delete the steps of one run.
	 *
	 * @param string $runUuid The run uuid.
	 *
	 * @return integer The number of rows removed.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	#[\Override]
	public function deleteByRun(string $runUuid): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('run_uuid', $qb->createNamedParameter($runUuid)));

		return (int)$qb->executeStatement();
	}//end deleteByRun()

	/**
	 * The most recent steps of one node type, optionally of one status: "which runs failed at this node".
	 *
	 * @param string                               $nodeType The namespaced node type, e.g. `openregister.set-fields`.
	 * @param array{status?: string|null, limit?: int} $filter   Only steps with this status (absent or null: any), and the most rows (default 100).
	 *
	 * @return array<int, FlowRunStep> The steps, newest first.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	public function findByNodeType(string $nodeType, array $filter = []): array {
		[$status, $limit] = [($filter['status'] ?? null), ($filter['limit'] ?? 100)];
		$qb = $this->selectWhere(column: new LinkColumn(name: 'node_type', value: $nodeType));
		if ($status !== null) {
			$qb->andWhere($qb->expr()->eq('status', $qb->createNamedParameter($status)));
		}

		$qb->orderBy('id', 'DESC')
			->setMaxResults(max(1, $limit));

		return $this->findEntities(query: $qb);
	}//end findByNodeType()

	/**
	 * Delete every step recorded before a moment, whatever run it belongs to.
	 *
	 * The retention sweep removes a run's steps with its run; this catches
	 * steps whose run row is already gone.
	 *
	 * @param DateTimeInterface $before Steps created before this moment are removed.
	 *
	 * @return integer The number of rows removed.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	public function deleteOlderThan(DateTimeInterface $before): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->lt('created', $qb->createNamedParameter($before, IQueryBuilder::PARAM_DATE)));

		return (int)$qb->executeStatement();
	}//end deleteOlderThan()

	/**
	 * Delete steps recorded before a moment whose run row is already gone, in bounded batches.
	 *
	 * Each batch reads at most `$batchSize` step ids and deletes them by id, so
	 * no statement holds a long lock; one call runs at most ORPHAN_MAX_BATCHES batches.
	 *
	 * @param DateTimeInterface $before    Only steps created before this moment are removed.
	 * @param int               $batchSize The most rows one statement removes.
	 *
	 * @return integer The number of rows removed.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	#[\Override]
	public function deleteOrphansBefore(DateTimeInterface $before, int $batchSize=10000): int {
		$batchSize = max(1, $batchSize);
		$removed   = 0;

		for ($batch = 0; $batch < self::ORPHAN_MAX_BATCHES; $batch++) {
			$ids      = $this->orphanIdsBefore(before: $before, limit: $batchSize);
			$removed += $this->deleteIds(ids: $ids);
			if (count($ids) < $batchSize) {
				break;
			}
		}

		return $removed;
	}//end deleteOrphansBefore()

	/**
	 * Delete the steps with these ids in one statement.
	 *
	 * @param array<int, int> $ids The step ids.
	 *
	 * @return integer The number of rows removed.
	 */
	private function deleteIds(array $ids): int {
		if ($ids === []) {
			return 0;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->in('id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)));

		return (int)$qb->executeStatement();
	}//end deleteIds()

	/**
	 * The ids of steps older than a moment whose run row no longer exists.
	 *
	 * @param DateTimeInterface $before Only steps created before this moment.
	 * @param int               $limit  The most ids returned.
	 *
	 * @return array<int, int> The step ids.
	 */
	private function orphanIdsBefore(DateTimeInterface $before, int $limit): array {
		$runs = $this->db->getQueryBuilder();
		$runs->select('uuid')->from(self::RUNS_TABLE);

		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->lt('created', $qb->createNamedParameter($before, IQueryBuilder::PARAM_DATE)))
			->andWhere($qb->createFunction('run_uuid NOT IN ('.$runs->getSQL().')'))
			->setMaxResults($limit);

		$result = $qb->executeQuery();
		$ids    = array_map(static fn (array $row): int => (int)$row['id'], $result->fetchAll());
		$result->closeCursor();

		return $ids;
	}//end orphanIdsBefore()

	/**
	 * Per node of one flow: executions, failures and the average duration of
	 * the successful ones, over the runs the window counts.
	 *
	 * One grouped query on (flow_id, ...) with the window's runs as a subquery,
	 * whatever the number of runs.
	 *
	 * @param string        $flowId The flow.
	 * @param FlowRunWindow $window Count only this organisation's runs created in this window.
	 *
	 * @return array<string, array{executions: int, failed: int, averageMs: float|null}> Keyed by node id.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
	 */
	#[\Override]
	public function aggregatesByNode(string $flowId, FlowRunWindow $window): array {
		$qb = $this->db->getQueryBuilder();
		$this->selectNodeAggregates(qb: $qb);
		$this->fromWindowRuns(qb: $qb, query: [$flowId, $window, null])->groupBy('node_id');

		$aggregates = [];
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$aggregates[(string)$row['node_id']] = $this->nodeAggregate(row: $row);
		}

		$result->closeCursor();

		return $aggregates;
	}//end aggregatesByNode()

	/**
	 * The last moment a step of each completed run of the window finished.
	 *
	 * A run whose steps retention already pruned is absent, so the caller
	 * counts it as duration unknown rather than averaging it as zero.
	 *
	 * @param string        $flowId The flow.
	 * @param FlowRunWindow $window Count only this organisation's runs created in this window.
	 *
	 * @return array<string, DateTime> Last finish keyed by run uuid.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
	 */
	#[\Override]
	public function lastFinishedByRun(string $flowId, FlowRunWindow $window): array {

		$qb = $this->db->getQueryBuilder();
		$qb->select('run_uuid')
			->selectAlias($qb->func()->max('finished'), 'last_finished');
		$this->fromWindowRuns(qb: $qb, query: [$flowId, $window, FlowRun::STATUS_COMPLETED])
			->groupBy('run_uuid');

		return $this->lastFinishes(result: $qb->executeQuery());
	}//end lastFinishedByRun()

	/**
	 * The readable last finish of each run in a grouped result; the cursor is closed after.
	 *
	 * @param IResult $result Rows of `run_uuid` and `last_finished`.
	 *
	 * @return array<string, DateTime> Last finish keyed by run uuid.
	 */
	private function lastFinishes(IResult $result): array {
		$finished = [];
		while (($row = $result->fetch()) !== false) {
			$moment = $this->storedMoment(value: $row['last_finished'] ?? null);
			if ($moment !== null) {
				$finished[(string)$row['run_uuid']] = $moment;
			}
		}

		$result->closeCursor();

		return $finished;
	}//end lastFinishes()

	/**
	 * Select per node: executions, failures and the average duration of the successful steps.
	 *
	 * @param IQueryBuilder $qb The step query, which carries the parameters.
	 *
	 * @return void
	 */
	private function selectNodeAggregates(IQueryBuilder $qb): void {
		$status = $this->quoted(identifier: 'status');
		$failures = sprintf('SUM(CASE WHEN %s = %s THEN 1 ELSE 0 END)', $status, $qb->createNamedParameter(FlowRunStep::STATUS_FAILED));
		$average = sprintf(
			'AVG(CASE WHEN %s = %s THEN %s END)',
			$status,
			$qb->createNamedParameter(FlowRunStep::STATUS_OK),
			$this->quoted(identifier: 'duration_ms')
		);
		$qb->select('node_id')
			->selectAlias($qb->func()->count('id'), 'executions')
			->selectAlias($qb->createFunction($failures), 'failed')
			->selectAlias($qb->createFunction($average), 'average_ms');
	}//end selectNodeAggregates()

	/**
	 * One node's aggregate row as the progress report reads it.
	 *
	 * @param array<string, mixed> $row The grouped row.
	 *
	 * @return array{executions: int, failed: int, averageMs: float|null} The aggregate.
	 */
	private function nodeAggregate(array $row): array {
		$average = null;
		if (($row['average_ms'] ?? null) !== null) {
			$average = (float)$row['average_ms'];
		}

		return [
			'executions' => (int)$row['executions'],
			'failed' => (int)($row['failed'] ?? 0),
			'averageMs' => $average,
		];
	}//end nodeAggregate()

	/**
	 * Restrict a step query to one flow's steps of the window's runs.
	 *
	 * @param IQueryBuilder                                  $qb    The step query.
	 * @param array{0: string, 1: FlowRunWindow, 2: ?string} $query The flow, the window, and the run status or null.
	 *
	 * @return IQueryBuilder The same query, for chaining.
	 */
	private function fromWindowRuns(IQueryBuilder $qb, array $query): IQueryBuilder {
		return $qb->from($this->getTableName())
			->where($qb->expr()->eq('flow_id', $qb->createNamedParameter($query[0])))
			->andWhere(
				$qb->expr()->in(
					'run_uuid',
					$qb->createFunction($this->windowRunsSql(qb: $qb, query: $query))
				)
			);
	}//end fromWindowRuns()

	/**
	 * The uuids of the window's runs, as subquery SQL bound on the outer query.
	 *
	 * @param IQueryBuilder                                  $qb    The outer query, which carries the parameters.
	 * @param array{0: string, 1: FlowRunWindow, 2: ?string} $query The flow, the window, and the run status or null.
	 *
	 * @return string The subquery.
	 */
	private function windowRunsSql(IQueryBuilder $qb, array $query): string {
		[$flowId, $window, $status] = $query;
		$runs = $this->db->getQueryBuilder();
		$runs->select('progressrun.uuid')
			->from(self::RUNS_TABLE, 'progressrun')
			->where($runs->expr()->eq('progressrun.flow_id', $qb->createNamedParameter($flowId)))
			->andWhere($runs->expr()->eq('progressrun.organisation', $qb->createNamedParameter($window->organisation)))
			->andWhere($runs->expr()->gte('progressrun.created', $qb->createNamedParameter($window->from, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->andWhere($runs->expr()->lte('progressrun.created', $qb->createNamedParameter($window->to, IQueryBuilder::PARAM_DATETIME_MUTABLE)));
		if ($status !== null) {
			$runs->andWhere($runs->expr()->eq('progressrun.status', $qb->createNamedParameter($status)));
		}

		return $runs->getSQL();
	}//end windowRunsSql()

	/**
	 * A column name quoted for the connected platform, for use inside a raw function.
	 *
	 * @param string $identifier The column.
	 *
	 * @return string The quoted column.
	 */
	private function quoted(string $identifier): string {
		return $this->db->getDatabasePlatform()->quoteIdentifier($identifier);
	}//end quoted()
}//end class
