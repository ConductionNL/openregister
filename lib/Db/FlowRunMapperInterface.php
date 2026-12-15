<?php

/**
 * FlowRunMapperInterface: the public surface of FlowRunMapper, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use OCP\AppFramework\Db\Entity;

/**
 * Every public method of FlowRunMapper. Callers depend on this interface, not on the class.
 */
interface FlowRunMapperInterface extends FlowRunWorkQueueInterface, FlowRunRetentionInterface {

	/**
	 * The columns a list of runs reads: all but the working state.
	 *
	 * A list needs none of `marking`, `place_items`, `items`, `context` or
	 * `log`, and a run's log holds every step's full input and output:
	 * megabytes per run for a synchronization flow, so a page of 200 whole runs
	 * exhausted the memory limit (measured: 106 runs, 134 MB of log, HTTP 500).
	 *
	 * @var array<int, string>
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	public const LIGHT_COLUMNS = [
		'id', 'uuid', 'flow_id', 'flow_version', 'status', 'firings',
		'subject_uuid', 'subjects', 'subject_register', 'subject_schema',
		'triggered_by', 'run_as', 'credential_identity', 'trigger', 'organisation', 'error',
		'resume_at', 'parent_run_uuid', 'correlation_key', 'created', 'updated',
	];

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
	 * Dispatched AFTER the row is persisted: a listener that reads the run
	 * back must see the terminal status it was told about.
	 *
	 * @param FlowRun $entity The run to update.
	 *
	 * @return FlowRun The updated run.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
	 */
	public function update(Entity $entity): FlowRun;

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
	public function findByUuid(string $uuid): FlowRun;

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
	public function findSuspendedByCorrelationKey(string $correlationKey): array;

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
	public function lockByUuid(string $uuid): FlowRun;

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
	public function findAllRuns(FlowRunListing $listing, FlowRunViewer $viewer): array;

	/**
	 * How a run ended, for a run read without its log.
	 *
	 * {@see FlowRun::getOutcome()} reads the log to tell a clean End (`completed`)
	 * from an oversight check closing the gate; a light row has no log. This
	 * reads that one run's log, only for a `stopped` run, so a light list still
	 * says how each run ended without loading every run's log at once.
	 *
	 * @param FlowRun $run The run, read with or without its log.
	 *
	 * @return string The outcome, from the status vocabulary.
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	public function outcomeOf(FlowRun $run): string;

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
	public function summarizeByFlow(FlowActivityWindow $window, FlowRunViewer $viewer): array;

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
	public function countSinceByFlow(FlowActivityWindow $window, FlowRunViewer $viewer): array;

	/**
	 * The newest visible run of each flow, without its log or marking.
	 *
	 * Two queries rather than one per flow: the newest id per flow, then those
	 * rows. Only the columns a summary shows are read, so a list of a hundred
	 * flows never loads a hundred run logs.
	 *
	 * @param array<int, string> $flowIds The flows to read.
	 * @param FlowRunViewer      $viewer  The caller and the flows they own; a null requester means no scoping.
	 *
	 * @return array<int, FlowRun> At most one run per flow.
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	public function latestRunsByFlow(array $flowIds, FlowRunViewer $viewer): array;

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
	public function findSuspendedBySubject(string $subjectUuid, int $limit = 25): array;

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
	public function findByUuidVisibleTo(string $uuid, FlowRunViewer $viewer): ?FlowRun;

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
	public function touch(string $uuid, DateTime $when): bool;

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
	public function findActive(FlowRunSubjectScope $scope, int $limit = 25): array;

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
	public function hasActiveRun(string $flowId): bool;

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
	public function countRunsForFlow(string $flowId): int;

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
	public function countActive(?string $organisation = null, ?string $subject = null): int;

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
	public function findCompletedForSubject(FlowRunSubjectScope $scope, int $limit = 25): array;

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
	public function countCompletedForSubject(string $organisation, string $subject): int;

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
	public function pinUnversionedActive(string $flowUuid, int $version): int;

	/**
	 * Insert through the mapper (QBMapper).
	 *
	 * @param FlowRun $entity The entity.
	 *
	 * @return FlowRun The stored entity.
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Delete through the mapper (QBMapper).
	 *
	 * @param FlowRun $entity The entity.
	 *
	 * @return FlowRun The stored entity.
	 */
	public function delete(Entity $entity): Entity;

	/**
	 * InsertOrUpdate through the mapper (QBMapper).
	 *
	 * @param FlowRun $entity The entity.
	 *
	 * @return FlowRun The stored entity.
	 */
	public function insertOrUpdate(Entity $entity): Entity;

	/**
	 * Per flow, how many of its runs created in the window ended in each status.
	 *
	 * @param array<int, string> $flowIds      The flows to count.
	 * @param string             $organisation Count only this organisation's runs.
	 * @param DateTime           $from         Runs created from this moment.
	 * @param DateTime           $to           Runs created up to this moment.
	 *
	 * @return array<string, array<string, int>> Run counts by status, keyed by flow id.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
	 */
	public function countByStatusInWindow(array $flowIds, string $organisation, DateTime $from, DateTime $to): array;

	/**
	 * When each completed run of the window was created, by run uuid.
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
	public function completedRunStartsInWindow(string $flowId, string $organisation, DateTime $from, DateTime $to): array;
}//end interface
