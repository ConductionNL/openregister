<?php

/**
 * FlowRunListingInterface: the run history list of FlowRunMapper.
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

/**
 * The run history: the light columns, the scoped list, a light run's outcome and a flow's run count.
 *
 * A role of {@see FlowRunMapperInterface}, which extends it.
 */
interface FlowRunListingInterface {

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
	 * How far a suspended run got, per step that keeps progress; null for any other run.
	 *
	 * A run that runs in slices is suspended between them. A list row shows how far it got (passes
	 * done, the page cursor, the slices used) from the progress its steps keep in their resume slots,
	 * read from the stored context, which a list row does not carry.
	 *
	 * @param FlowRun $run The run, read with or without its context.
	 *
	 * @return array<string, array>|null The progress by step id, or null.
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
	 */
	public function progressOf(FlowRun $run): ?array;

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
}//end interface
