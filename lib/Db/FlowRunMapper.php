<?php

/**
 * Persistence for flow runs.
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
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\FlowRun\FlowRunTerminalItems;
use OCA\OpenRegister\Db\FlowRun\FlowRunTerminalPlaceItems;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\RecordEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\FlowRunEnding;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Reads and writes flow runs.
 *
 * A mapper's public methods are its query vocabulary: each one is a distinct
 * question the scheduler, the worker or retention asks of the run table, and
 * they exist as named methods precisely so those questions are not rebuilt as
 * ad-hoc query builders at each call site.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.TooManyMethods)     Over by four since the subject-scoped
 * reads of `flow-runs-subject-scope`, for the same reason: each public method is
 * a distinct question with its own predicate set, and the private helpers behind
 * the new reads exist so a row read and its count cannot drift apart on what
 * they filter. Splitting the table across two mappers would hide the count, not
 * the vocabulary.
 * @SuppressWarnings(PHPMD.ExcessiveClassLength) Over the line budget by the same
 * change. Most of the length is the docblocks that record WHY each query carries
 * the predicates it does; those predicates are tenant boundaries, and trimming
 * the reasoning to fit a line count is the wrong trade.
 *
 * @template-extends QBMapper<FlowRun>
 *
 * @spec openspec/specs/flow-runs/spec.md
 * @spec openspec/specs/flow-queue-fairness/spec.md
 */
class FlowRunMapper extends QBMapper implements FlowRunMapperInterface {
	use StoredMomentTrait;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 * @param RecordEventsInterface|null $entityEvents Publishes run terminality
	 *                                                (FlowRunTerminalEvent).
	 *                                          Nullable so the mapper stays
	 *                                          constructible without a
	 *                                          container; absent, terminality
	 *                                          simply goes unannounced.
	 */
	public function __construct(
		IDBConnection $db,
		private readonly ?RecordEventsInterface $entityEvents = null,
	) {
		parent::__construct(db: $db, tableName: 'openregister_flow_runs', entityClass: FlowRun::class);

	}//end __construct()

	/**
	 * Update, announcing terminality.
	 *
	 * This is the ONE choke point every terminal status write passes — the
	 * engine's persist, the worker's failure paths and the stale-run reaper
	 * all land here — so the terminal event is dispatched from it rather
	 * than from each of those sites, where a new failure path could forget
	 * it. The event can therefore fire more than once for one run; its
	 * listeners are idempotent by contract (see the event's docblock).
	 *
	 * A terminal run's place items are cut to a bounded sample first
	 * ({@see FlowRunTerminalPlaceItems}): nothing resumes a finished run, and
	 * the full lists made one large sync run tens of megabytes. A finished
	 * top-level run's final items are stored the same way, on a copy, so the
	 * caller still holds every item ({@see FlowRunTerminalItems}).
	 *
	 * Dispatched AFTER the row is persisted: a listener that reads the run
	 * back must see the terminal status it was told about.
	 *
	 * @param Entity $entity The run to update.
	 *
	 * @return FlowRun The updated run.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
	 */
	#[\Override]
	public function update(Entity $entity): FlowRun {
		if ($entity instanceof FlowRun === false) {
			throw new InvalidArgumentException('FlowRunMapper persists FlowRun entities only.');
		}

		(new FlowRunTerminalPlaceItems())->compact(run: $entity);
		$written = parent::update(entity: (new FlowRunTerminalItems())->persistable(run: $entity));
		$updated = (new FlowRunTerminalItems())->returned(original: $entity, written: $written);

		if ($this->entityEvents !== null && $updated->isTerminal() === true) {
			$ending = new FlowRunEnding(runUuid: (string)$updated->getUuid(), status: (string)$updated->getStatus());
			$this->entityEvents->flowRunTerminal(ending: $ending->withFailedWrites(count: $updated->failedWrites()));
		}

		return $updated;
	}//end update()

	/**
	 * Find a run by its public uuid.
	 *
	 * @param string $uuid The run uuid.
	 *
	 * @return FlowRun The run.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no such run exists.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	#[\Override]
	public function findByUuid(string $uuid): FlowRun {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)));

		return $this->findEntity(query: $qb);
	}//end findByUuid()

	/**
	 * The suspended runs carrying a correlation key, capped at two.
	 *
	 * Two is all a fail-closed resolution needs (flow-approval-consolidation
	 * design D-7): zero is "not found", one is the addressee, and a second
	 * row already proves ambiguity, which refuses without caring whether a
	 * third exists. Only SUSPENDED runs are consulted, on the
	 * (status, correlation_key) index.
	 *
	 * @param string $correlationKey The business key.
	 *
	 * @return array<int, FlowRun> Zero, one or two suspended runs.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-the-signal-node-keeps-machine-to-machine-work-and-gains-a-correlation-key
	 */
	#[\Override]
	public function findSuspendedByCorrelationKey(string $correlationKey): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('status', $qb->createNamedParameter(FlowRun::STATUS_SUSPENDED)))
			->andWhere($qb->expr()->eq('correlation_key', $qb->createNamedParameter($correlationKey)))
			->orderBy('id', 'ASC')
			->setMaxResults(2);

		return $this->findEntities(query: $qb);
	}//end findSuspendedByCorrelationKey()

	/**
	 * Read one run FOR UPDATE — the critical section's lock.
	 *
	 * Must be called inside a transaction; the lock lives exactly as long as
	 * that transaction. Everything FlowRunCommit writes is computed from the
	 * row this returns, never from a value read before the lock was taken.
	 *
	 * @param string $uuid The run uuid.
	 *
	 * @return FlowRun The locked run.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When there is no such run.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-marking-must-be-written-as-a-delta-never-as-a-whole-overwrite
	 */
	#[\Override]
	public function lockByUuid(string $uuid): FlowRun {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)))
			->forUpdate();

		return $this->findEntity(query: $qb);
	}//end lockByUuid()

	/**
	 * List runs, newest first.
	 *
	 * VISIBILITY. `$requesterUid` is the scoping switch, and it is deliberately
	 * required-by-convention rather than optional-by-default: passing null means
	 * "no scoping", which is correct only for an administrator or a system read.
	 * Until this parameter existed the method had no scoping at ALL, so
	 * `GET /api/flow-runs` returned every run on the instance to any
	 * authenticated caller — including each run's log, which records the subject
	 * data the flow touched. That is precisely what design D7 of
	 * `shared-credentials-and-flows` exists to prevent.
	 *
	 * When scoping IS applied, a run is visible if the caller triggered it OR it
	 * belongs to a flow the caller owns. The second disjunct matters because
	 * `triggered_by` is NULL for cron- and trigger-fired runs, so a
	 * "only runs you triggered" rule would hide every automated run from the
	 * flow's own owner.
	 *
	 * An empty `$ownedFlowIds` is NOT the same as null: it means "the caller owns
	 * no flows", and the predicate must then reduce to `triggered_by = uid`
	 * rather than silently dropping the whole disjunction and matching nothing —
	 * or, worse, matching everything.
	 *
	 * @param FlowRunListing $listing The filters and the paging window.
	 * @param FlowRunViewer  $viewer  The caller and the flows they own; a null
	 *                                requester applies NO scoping (administrators
	 *                                and system reads only).
	 *
	 * @return array<int, FlowRun> The runs.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	#[\Override]
	public function findAllRuns(FlowRunListing $listing, FlowRunViewer $viewer): array {
		$qb = $this->listingPage(listing: $listing);

		$this->narrowToFilter(qb: $qb, filter: $listing->filter);
		$this->scopeToVisible(qb: $qb, viewer: $viewer);

		return $this->findEntities(query: $qb);
	}//end findAllRuns()

	/**
	 * How a run ended, for a run read without its log.
	 *
	 * @param FlowRun $run The run, read with or without its log.
	 *
	 * @return string The outcome, from the status vocabulary.
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	#[\Override]
	public function outcomeOf(FlowRun $run): string {
		if ((string)$run->getStatus() !== FlowRun::STATUS_STOPPED || $run->getLog() !== null) {
			return $run->getOutcome();
		}

		$withLog = clone $run;
		$withLog->setLog($this->storedLog(runId: (int)$run->getId()));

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
	#[\Override]
	public function progressOf(FlowRun $run): ?array {
		if ((string)$run->getStatus() !== FlowRun::STATUS_SUSPENDED) {
			return null;
		}

		$context = ($run->getContext() ?? $this->storedContext(runId: (int)$run->getId()));
		$progress = [];
		foreach ((array)($context[FlowRun::RESUME_STATE_KEY] ?? []) as $stepId => $slot) {
			if (is_array($slot) === true && is_array($slot[FlowRun::PROGRESS_KEY] ?? null) === true) {
				$progress[(string)$stepId] = $slot[FlowRun::PROGRESS_KEY];
			}
		}

		return $progress;
	}//end progressOf()

	/**
	 * A run's stored context, read on its own.
	 *
	 * @param int $runId The run's id.
	 *
	 * @return array The context.
	 */
	private function storedContext(int $runId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('context')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($runId, IQueryBuilder::PARAM_INT)));

		$result = $qb->executeQuery();
		$raw = $result->fetchOne();
		$result->closeCursor();

		return (array)json_decode((string)$raw, true);
	}//end storedContext()

	/**
	 * The log column of one run as stored, an empty list when it holds none.
	 *
	 * @param int $runId The run.
	 *
	 * @return array<mixed> The log.
	 */
	private function storedLog(int $runId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('log')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($runId, IQueryBuilder::PARAM_INT)));

		$result = $qb->executeQuery();
		$raw = $result->fetchOne();
		$result->closeCursor();

		$log = json_decode((string)$raw, true);
		if (is_array($log) === false) {
			return [];
		}

		return $log;
	}//end storedLog()

	/**
	 * The newest-first page of a run history, before narrowing and scoping.
	 *
	 * Reads the listing's columns: whole runs, or the light columns of a list.
	 *
	 * @param FlowRunListing $listing The paging window and the columns to read.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function listingPage(FlowRunListing $listing): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select(...$listing->columns)
			->from($this->getTableName())
			->orderBy('id', 'DESC')
			->setMaxResults($listing->limit)
			->setFirstResult($listing->offset);

		return $qb;
	}//end listingPage()

	/**
	 * Narrow a run list by every filter of a run history read.
	 *
	 * @param IQueryBuilder $qb     The query being built.
	 * @param FlowRunFilter $filter The filters.
	 *
	 * @return void
	 */
	private function narrowToFilter(IQueryBuilder $qb, FlowRunFilter $filter): void {
		$this->narrowToFlow(qb: $qb, flowId: $filter->flowId);
		$this->narrowToFlowSet(qb: $qb, flowIds: $filter->flowIds);
		$this->narrowToSince(qb: $qb, since: $filter->since);
		$this->narrowToStatus(qb: $qb, status: $filter->status);
	}//end narrowToFilter()

	/**
	 * Narrow a run list to one flow.
	 *
	 * @param IQueryBuilder $qb     The query being built.
	 * @param string|null   $flowId One flow; null or empty means no restriction.
	 *
	 * @return void
	 */
	private function narrowToFlow(IQueryBuilder $qb, string|null $flowId): void {
		if ($flowId !== null && $flowId !== '') {
			$qb->andWhere($qb->expr()->eq('flow_id', $qb->createNamedParameter($flowId)));
		}
	}//end narrowToFlow()

	/**
	 * Narrow a run list to a set of flows.
	 *
	 * @param IQueryBuilder      $qb      The query being built.
	 * @param array<int, string> $flowIds Any of these flows; empty means no restriction.
	 *
	 * @return void
	 */
	private function narrowToFlowSet(IQueryBuilder $qb, array $flowIds): void {
		if (empty($flowIds) === false) {
			$qb->andWhere($qb->expr()->in('flow_id', $qb->createNamedParameter(array_values($flowIds), IQueryBuilder::PARAM_STR_ARRAY)));
		}
	}//end narrowToFlowSet()

	/**
	 * Narrow a run list to runs created since a moment.
	 *
	 * @param IQueryBuilder $qb    The query being built.
	 * @param DateTime|null $since Only runs created at or after this moment.
	 *
	 * @return void
	 */
	private function narrowToSince(IQueryBuilder $qb, DateTime|null $since): void {
		if ($since !== null) {
			$qb->andWhere($qb->expr()->gte('created', $qb->createNamedParameter($since, IQueryBuilder::PARAM_DATETIME_MUTABLE)));
		}
	}//end narrowToSince()

	/**
	 * Narrow a run list to one status.
	 *
	 * @param IQueryBuilder $qb     The query being built.
	 * @param string|null   $status One status; null or empty means no restriction.
	 *
	 * @return void
	 */
	private function narrowToStatus(IQueryBuilder $qb, string|null $status): void {
		if ($status !== null && $status !== '') {
			$qb->andWhere($qb->expr()->eq('status', $qb->createNamedParameter($status)));
		}
	}//end narrowToStatus()

	/**
	 * Per flow: its most recent run and how many runs started since a moment.
	 *
	 * The read behind a flow list's "last run" and "runs this week" columns.
	 * Both halves apply the same visibility rule as {@see findAllRuns}, so the
	 * numbers a list shows never count a run its history would hide. Every
	 * requested flow gets an entry, a flow with no visible run included, so a
	 * caller can tell "never ran" from "not asked".
	 *
	 * @param FlowActivityWindow $window The flows to summarise and the moment to count from.
	 * @param FlowRunViewer      $viewer The caller and the flows they own; a null requester means no scoping.
	 *
	 * @return array<string, array{lastRun: array<string, mixed>|null, runsSince: int}> Keyed by flow id.
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	#[\Override]
	public function summarizeByFlow(FlowActivityWindow $window, FlowRunViewer $viewer): array {
		$summary = $this->emptySummaries(flowIds: $window->flowIds);
		if ($summary === []) {
			return [];
		}

		$ids = array_keys($summary);
		$ids = array_map(static fn ($id): string => (string)$id, $ids);

		$counts = $this->countSinceByFlow(window: new FlowActivityWindow(flowIds: $ids, since: $window->since), viewer: $viewer);
		$summary = $this->withRunCounts(summary: $summary, counts: $counts);

		$runs = $this->latestRunsByFlow(flowIds: $ids, viewer: $viewer);
		return $this->withLatestRuns(summary: $summary, runs: $runs);
	}//end summarizeByFlow()

	/**
	 * One empty summary entry per distinct, non-blank flow id.
	 *
	 * @param array<int, mixed> $flowIds The requested flows.
	 *
	 * @return array<string, array{lastRun: array<string, mixed>|null, runsSince: int}> Keyed by flow id.
	 */
	private function emptySummaries(array $flowIds): array {
		$summary = [];
		foreach ($flowIds as $flowId) {
			$flowId = trim((string)$flowId);
			if ($flowId !== '') {
				$summary[$flowId] = ['lastRun' => null, 'runsSince' => 0];
			}
		}

		return $summary;
	}//end emptySummaries()

	/**
	 * Write each requested flow's run count into its summary.
	 *
	 * @param array<string, array{lastRun: array<string, mixed>|null, runsSince: int}> $summary The summaries.
	 * @param array<string, int>                                                      $counts  Run counts by flow id.
	 *
	 * @return array<string, array{lastRun: array<string, mixed>|null, runsSince: int}> The summaries.
	 */
	private function withRunCounts(array $summary, array $counts): array {
		foreach ($counts as $flowId => $count) {
			if (isset($summary[$flowId]) === true) {
				$summary[$flowId]['runsSince'] = $count;
			}
		}

		return $summary;
	}//end withRunCounts()

	/**
	 * Write each requested flow's newest run into its summary.
	 *
	 * @param array<string, array{lastRun: array<string, mixed>|null, runsSince: int}> $summary The summaries.
	 * @param array<int, FlowRun>                                                     $runs    The newest runs.
	 *
	 * @return array<string, array{lastRun: array<string, mixed>|null, runsSince: int}> The summaries.
	 */
	private function withLatestRuns(array $summary, array $runs): array {
		foreach ($runs as $run) {
			$flowId = (string)$run->getFlowId();
			if (isset($summary[$flowId]) === false) {
				continue;
			}

			$summary[$flowId]['lastRun'] = $this->lastRunSummary(run: $run);
		}

		return $summary;
	}//end withLatestRuns()

	/**
	 * The fields a summary shows of a flow's newest run.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return array<string, mixed> The run's summary fields.
	 */
	private function lastRunSummary(FlowRun $run): array {
		return [
			'uuid' => $run->getUuid(),
			'status' => $run->getStatus(),
			'outcome' => $run->getOutcome(),
			'error' => $run->getError(),
			'created' => $run->getCreated()?->format(DateTime::ATOM),
			'updated' => $run->getUpdated()?->format(DateTime::ATOM),
		];
	}//end lastRunSummary()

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
	#[\Override]
	public function countSinceByFlow(FlowActivityWindow $window, FlowRunViewer $viewer): array {
		$qb = $this->runsSinceCountQuery(window: $window);
		$this->scopeToVisible(qb: $qb, viewer: $viewer);

		return $this->countsByFlow(qb: $qb);
	}//end countSinceByFlow()

	/**
	 * The per-flow count of runs created since a moment, before scoping.
	 *
	 * @param FlowActivityWindow $window The flows to count and the moment to count from.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function runsSinceCountQuery(FlowActivityWindow $window): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('flow_id')
			->selectAlias($qb->func()->count('id'), 'total')
			->from($this->getTableName())
			->where($qb->expr()->in('flow_id', $qb->createNamedParameter($window->flowIds, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->gte('created', $qb->createNamedParameter($window->since, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->groupBy('flow_id');

		return $qb;
	}//end runsSinceCountQuery()

	/**
	 * Run a per-flow count query.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return array<string, int> Run count keyed by flow id.
	 */
	private function countsByFlow(IQueryBuilder $qb): array {
		$counts = [];
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$counts[(string)$row['flow_id']] = (int)$row['total'];
		}

		$result->closeCursor();

		return $counts;
	}//end countsByFlow()

	/**
	 * The newest visible run of each flow, without its marking.
	 *
	 * Two queries rather than one per flow: the newest id per flow, then those
	 * rows. Only the columns a summary needs are read. That includes the log,
	 * because how a stopped run ended is written only there; the summary serves
	 * the outcome, never the log.
	 *
	 * @param array<int, string> $flowIds The flows to read.
	 * @param FlowRunViewer      $viewer  The caller and the flows they own; a null requester means no scoping.
	 *
	 * @return array<int, FlowRun> At most one run per flow.
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	#[\Override]
	public function latestRunsByFlow(array $flowIds, FlowRunViewer $viewer): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->max('id'), 'latest')
			->from($this->getTableName())
			->where($qb->expr()->in('flow_id', $qb->createNamedParameter($flowIds, IQueryBuilder::PARAM_STR_ARRAY)))
			->groupBy('flow_id');

		$this->scopeToVisible(qb: $qb, viewer: $viewer);

		return $this->summaryRowsFor(latest: $this->latestIds(qb: $qb));
	}//end latestRunsByFlow()

	/**
	 * Run the newest-id-per-flow query.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return array<int, int> The newest run id of each flow.
	 */
	private function latestIds(IQueryBuilder $qb): array {
		$latest = [];
		$result = $qb->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$latest[] = (int)$row['latest'];
		}

		$result->closeCursor();

		return $latest;
	}//end latestIds()

	/**
	 * The summary columns of these runs; no query when there are none.
	 *
	 * @param array<int, int> $latest The run ids.
	 *
	 * @return array<int, FlowRun> The runs.
	 */
	private function summaryRowsFor(array $latest): array {
		if ($latest === []) {
			return [];
		}

		$rows = $this->db->getQueryBuilder();
		$rows->select('id', 'uuid', 'flow_id', 'status', 'log', 'error', 'created', 'updated')
			->from($this->getTableName())
			->where($rows->expr()->in('id', $rows->createNamedParameter($latest, IQueryBuilder::PARAM_INT_ARRAY)));

		return $this->findEntities(query: $rows);
	}//end summaryRowsFor()

	/**
	 * Narrow a run query to what one caller may see.
	 *
	 * Extracted so the LIST and the SINGLE-RUN reads apply the same predicate
	 * rather than each carrying its own copy. Two copies of one access rule do
	 * not stay identical, and the copy that drifts is the one nobody is looking
	 * at — a divergence here does not throw, it just answers with somebody
	 * else's run, correctly formatted, HTTP 200.
	 *
	 * A null `$requesterUid` applies NO scoping. That is an administrator's
	 * semantics and must never be reached by falling through from a missing
	 * session; callers resolve "no identity" to a refusal before calling.
	 *
	 * @param IQueryBuilder $qb     The query being built.
	 * @param FlowRunViewer $viewer The caller and the flows the caller owns.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-object-attribution/spec.md
	 */
	private function scopeToVisible(IQueryBuilder $qb, FlowRunViewer $viewer): void {
		if ($viewer->requesterUid === null) {
			return;
		}

		$visible = $qb->expr()->orX(
			$qb->expr()->eq('triggered_by', $qb->createNamedParameter($viewer->requesterUid))
		);

		if (empty($viewer->ownedFlowIds) === false) {
			$visible->add(self::inFlows(qb: $qb, flowIds: $viewer->ownedFlowIds));
		}

		$qb->andWhere($visible);
	}//end scopeToVisible()

	/**
	 * The condition that a run belongs to one of the flows.
	 *
	 * @param IQueryBuilder      $qb      The query.
	 * @param array<int, string> $flowIds The flows.
	 *
	 * @return mixed The condition.
	 */
	private static function inFlows(IQueryBuilder $qb, array $flowIds): mixed {
		return $qb->expr()->in(
			'flow_id',
			$qb->createNamedParameter($flowIds, IQueryBuilder::PARAM_STR_ARRAY)
		);
	}//end inFlows()

	/**
	 * The suspended runs whose subject is this object.
	 *
	 * "Which run is waiting on this thing" is the question a leaf app asks when
	 * something outside the engine finishes — a decision concluded, a document
	 * signed — and needs to wake whatever was waiting for it.
	 *
	 * Deliberately narrowed to SUSPENDED. A completed or failed run is not
	 * waiting for anything, and signalling one would be a no-op at best and a
	 * second advance of a finished run at worst.
	 *
	 * This does NOT scope by caller: it is an engine-side lookup used to route
	 * an external outcome, not a user-facing read. Callers that expose anything
	 * derived from it must apply their own visibility rule.
	 *
	 * @param string  $subjectUuid The subject object's uuid.
	 * @param integer $limit       Maximum runs to return.
	 *
	 * @return FlowRun[] The suspended runs for that subject, oldest first.
	 *
	 * @spec openspec/specs/flow-object-attribution/spec.md
	 */
	#[\Override]
	public function findSuspendedBySubject(string $subjectUuid, int $limit = 25): array {
		if (trim($subjectUuid) === '') {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('subject_uuid', $qb->createNamedParameter($subjectUuid)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter(FlowRun::STATUS_SUSPENDED)))
			->orderBy('id', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities(query: $qb);
	}//end findSuspendedBySubject()

	/**
	 * Find one run by uuid, but only if this caller may see it.
	 *
	 * Returns null both when the run does not exist and when it exists but is
	 * not the caller's, so the caller cannot distinguish the two — the absence
	 * of a run and the absence of permission look identical from outside, which
	 * is what stops the endpoint being a probe for which runs exist.
	 *
	 * @param string        $uuid   The run uuid.
	 * @param FlowRunViewer $viewer The caller and the flows they own; a null requester is an administrator.
	 *
	 * @return FlowRun|null The run, or null when it does not exist or is not visible.
	 *
	 * @spec openspec/specs/flow-object-attribution/spec.md
	 */
	#[\Override]
	public function findByUuidVisibleTo(string $uuid, FlowRunViewer $viewer): ?FlowRun {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)))
			->setMaxResults(1);

		$this->scopeToVisible(qb: $qb, viewer: $viewer);

		return ($this->findEntities(query: $qb)[0] ?? null);
	}//end findByUuidVisibleTo()

	/**
	 * Delete terminal runs older than a cutoff, optionally for one flow only.
	 *
	 * Only TERMINAL runs are swept. A `queued` or `suspended` run is work that
	 * has not happened yet — a flow waiting on a timer can legitimately be
	 * older than the retention window, and deleting it would silently cancel
	 * it rather than expire its history.
	 *
	 * `$flowId` is what makes a per-flow override work: the sweep applies the
	 * instance cutoff to everything EXCEPT the flows declaring their own, then
	 * applies each of those flows' cutoff by id.
	 *
	 * @param DateTime $cutoff Runs updated before this are removed.
	 * @param string|null $flowId Restrict the deletion to one flow.
	 *
	 * @return array<int, string> The uuids of the deleted runs, so their step
	 *                            rows can be removed too.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	#[\Override]
	public function deleteTerminalOlderThan(DateTime $cutoff, ?string $flowId = null): array {
		$qb = $this->selectTerminalUuidsBefore(cutoff: $cutoff);

		if ($flowId !== null && $flowId !== '') {
			$qb->andWhere($qb->expr()->eq('flow_id', $qb->createNamedParameter($flowId)));
		}

		return $this->deleteSelectedRuns(select: $qb);
	}//end deleteTerminalOlderThan()

	/**
	 * Mark a running run as still alive.
	 *
	 * The stale reaper fails any run left `running` with an `updated` older than
	 * its threshold, on the stated premise that "a pass that is still going has
	 * touched its row far more recently than this". Nothing made that true:
	 * `updated` was written once when the run entered `running` and not again
	 * until it finished, so the reaper was not measuring liveness at all — it was
	 * measuring how long the run had been going. Any walk longer than the
	 * threshold was failed underneath a healthy executor, which then carried on
	 * and completed. Measured on the dev instance at low load: a run started
	 * 09:00:56 was marked abandoned 09:20:03 and went on to import every record.
	 *
	 * This is the write that makes the premise true. It is deliberately a narrow
	 * UPDATE rather than an entity save: the executor holds a FlowRun loaded
	 * before the walk, and persisting that would write back its whole stale row.
	 *
	 * @param string $uuid The run uuid.
	 * @param DateTime $when The moment to record.
	 *
	 * @return boolean Whether a running row was updated.
	 *
	 * @spec openspec/specs/flow-stale-runs/spec.md
	 */
	#[\Override]
	public function touch(string $uuid, DateTime $when): bool {
		if ($uuid === '') {
			return false;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('updated', $qb->createNamedParameter($when, IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)))
			// Only while it is RUNNING. Without this a late beat from an executor
			// that has already been reaped would push `updated` forward on a row
			// the reaper has marked failed, hiding the abandonment it just
			// recorded — and a beat arriving after a legitimate finish would
			// disturb a terminal row for no reason.
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter(FlowRun::STATUS_RUNNING)));

		return $qb->executeStatement() > 0;
	}//end touch()

	/**
	 * Write a run's `subjects` column alone, by id.
	 *
	 * Deliberately not an entity save: update() dispatches the terminal event
	 * for a finished run, and a repair that only records a subject must not
	 * re-fire it (the task, case and lock listeners act on it).
	 *
	 * @param FlowRun $run The run, with its id and subjects set.
	 *
	 * @return boolean Whether a row was updated.
	 *
	 * @spec openspec/specs/flow-run-subjects/spec.md
	 */
	#[\Override]
	public function writeSubjects(FlowRun $run): bool {
		$subjects = $run->getSubjects();
		$encoded  = null;
		if ($subjects !== null) {
			$encoded = json_encode($subjects, JSON_THROW_ON_ERROR);
		}

		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('subjects', $qb->createNamedParameter($encoded))
			->where($qb->expr()->eq('id', $qb->createNamedParameter((int)$run->getId(), IQueryBuilder::PARAM_INT)));

		return $qb->executeStatement() > 0;
	}//end writeSubjects()

	/**
	 * Delete every run of one flow, returning their uuids.
	 *
	 * @param string $flowId The flow uuid.
	 *
	 * @return array<int, string> The deleted runs' uuids.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	#[\Override]
	public function deleteByFlow(string $flowId): array {
		if ($flowId === '') {
			// Never let an empty id widen into "every run on the instance".
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('uuid')
			->from($this->getTableName())
			->where($qb->expr()->eq('flow_id', $qb->createNamedParameter($flowId)));

		return $this->deleteSelectedRuns(select: $qb);
	}//end deleteByFlow()

	/**
	 * Delete terminal runs older than a cutoff, EXCLUDING a set of flows.
	 *
	 * The instance-wide half of the sweep: every flow that does not declare its
	 * own retention.
	 *
	 * @param DateTime $cutoff Runs updated before this are removed.
	 * @param array<int, string> $excludeFlowIds Flow ids with their own retention.
	 *
	 * @return array<int, string> The uuids of the deleted runs.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	#[\Override]
	public function deleteTerminalOlderThanExcluding(DateTime $cutoff, array $excludeFlowIds): array {
		$qb = $this->selectTerminalUuidsBefore(cutoff: $cutoff);

		if (empty($excludeFlowIds) === false) {
			$qb->andWhere(
				$qb->expr()->notIn(
					'flow_id',
					$qb->createNamedParameter($excludeFlowIds, IQueryBuilder::PARAM_STR_ARRAY)
				)
			);
		}

		return $this->deleteSelectedRuns(select: $qb);
	}//end deleteTerminalOlderThanExcluding()

	/**
	 * A select of the uuids of terminal runs last updated before a cutoff.
	 *
	 * @param DateTime $cutoff Runs updated before this are selected.
	 *
	 * @return IQueryBuilder The select, open for more conditions.
	 */
	private function selectTerminalUuidsBefore(DateTime $cutoff): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('uuid')
			->from($this->getTableName())
			->where($qb->expr()->lt('updated', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->andWhere($qb->expr()->in('status', $qb->createNamedParameter(FlowRun::TERMINAL, IQueryBuilder::PARAM_STR_ARRAY)));

		return $qb;
	}//end selectTerminalUuidsBefore()

	/**
	 * Run a select of run uuids, then delete those runs in one statement.
	 *
	 * @param IQueryBuilder $select A select of the `uuid` column.
	 *
	 * @return array<int, string> The uuids of the deleted runs.
	 */
	private function deleteSelectedRuns(IQueryBuilder $select): array {
		$uuids = $this->selectedUuids(select: $select);
		if (empty($uuids) === true) {
			return [];
		}

		$del = $this->db->getQueryBuilder();
		$del->delete($this->getTableName())
			->where($del->expr()->in('uuid', $del->createNamedParameter($uuids, IQueryBuilder::PARAM_STR_ARRAY)));
		$del->executeStatement();
		return $uuids;
	}//end deleteSelectedRuns()

	/**
	 * Run a select of the `uuid` column and return the uuids as strings.
	 *
	 * @param IQueryBuilder $select The select.
	 *
	 * @return array<int, string> The uuids.
	 */
	private function selectedUuids(IQueryBuilder $select): array {
		$result = $select->executeQuery();
		$uuids = [];
		while (($row = $result->fetch()) !== false) {
			$uuids[] = (string)$row['uuid'];
		}

		$result->closeCursor();
		return $uuids;
	}//end selectedUuids()

	/**
	 * The runs that are still going, newest first.
	 *
	 * "Still going" is every NON-terminal status — `queued` (about to start),
	 * `running` (executing now) and `suspended` (mid-graph, waiting on a timer
	 * or a child run). A dashboard that showed only `running` would be empty
	 * almost all of the time: a run holds that status for the duration of one
	 * worker pass, while `queued` and `suspended` are where a run actually
	 * spends its wall-clock.
	 *
	 * Scoping is STRICT: pass an organisation and only that organisation's runs
	 * come back. A run recorded before runs carried an organisation (or queued
	 * with no session to attribute it to) has none, and is therefore returned
	 * to nobody — deliberately, since this feeds a widget every app renders to
	 * every user, and guessing a tenant for an unattributed run would leak one
	 * tenant's activity into another's dashboard.
	 *
	 * The subject filter only ever NARROWS. It is a second predicate on
	 * `subject_uuid` added NEXT TO the organisation predicate, never instead of
	 * it: a subject uuid is guessable, so a run in another organisation that
	 * happens to carry the asked-for subject must stay as invisible as it is
	 * without the filter. Filtering here, in the datastore, is also what keeps
	 * the total honest: a caller that filtered a bounded page client-side would
	 * silently drop every matching run the page did not contain.
	 *
	 * @param FlowRunSubjectScope $scope The organisation to restrict to and, optionally, the
	 *                                   subject object the runs must be anchored to.
	 * @param integer             $limit Page size.
	 *
	 * @return array<int, FlowRun> The non-terminal runs.
	 *
	 * @spec openspec/specs/flow-active-runs/spec.md
	 * @spec openspec/changes/flow-runs-subject-scope/specs/flow-runs-subject-scope/spec.md
	 */
	#[\Override]
	public function findActive(FlowRunSubjectScope $scope, int $limit = 25): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($this->hasActiveStatus(qb: $qb))
			->orderBy('id', 'DESC')
			->setMaxResults($limit);

		$this->narrowToOrganisation(qb: $qb, organisation: $scope->organisation);
		$this->narrowToSubject(qb: $qb, subject: $scope->subject);

		return $this->findEntities(query: $qb);
	}//end findActive()

	/**
	 * Whether one flow already has a run that has not finished.
	 *
	 * A SCHEDULED flow can be slower than its own interval — a hydra-shaped
	 * pipeline poll easily outlives five minutes — and `fireDueFlows()` has no
	 * overlap guard of its own, so tick N+1 would start while tick N is still
	 * going. Two runs of the same flow then race on whatever that flow is
	 * bookkeeping.
	 *
	 * This is the query that lets the scheduler refuse to do that. It is
	 * deliberately the same NON-terminal definition {@see findActive} uses:
	 * `queued`, `running` and `suspended` all mean "still going". A guard that
	 * only looked at `running` would let a suspended run be overlapped, which
	 * is precisely the long-lived state a slow flow spends its time in.
	 *
	 * Cheap on purpose — a count with a limit, not a fetch. The scheduler asks
	 * this once per due flow on every cron tick.
	 *
	 * Counting `queued` has a sharp edge worth knowing about: a run that is
	 * STARVED in the queue reads as "still going", so the guard refuses every
	 * later tick of that flow and the whole schedule stops. That is a real
	 * failure, not a hypothetical — it is why queued runs now expire
	 * ({@see expireQueuedBefore}) rather than waiting indefinitely.
	 *
	 * @param string $flowId The flow's uuid.
	 *
	 * @return boolean True when a non-terminal run exists for this flow.
	 *
	 * @spec openspec/changes/or-flow-scheduled-trigger/specs/flow-scheduled-trigger/spec.md
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	#[\Override]
	public function hasActiveRun(string $flowId): bool {
		if (trim($flowId) === '') {
			return false;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->eq('flow_id', $qb->createNamedParameter($flowId)))
			->andWhere($this->hasActiveStatus(qb: $qb))
			->setMaxResults(1);

		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		return $row !== false;
	}//end hasActiveRun()

	/**
	 * How many runs this flow has EVER had, terminal ones included.
	 *
	 * {@see hasActiveRun} answers a different question — whether a run is going
	 * right now — and a flow that ran to completion last year has none. Deleting
	 * a flow is irreversible, so the guard that authorises it has to ask about
	 * the flow's whole history, not its current activity.
	 *
	 * Used by {@see \OCA\OpenRegister\Repair\PurgePhantomMigratedFlows} as one
	 * conjunct of the never-dispatched proof: a row with even one run row has
	 * been part of something that happened and is never removed.
	 *
	 * @param string $flowId The flow's uuid.
	 *
	 * @return integer The number of run rows recorded against this flow.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function countRunsForFlow(string $flowId): int {
		if (trim($flowId) === '') {
			return 0;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->createFunction('COUNT(*) AS `total`'))
			->from($this->getTableName())
			->where($qb->expr()->eq('flow_id', $qb->createNamedParameter($flowId)));

		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		return (int)($row['total'] ?? 0);
	}//end countRunsForFlow()

	/**
	 * How many runs are still going, for one organisation.
	 *
	 * Separate from {@see findActive} because a widget shows a bounded list but
	 * an honest total — "3 of 47 running" needs the 47, and paging the whole
	 * set to count it would be absurd.
	 *
	 * Takes the same subject filter as {@see findActive}, applied the same
	 * way, so the total a widget states is the total of the rows it filtered
	 * rather than of a set the caller never asked for.
	 *
	 * @param string|null $organisation Restrict to one organisation uuid.
	 * @param string|null $subject Restrict to runs anchored to one subject object uuid.
	 *
	 * @return integer The number of non-terminal runs.
	 *
	 * @spec openspec/specs/flow-active-runs/spec.md
	 * @spec openspec/changes/flow-runs-subject-scope/specs/flow-runs-subject-scope/spec.md
	 */
	#[\Override]
	public function countActive(?string $organisation = null, ?string $subject = null): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->createFunction('COUNT(*) AS `total`'))
			->from($this->getTableName())
			->where($this->hasActiveStatus(qb: $qb));

		$this->narrowToOrganisation(qb: $qb, organisation: $organisation);
		$this->narrowToSubject(qb: $qb, subject: $subject);

		return $this->fetchTotal(qb: $qb);
	}//end countActive()

	/**
	 * The finished runs anchored to ONE subject object, newest first.
	 *
	 * A case page's "what already ran here". The read is deliberately narrow
	 * in a way the history surface (`findAllRuns`) is not: the subject is
	 * REQUIRED and the organisation is REQUIRED, and both are equality
	 * predicates in the datastore. There is no org-wide "all finished runs"
	 * on this path; a caller who wants that has the history endpoint, with
	 * its own per-caller visibility rule. Widening THIS read would widen run
	 * visibility through the back door, which `or-flow-active-runs` forbids.
	 *
	 * Fails CLOSED on a missing predicate: an empty organisation or subject
	 * returns nothing without a query rather than dropping the predicate and
	 * answering a wider question than was asked.
	 *
	 * @param FlowRunSubjectScope $scope The caller's organisation and the subject object uuid; both required.
	 * @param integer             $limit Page size.
	 *
	 * @return array<int, FlowRun> The terminal runs, newest first.
	 *
	 * @spec openspec/changes/flow-runs-subject-scope/specs/flow-runs-subject-scope/spec.md
	 */
	#[\Override]
	public function findCompletedForSubject(FlowRunSubjectScope $scope, int $limit = 25): array {
		if (($scope->organisation ?? '') === '' || ($scope->subject ?? '') === '') {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->orderBy('id', 'DESC')
			->setMaxResults($limit);

		$this->whereTerminalForSubject(qb: $qb, scope: $scope);

		return $this->findEntities(query: $qb);
	}//end findCompletedForSubject()

	/**
	 * How many finished runs one subject object has, for the honest total.
	 *
	 * Same predicates as {@see findCompletedForSubject}, so "3 of 14 earlier
	 * runs" counts the set the rows came from.
	 *
	 * @param string $organisation The caller's organisation uuid.
	 * @param string $subject The subject object uuid.
	 *
	 * @return integer The number of terminal runs on the subject.
	 *
	 * @spec openspec/changes/flow-runs-subject-scope/specs/flow-runs-subject-scope/spec.md
	 */
	#[\Override]
	public function countCompletedForSubject(string $organisation, string $subject): int {
		if ($organisation === '' || $subject === '') {
			return 0;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->createFunction('COUNT(*) AS `total`'))
			->from($this->getTableName());

		$this->whereTerminalForSubject(qb: $qb, scope: new FlowRunSubjectScope(organisation: $organisation, subject: $subject));

		return $this->fetchTotal(qb: $qb);
	}//end countCompletedForSubject()

	/**
	 * Narrow an active-run query to one organisation, when one is given.
	 *
	 * @param IQueryBuilder $qb           The query being built.
	 * @param string|null   $organisation The organisation; null or empty means no restriction.
	 *
	 * @return void
	 */
	private function narrowToOrganisation(IQueryBuilder $qb, ?string $organisation): void {
		if ($organisation === null || $organisation === '') {
			return;
		}

		$qb->andWhere($qb->expr()->eq('organisation', $qb->createNamedParameter($organisation)));
	}//end narrowToOrganisation()

	/**
	 * Add the subject predicate when a subject was asked for.
	 *
	 * One place for both the row read and the count, so the two cannot drift
	 * apart on what "this subject's runs" means. A null or empty subject adds
	 * nothing, which is what makes the unfiltered read bit-identical to before.
	 *
	 * @param IQueryBuilder $qb The query being built.
	 * @param string|null $subject The subject object uuid, or null for no filter.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-runs-subject-scope/specs/flow-runs-subject-scope/spec.md
	 */
	private function narrowToSubject(IQueryBuilder $qb, ?string $subject): void {
		if ($subject === null || $subject === '') {
			return;
		}

		$qb->andWhere($qb->expr()->eq('subject_uuid', $qb->createNamedParameter($subject)));
	}//end narrowToSubject()

	/**
	 * The three predicates of the completed-runs read: terminal, this organisation, this subject.
	 *
	 * Order is a correctness statement, not an optimisation: the organisation
	 * predicate is unconditional, so a guessed subject uuid from another
	 * tenant matches zero rows rather than leaking one.
	 *
	 * @param IQueryBuilder       $qb    The query being built.
	 * @param FlowRunSubjectScope $scope The caller's organisation and the subject object uuid, both non-empty.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-runs-subject-scope/specs/flow-runs-subject-scope/spec.md
	 */
	private function whereTerminalForSubject(IQueryBuilder $qb, FlowRunSubjectScope $scope): void {
		$qb->where(
			$qb->expr()->in(
				'status',
				$qb->createNamedParameter(FlowRun::TERMINAL, IQueryBuilder::PARAM_STR_ARRAY)
			)
		)
			->andWhere($qb->expr()->eq('organisation', $qb->createNamedParameter($scope->organisation)))
			->andWhere($qb->expr()->eq('subject_uuid', $qb->createNamedParameter($scope->subject)));
	}//end whereTerminalForSubject()

	/**
	 * Run a COUNT(*) query and return its one number.
	 *
	 * @param IQueryBuilder $qb A query selecting `COUNT(*) AS total`.
	 *
	 * @return integer The count.
	 *
	 * @spec openspec/changes/flow-runs-subject-scope/specs/flow-runs-subject-scope/spec.md
	 */
	private function fetchTotal(IQueryBuilder $qb): int {
		$result = $qb->executeQuery();
		$total = (int)$result->fetchOne();
		$result->closeCursor();

		return $total;
	}//end fetchTotal()

	/**
	 * Suspended runs that are due to resume.
	 *
	 * A run with no `resume_at` is waiting on something other than a clock — a
	 * child run, or a webhook — and is NOT picked up here. Resuming those on a
	 * timer would run them before whatever they are waiting for arrives.
	 *
	 * @param DateTime $now The current time.
	 * @param integer $limit Maximum runs to claim in one pass.
	 *
	 * @return array<int, FlowRun> The due runs.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	#[\Override]
	public function findDue(DateTime $now, int $limit = 25): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('status', $qb->createNamedParameter(FlowRun::STATUS_SUSPENDED)))
			->andWhere($qb->expr()->isNotNull('resume_at'))
			->andWhere(self::resumesBy(qb: $qb, now: $now))
			->orderBy('resume_at', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities(query: $qb);
	}//end findDue()

	/**
	 * The condition that a run's resume moment has come.
	 *
	 * @param IQueryBuilder $qb  The query.
	 * @param DateTime      $now The moment.
	 *
	 * @return mixed The condition.
	 */
	private static function resumesBy(IQueryBuilder $qb, DateTime $now): mixed {
		return $qb->expr()->lte(
			'resume_at',
			$qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_MUTABLE)
		);
	}//end resumesBy()

	/**
	 * Runs left in `running` by a worker pass that never came back.
	 *
	 * `execute()` sets `running` and clears it when the walk returns. A pass
	 * that dies instead — a fatal, a PHP timeout, an OOM, a container
	 * restart — never clears it, and no `catch` can help because the process
	 * is gone. The row then sits in `running` forever: the worker will not
	 * pick it up (it only reads `queued` and due `suspended` runs), so it is
	 * not just stale, it is unreachable.
	 *
	 * That was invisible while nothing read `running`. It stops being
	 * invisible the moment a dashboard widget shows live runs — 68 such rows
	 * existed on one dev instance, the oldest two days old, and every one of
	 * them would have read as "running right now".
	 *
	 * @param DateTime $before Runs not touched since this moment are stale.
	 * @param integer $limit Maximum runs to reap in one pass.
	 *
	 * @return array<int, FlowRun> The abandoned runs.
	 *
	 * @spec openspec/specs/flow-stale-runs/spec.md
	 */
	#[\Override]
	public function findStale(DateTime $before, int $limit = 25): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('status', $qb->createNamedParameter(FlowRun::STATUS_RUNNING)))
			->andWhere($this->untouchedSince(qb: $qb, before: $before))
			->orderBy('updated', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities(query: $qb);
	}//end findStale()

	/**
	 * Runs suspended on a SIGNAL that never came.
	 *
	 * The counterpart to {@see self::findStale()}, for the other status that can
	 * strand a run. `findDue()` deliberately skips suspended runs with no
	 * `resume_at`, because waking those on a clock would run them before the
	 * thing they are waiting for arrives. The consequence, until this existed,
	 * was that nothing looked at them at ALL: no query read them, so a signal
	 * that was never delivered — an approval nobody actioned, a webhook that
	 * fired at a dead endpoint, a child run that failed before it could report —
	 * left its run suspended forever.
	 *
	 * Forever is not the worst of it. `hasActiveRun()` counts `suspended`, so
	 * one such run also stops its flow from EVER being scheduled again. A
	 * missed signal silently retires the flow.
	 *
	 * These are FAILED rather than resumed, for the same reason
	 * {@see \OCA\OpenRegister\BackgroundJob\FlowRunWorker::reapStale()} fails rather than
	 * requeues: the run is mid-graph and resuming it would run the awaiting node
	 * as though its answer had arrived, when what actually happened is that
	 * nobody answered. Failing says that, and leaves retry to a person.
	 *
	 * @param DateTime $before Runs not touched since this moment have waited too long.
	 * @param integer $limit Maximum runs to claim in one pass.
	 *
	 * @return array<int, FlowRun> The abandoned runs.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-run-suspended-on-an-external-signal-must-be-reachable
	 */
	#[\Override]
	public function findAbandonedSignals(DateTime $before, int $limit = 25): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('status', $qb->createNamedParameter(FlowRun::STATUS_SUSPENDED)))
			->andWhere($qb->expr()->isNull('resume_at'))
			->andWhere($this->untouchedSince(qb: $qb, before: $before))
			->orderBy('updated', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities(query: $qb);
	}//end findAbandonedSignals()

	/**
	 * Runs parked waiting for somebody to allow a delegation.
	 *
	 * NO time predicate, unlike every other sweep here. A consent is not waiting
	 * on a clock: re-asking in five minutes is not how a person decides, and a
	 * parked run must be released the moment the answer lands rather than on the
	 * next tick of a timer that has nothing to do with it. The sweep re-resolves
	 * each run's delegation instead — the grant record IS the signal.
	 *
	 * Oldest first, so a run that has been waiting longest is released first when
	 * one answer frees several.
	 *
	 * @param integer $limit Maximum runs to claim in one pass.
	 *
	 * @return array<int, FlowRun> The parked runs.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	#[\Override]
	public function findAwaitingConsent(int $limit = 25): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->eq(
					'status',
					$qb->createNamedParameter(FlowRun::STATUS_AWAITING_CONSENT)
				)
			)
			->orderBy('id', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities(query: $qb);
	}//end findAwaitingConsent()

	/**
	 * Runs waiting to start, shared FAIRLY between the flows that are waiting.
	 *
	 * A single global FIFO — which is what this was — makes queue position a
	 * function of nothing but arrival order, so one flow that queues in bulk
	 * owns the entire queue until it drains. Measured on the dev instance
	 * 2026-08-02: ONE flow held 9,644 queued runs, and at 25 per cron pass a
	 * run queued behind them waited about thirty-two hours to start. Anything
	 * queued in that window — a schedule tick, a user pressing "run", a
	 * sub-flow — waited the same thirty-two hours, because FIFO cannot tell
	 * those apart from the burst.
	 *
	 * That is not a backlog that clears; it is a queue with no fairness
	 * property at all, and it returns the moment anything queues in bulk again.
	 *
	 * So the batch is divided between the flows that have work rather than
	 * handed to whoever arrived first: each waiting flow may take about
	 * `limit / flowCount` runs, oldest-first within the flow. The guarantee is
	 * the one FIFO lacks — NO FLOW CAN CONSUME MORE THAN ITS SHARE WHILE
	 * ANOTHER FLOW HAS WORK WAITING — so a flow that queues one run starts it
	 * on the next pass no matter how deep anyone else's backlog is.
	 *
	 * Flows are served oldest-waiting-first, and that ordering rotates by
	 * itself: serving a flow advances its oldest queued id, which moves it
	 * behind the flows it just went ahead of. Round-robin falls out of the
	 * ordering instead of needing a stored cursor.
	 *
	 * With exactly one flow waiting this is byte-for-byte the old behaviour —
	 * it takes the whole batch, oldest first — so the common case is unchanged.
	 *
	 * @param integer $limit Maximum runs to claim in one pass.
	 *
	 * @return array<int, FlowRun> The queued runs.
	 *
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	#[\Override]
	public function findQueued(int $limit = 25): array {
		if ($limit < 1) {
			return [];
		}

		$flowIds = $this->flowsWithQueuedRuns(limit: $limit);
		if ($flowIds === []) {
			return [];
		}

		return $this->claimShares(flowIds: $flowIds, limit: $limit);
	}//end findQueued()

	/**
	 * Take up to one share of queued runs from each flow, in order, within the limit.
	 *
	 * @param array<int, string> $flowIds The flows, longest-waiting first; never empty.
	 * @param integer            $limit   Maximum runs to take in total.
	 *
	 * @return array<int, FlowRun> The queued runs.
	 *
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	private function claimShares(array $flowIds, int $limit): array {
		// Ceil, not floor: with more waiting flows than batch slots a floor
		// would be zero and the pass would claim nothing at all.
		$share = (int)ceil($limit / count($flowIds));
		$runs = [];

		foreach ($flowIds as $flowId) {
			$remaining = ($limit - count($runs));
			if ($remaining < 1) {
				break;
			}

			foreach ($this->queuedForFlow(flowId: $flowId, limit: min($share, $remaining)) as $run) {
				$runs[] = $run;
			}
		}

		return $runs;
	}//end claimShares()

	/**
	 * The flows that have queued runs, the longest-waiting flow first.
	 *
	 * Ordered by each flow's OLDEST queued run, which is what makes the
	 * rotation self-maintaining: a flow that was just served has a newer oldest
	 * run and drops behind the others.
	 *
	 * Protected rather than private so the sharing rule in `findQueued()` can
	 * be tested for what it DECIDES, without a database standing in for the
	 * decision.
	 *
	 * @param integer $limit Maximum distinct flows to report.
	 *
	 * @return array<int, string> The flow ids.
	 *
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	protected function flowsWithQueuedRuns(int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('flow_id')
			->selectAlias($qb->func()->min('id'), 'oldest_id')
			->from($this->getTableName())
			->where($qb->expr()->eq('status', $qb->createNamedParameter(FlowRun::STATUS_QUEUED)))
			->groupBy('flow_id')
			->orderBy('oldest_id', 'ASC')
			->setMaxResults($limit);

		return self::flowIdsOf(result: $qb->executeQuery());
	}//end flowsWithQueuedRuns()

	/**
	 * The flow ids a result's rows carry, in order; the cursor is closed.
	 *
	 * @param IResult $result The result.
	 *
	 * @return array<int, string> The flow ids.
	 */
	private static function flowIdsOf(IResult $result): array {
		$flowIds = [];
		while (($row = $result->fetch()) !== false) {
			$flowIds[] = (string)$row['flow_id'];
		}

		$result->closeCursor();

		return $flowIds;
	}//end flowIdsOf()

	/**
	 * One flow's queued runs, oldest first.
	 *
	 * @param string $flowId The flow id.
	 * @param integer $limit Maximum runs to return.
	 *
	 * @return array<int, FlowRun> The queued runs.
	 *
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	protected function queuedForFlow(string $flowId, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('status', $qb->createNamedParameter(FlowRun::STATUS_QUEUED)))
			->andWhere($qb->expr()->eq('flow_id', $qb->createNamedParameter($flowId)))
			->orderBy('id', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities(query: $qb);
	}//end queuedForFlow()

	/**
	 * Abandon runs that have waited in `queued` past their sell-by date.
	 *
	 * A queued run is an intention to do something NOW. Running a schedule tick
	 * from last Tuesday does not catch the flow up, it replays a decision
	 * against a world that has moved on — and a poll, a reminder or a sync that
	 * fires days late is usually worse than one that never fired, because
	 * nothing downstream expects it any more.
	 *
	 * FAILED rather than deleted, and failed one row at a time in capped
	 * batches rather than in a single sweeping statement. The status carries an
	 * explanation, the run stays visible on every surface that lists runs, and
	 * the existing retry endpoint turns it back into work if a person decides
	 * the tick still matters. That is the same call `reapStale()` makes for
	 * abandoned `running` rows, for the same reason: a cron job may say "this
	 * did not happen", never "this should happen anyway".
	 *
	 * This also unwedges the SCHEDULER. `hasActiveRun()` counts `queued`, so a
	 * starved run makes the singleton guard refuse every later tick of its own
	 * flow ({@see FlowScheduleService}) — one stuck run silently stops the
	 * whole schedule. Expiring it lets the next tick fire.
	 *
	 * @param FlowRunQueueExpiry $expiry The cut-off, the recorded reason and the batch cap.
	 *
	 * @return array<int, FlowRun> The runs that were expired.
	 *
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	#[\Override]
	public function expireQueuedBefore(FlowRunQueueExpiry $expiry): array {
		if ($expiry->limit < 1) {
			return [];
		}

		return $this->expireStillQueued(runs: $this->queuedBefore(expiry: $expiry), reason: $expiry->reason);
	}//end expireQueuedBefore()

	/**
	 * Fail every run of a list that is still queued, all at one moment.
	 *
	 * @param array<int, FlowRun> $runs   The queued runs read for expiry.
	 * @param string              $reason Written to each expired run's error.
	 *
	 * @return array<int, FlowRun> The runs that were expired.
	 */
	private function expireStillQueued(array $runs, string $reason): array {
		$expired = [];
		$now = new DateTime();

		foreach ($runs as $run) {
			// Re-checked rather than assumed: the row was read outside a
			// transaction and a worker pass may have started it since.
			if ($run->getStatus() !== FlowRun::STATUS_QUEUED) {
				continue;
			}

			$run->setStatus(FlowRun::STATUS_FAILED);
			$run->setError($reason);
			$run->setUpdated($now);
			$expired[] = $this->update(entity: $run);
		}

		return $expired;
	}//end expireStillQueued()

	/**
	 * Queued runs created before a cut-off, oldest first.
	 *
	 * @param FlowRunQueueExpiry $expiry The cut-off and the batch cap.
	 *
	 * @return array<int, FlowRun> The runs.
	 *
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	protected function queuedBefore(FlowRunQueueExpiry $expiry): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('status', $qb->createNamedParameter(FlowRun::STATUS_QUEUED)))
			->andWhere(
				$qb->expr()->lt(
					'created',
					$qb->createNamedParameter($expiry->before, IQueryBuilder::PARAM_DATETIME_MUTABLE)
				)
			)
			->orderBy('id', 'ASC')
			->setMaxResults($expiry->limit);

		return $this->findEntities(query: $qb);
	}//end queuedBefore()

	/**
	 * Delete terminal runs older than a cut-off.
	 *
	 * Runs are operational data and grow without bound; this instance has
	 * already been taken down once by an unbounded log file. Only TERMINAL
	 * runs are eligible — deleting a suspended run would strand whatever it
	 * was waiting for.
	 *
	 * @param DateTime $before Delete terminal runs last updated before this.
	 *
	 * @return integer The number of runs deleted.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	#[\Override]
	public function pruneBefore(DateTime $before): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->in('status', $qb->createNamedParameter(FlowRun::TERMINAL, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($this->untouchedSince(qb: $qb, before: $before));

		return (int)$qb->executeStatement();
	}//end pruneBefore()

	/**
	 * Pin every still-movable run of a flow that has no version yet.
	 *
	 * The upgrade path. Deliberately scoped to `flow_version IS NULL` so it is
	 * idempotent — a second pass matches nothing — and to ACTIVE runs, so a
	 * terminal run from before versioning keeps its null rather than being
	 * told, retrospectively, that it executed version 1.
	 *
	 * @param string  $flowUuid The flow.
	 * @param integer $version  The version to pin.
	 *
	 * @return integer The number of runs pinned.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	#[\Override]
	public function pinUnversionedActive(string $flowUuid, int $version): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('flow_version', $qb->createNamedParameter($version, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('flow_id', $qb->createNamedParameter($flowUuid)))
			->andWhere($qb->expr()->isNull('flow_version'))
			->andWhere($this->hasActiveStatus(qb: $qb));

		return (int)$qb->executeStatement();
	}//end pinUnversionedActive()

	/**
	 * The condition that a run has one of the active statuses.
	 *
	 * @param IQueryBuilder $qb The query the condition is for.
	 *
	 * @return string The condition.
	 */
	private function hasActiveStatus(IQueryBuilder $qb): string {
		return $qb->expr()->in(
			'status',
			$qb->createNamedParameter(FlowRun::ACTIVE, IQueryBuilder::PARAM_STR_ARRAY)
		);
	}//end hasActiveStatus()

	/**
	 * The condition that a run was last touched before a moment.
	 *
	 * @param IQueryBuilder $qb     The query the condition is for.
	 * @param DateTime      $before The moment.
	 *
	 * @return string The condition.
	 */
	private function untouchedSince(IQueryBuilder $qb, DateTime $before): string {
		return $qb->expr()->lt(
			'updated',
			$qb->createNamedParameter($before, IQueryBuilder::PARAM_DATETIME_MUTABLE)
		);
	}//end untouchedSince()

	/**
	 * Per flow, how many of its runs created in the window ended in each status.
	 *
	 * One grouped query over (flow_id, created), index `or_flowrun_flow_created_idx`,
	 * whatever the number of runs. Only the window's organisation is counted.
	 *
	 * @param array<int, string> $flowIds      The flows to count.
	 * @param string             $organisation Count only this organisation's runs.
	 * @param DateTime           $from         Runs created from this moment.
	 * @param DateTime           $to           Runs created up to this moment.
	 *
	 * @return array<string, array<string, int>> Run counts by status, keyed by flow id; flows without runs are absent.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
	 */
	#[\Override]
	public function countByStatusInWindow(array $flowIds, string $organisation, DateTime $from, DateTime $to): array {
		if ($flowIds === []) {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('flow_id', 'status')
			->selectAlias($qb->func()->count('id'), 'total')
			->from($this->getTableName());
		$this->narrowToProgressWindow(qb: $qb, flowIds: $flowIds, organisation: $organisation, between: [$from, $to]);
		$qb->groupBy('flow_id', 'status');

		return self::statusCountsOf(result: $qb->executeQuery());
	}//end countByStatusInWindow()

	/**
	 * Run counts by status, keyed by flow id, from a grouped result; the cursor is closed.
	 *
	 * @param IResult $result The result.
	 *
	 * @return array<string, array<string, int>> The counts.
	 */
	private static function statusCountsOf(IResult $result): array {
		$counts = [];
		while (($row = $result->fetch()) !== false) {
			$counts[(string)$row['flow_id']][(string)$row['status']] = (int)$row['total'];
		}

		$result->closeCursor();

		return $counts;
	}//end statusCountsOf()

	/**
	 * When each completed run of the window was created, by run uuid.
	 *
	 * The start half of a run's duration; the end half is its last step
	 * ({@see FlowRunStepMapper::lastFinishedByRun()}). Reads two columns, one
	 * query.
	 *
	 * @param string   $flowId       The flow.
	 * @param string   $organisation Count only this organisation's runs.
	 * @param DateTime $from         Runs created from this moment.
	 * @param DateTime $to           Runs created up to this moment.
	 *
	 * @return array<string, DateTime> Creation moment keyed by run uuid.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
	 */
	#[\Override]
	public function completedRunStartsInWindow(string $flowId, string $organisation, DateTime $from, DateTime $to): array {

		$qb = $this->db->getQueryBuilder();
		$qb->select('uuid', 'created')->from($this->getTableName());
		$this->narrowToProgressWindow(qb: $qb, flowIds: [$flowId], organisation: $organisation, between: [$from, $to]);
		$qb->andWhere($qb->expr()->eq('status', $qb->createNamedParameter(FlowRun::STATUS_COMPLETED)));

		return $this->startsOf(result: $qb->executeQuery());
	}//end completedRunStartsInWindow()

	/**
	 * Creation moments keyed by run uuid, from a result; rows without either are skipped and the cursor is closed.
	 *
	 * @param IResult $result The result.
	 *
	 * @return array<string, DateTime> The moments.
	 */
	private function startsOf(IResult $result): array {
		$starts = [];
		while (($row = $result->fetch()) !== false) {
			$created = $this->storedMoment(value: $row['created'] ?? null);
			if ($created !== null && (string)($row['uuid'] ?? '') !== '') {
				$starts[(string)$row['uuid']] = $created;
			}
		}

		$result->closeCursor();

		return $starts;
	}//end startsOf()

	/**
	 * Narrow a run query to the window's flows, organisation and creation window.
	 *
	 * @param IQueryBuilder             $qb           The query being built.
	 * @param array<int, string>        $flowIds      The flows.
	 * @param string                    $organisation The organisation.
	 * @param array{0: DateTime, 1: DateTime} $between The window's first and last moment.
	 *
	 * @return void
	 */
	private function narrowToProgressWindow(IQueryBuilder $qb, array $flowIds, string $organisation, array $between): void {
		$qb->where($qb->expr()->in('flow_id', $qb->createNamedParameter($flowIds, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->eq('organisation', $qb->createNamedParameter($organisation)))
			->andWhere($qb->expr()->gte('created', $qb->createNamedParameter($between[0], IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->andWhere($qb->expr()->lte('created', $qb->createNamedParameter($between[1], IQueryBuilder::PARAM_DATETIME_MUTABLE)));
	}//end narrowToProgressWindow()
}//end class
